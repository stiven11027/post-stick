<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/horarios_recogida.php';
require_once __DIR__ . '/../includes/pedido_flujo.php';
require_once __DIR__ . '/../includes/resend_mailer.php';
$user = api_user();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare("SELECT id,numero_pedido,subtotal,costo_envio,total,metodo_pago,estado,fecha_creacion,tipo_entrega,direccion_entrega,fecha_recogida,hora_recogida,notas FROM pedidos WHERE usuario_id=? AND mesa_id IS NULL ORDER BY id DESC LIMIT 50");
    $stmt->execute([$user['id']]);
    $orders = $stmt->fetchAll();
    $replacements = $pdo->prepare("SELECT r.id,r.pedido_id,r.detalle_id,r.estado,r.motivo,r.precio_original,r.precio_nuevo,r.diferencia_total,r.solicitado_en,p.nombre AS producto_nuevo,p.tamano AS tamano_nuevo,d.nombre_producto AS producto_original FROM pedido_reemplazos r JOIN productos p ON p.id=r.producto_nuevo_id JOIN pedido_detalle d ON d.id=r.detalle_id JOIN pedidos o ON o.id=r.pedido_id WHERE o.usuario_id=? ORDER BY r.id DESC");
    $replacements->execute([$user['id']]);
    $byOrder = [];
    foreach ($replacements->fetchAll() as $replacement) $byOrder[(int)$replacement['pedido_id']][] = $replacement;
    $detailStmt = $pdo->prepare('SELECT id,nombre_producto,tamano_producto,cantidad,precio_unitario,subtotal FROM pedido_detalle WHERE pedido_id=? ORDER BY id');
    $historyStmt = $pdo->prepare('SELECT estado_anterior,estado_nuevo,motivo,fecha_creacion FROM pedido_historial WHERE pedido_id=? ORDER BY fecha_creacion ASC,id ASC');
    foreach ($orders as &$order) {
        $detailStmt->execute([(int)$order['id']]);
        $historyStmt->execute([(int)$order['id']]);
        $order['detalles'] = $detailStmt->fetchAll();
        $order['historial'] = $historyStmt->fetchAll();
        $order['reemplazos'] = $byOrder[(int)$order['id']] ?? [];
    }
    unset($order);
    api_json(['pedidos' => $orders]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa GET o POST.'], 405);
$body = api_body();
if (($body['accion'] ?? '') === 'cancelar') {
    $pedidoId = (int)($body['pedido_id'] ?? 0);
    $reason = trim((string)($body['motivo'] ?? ''));
    try {
        $pdo->beginTransaction();
        $cancelled = cancelar_pedido_cliente($pdo, $pedidoId, (int)$user['id'], $reason);
        $pdo->commit();
        notificar_pedido_por_email($cancelled, 'Cancelado');
        api_json(['ok'=>true,'pedido_id'=>$pedidoId,'estado'=>'Cancelado']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (get_class($e) === RuntimeException::class) api_json(['error'=>$e->getMessage()], 422);
        error_log('API cancelación cliente error: '.$e->getMessage()); api_json(['error'=>'No se pudo cancelar el pedido.'],500);
    }
}
if (in_array(($body['accion'] ?? ''), ['aprobar_reemplazo','rechazar_reemplazo'], true)) {
    try {
        $pdo->beginTransaction();
        $replacement = responder_reemplazo($pdo, (int)($body['reemplazo_id'] ?? 0), (int)$user['id'], ($body['accion'] ?? '') === 'aprobar_reemplazo' ? 'aceptado' : 'rechazado', (int)$user['id']);
        $pdo->commit();
        notificar_pedido_por_email($replacement, 'Reemplazo ' . ($replacement['estado'] ?? 'respondido'));
        api_json(['ok'=>true,'reemplazo_id'=>(int)$replacement['id'],'estado'=>$replacement['estado']]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof RuntimeException) api_json(['error'=>$e->getMessage()],422);
        error_log('API respuesta reemplazo error: '.$e->getMessage()); api_json(['error'=>'No se pudo responder el reemplazo.'],500);
    }
}
$name = trim((string)($body['nombre_cliente'] ?? $user['nombre']));
$email = trim((string)($body['email_cliente'] ?? $user['email']));
$phone = trim((string)($body['telefono_cliente'] ?? ''));
$delivery = trim((string)($body['tipo_entrega'] ?? 'domicilio'));
$payment = trim((string)($body['metodo_pago'] ?? 'efectivo'));
$address = trim((string)($body['direccion_entrega'] ?? ''));
$pickupId = (int)($body['punto_recogida_id'] ?? 0);
$pickupDate = trim((string)($body['fecha_recogida'] ?? ''));
$pickupTime = trim((string)($body['hora_recogida'] ?? ''));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') api_json(['error' => 'Completa nombre, correo y teléfono.'], 422);
if (!in_array($delivery,['domicilio','recogida'],true) || !in_array($payment,['efectivo','tarjeta','nequi'],true)) api_json(['error' => 'Entrega o método de pago no válido.'],422);
if ($delivery === 'domicilio' && $address === '') api_json(['error' => 'Escribe la dirección de entrega.'],422);
try {
    $pdo->beginTransaction();
    $cartStmt=$pdo->prepare('SELECT id FROM carrito WHERE usuario_id=? FOR UPDATE'); $cartStmt->execute([$user['id']]); $cartId=$cartStmt->fetchColumn();
    if(!$cartId) throw new RuntimeException('Tu carrito está vacío.');
    $itemsStmt=$pdo->prepare('SELECT cd.*,p.nombre AS producto_nombre,p.tamano,p.stock_actual,p.activo FROM carrito_detalle cd JOIN productos p ON p.id=cd.producto_id WHERE cd.carrito_id=? ORDER BY cd.id FOR UPDATE OF cd,p');
    $itemsStmt->execute([$cartId]); $items=$itemsStmt->fetchAll();
    if(!$items) throw new RuntimeException('Tu carrito está vacío.');
    foreach($items as $item) if(!(int)$item['activo'] || (int)$item['stock_actual'] < (int)$item['cantidad']) throw new RuntimeException('Un producto ya no tiene inventario suficiente. Actualiza tu carrito.');
    $pickupDate = $delivery === 'recogida' ? $pickupDate : null; $pickupTime = $delivery === 'recogida' ? $pickupTime : null; $pickupId = $delivery === 'recogida' ? $pickupId : null;
    if ($delivery === 'recogida') {
        $date = DateTime::createFromFormat('Y-m-d', (string)$pickupDate);
        if (!$pickupId || !$date || $date->format('Y-m-d') !== $pickupDate || !$pickupTime) throw new RuntimeException('Selecciona sede, fecha y horario para recoger.');
        $point=$pdo->prepare('SELECT sucursal_id FROM puntos_recogida WHERE id=? AND activo=1'); $point->execute([$pickupId]);
        $pickupBranch=(int)($point->fetchColumn() ?: 0);
        if(!$pickupBranch || !horario_disponible_en_punto($pdo, $pickupId, $pickupTime)) throw new RuntimeException('La sede u horario de recogida no está disponible.');
        if(strtotime($pickupDate.' '.$pickupTime) < time()+900) throw new RuntimeException('El horario debe ser al menos 15 minutos después de ahora.');
    }
    $subtotal=array_sum(array_map(static fn($item)=>(float)$item['subtotal'],$items));
    $shipping=$delivery==='domicilio'?(float)get_config('costo_envio',5000):0.0;
    $number='FL-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
    $orderBranch = $delivery === 'recogida' ? ($pickupBranch ?? 0) : 1;
    if ($orderBranch < 1) throw new RuntimeException('El punto de recogida no pertenece a una sucursal activa.');
    $insert=$pdo->prepare("INSERT INTO pedidos(numero_pedido,usuario_id,sucursal_id,nombre_cliente,email_cliente,telefono_cliente,tipo_entrega,punto_recogida_id,fecha_recogida,hora_recogida,direccion_entrega,notas,subtotal,costo_envio,total,metodo_pago,estado) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Pendiente') RETURNING id");
    $insert->execute([$number,$user['id'],$orderBranch,$name,$email,$phone,$delivery,$pickupId,$pickupDate,$pickupTime,$address?:null,trim((string)($body['notas']??'')),$subtotal,$shipping,$subtotal+$shipping,$payment]);
    $orderId=(int)$insert->fetchColumn();
    registrar_historial_pedido($pdo, $orderId, null, 'Pendiente', null, (int)$user['id']);
    foreach($items as $item) {
        $variantName=null;
        if($item['variante_id']) { $v=$pdo->prepare('SELECT nombre FROM producto_variantes WHERE id=?'); $v->execute([$item['variante_id']]); $variantName=$v->fetchColumn()?:null; }
        $detail=$pdo->prepare('INSERT INTO pedido_detalle(pedido_id,producto_id,variante_id,nombre_producto,tamano_producto,cantidad,precio_unitario,subtotal) VALUES(?,?,?,?,?,?,?,?) RETURNING id');
        $detail->execute([$orderId,$item['producto_id'],$item['variante_id'],$item['producto_nombre'],$variantName?$item['tamano'].' - '.$variantName:$item['tamano'],$item['cantidad'],$item['precio_unitario'],$item['subtotal']]); $detailId=(int)$detail->fetchColumn();
        $copy=$pdo->prepare('INSERT INTO pedido_salsas(detalle_id,salsa_id,nombre_salsa) SELECT ?,s.id,s.nombre FROM carrito_salsas cs JOIN salsas s ON s.id=cs.salsa_id WHERE cs.detalle_id=?'); $copy->execute([$detailId,$item['id']]);
        $copy=$pdo->prepare('INSERT INTO pedido_toppings(detalle_id,topping_id,nombre_topping,tipo_topping) SELECT ?,t.id,t.nombre,t.tipo FROM carrito_toppings ct JOIN toppings t ON t.id=ct.topping_id WHERE ct.detalle_id=?'); $copy->execute([$detailId,$item['id']]);
        $copy=$pdo->prepare('INSERT INTO pedido_adiciones(detalle_id,adicion_id,nombre_adicion,cantidad,precio_unitario) SELECT ?,a.id,a.nombre,ca.cantidad,ca.precio_unitario FROM carrito_adiciones ca JOIN adiciones a ON a.id=ca.adicion_id WHERE ca.detalle_id=?'); $copy->execute([$detailId,$item['id']]);
    }
    $pdo->prepare('DELETE FROM carrito_detalle WHERE carrito_id=?')->execute([$cartId]);
    $pdo->commit();
    notificar_pedido_por_email([
        'email_cliente' => $email,
        'nombre_cliente' => $name,
        'numero_pedido' => $number,
    ], 'Pendiente', 'invoice');
    api_json(['ok'=>true,'pedido_id'=>$orderId,'numero_pedido'=>$number,'subtotal'=>$subtotal,'costo_envio'=>$shipping,'total'=>$subtotal+$shipping],201);
} catch(Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    if(get_class($e)===RuntimeException::class) api_json(['error'=>$e->getMessage()],422);
    error_log('API pedido en línea error: '.$e->getMessage()); api_json(['error'=>'No se pudo completar el pedido.'],500);
}
