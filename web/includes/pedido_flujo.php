<?php
declare(strict_types=1);

function registrar_historial_pedido(PDO $pdo, int $pedidoId, ?string $estadoAnterior, string $estadoNuevo, ?string $motivo, ?int $usuarioId): void
{
    $stmt = $pdo->prepare('INSERT INTO pedido_historial (pedido_id, estado_anterior, estado_nuevo, motivo, usuario_id) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$pedidoId, $estadoAnterior, $estadoNuevo, $motivo ?: null, $usuarioId ?: null]);
}

/** Cambia un pedido respetando la secuencia operativa y la regla de cancelación. */
function cambiar_estado_pedido(PDO $pdo, int $pedidoId, string $nuevoEstado, string $motivo, int $actorId, bool $master, ?int $branchScope): array
{
    $sql = 'SELECT * FROM pedidos WHERE id=?';
    $params = [$pedidoId];
    if (!$master) { $sql .= ' AND sucursal_id=?'; $params[] = $branchScope; }
    $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $pedido = $stmt->fetch();
    if (!$pedido) throw new RuntimeException('No se encontró el pedido o no pertenece a tu sucursal.');
    if ($pedido['estado'] === $nuevoEstado) return $pedido;

    $siguiente = [
        'Pendiente' => ['Confirmado', 'Cancelado'],
        'Confirmado' => ['Preparando', 'Cancelado'],
        'Preparando' => ['Listo para recoger'],
        'Listo para recoger' => ['Entregado'],
        'Entregado' => [],
        'Cancelado' => [],
    ];
    $ventaLocalDirecta = ($pedido['modo_local'] ?? '') === 'venta_rapida';
    $ventaMesaPendiente = $ventaLocalDirecta && (int)($pedido['mesa_id'] ?? 0) > 0
        && (int)($pedido['pago_confirmado'] ?? 0) !== 1;
    if ($nuevoEstado === 'Entregado' && $ventaMesaPendiente) {
        throw new RuntimeException('Primero confirma el pago en el módulo Pedidos para entregar y liberar la mesa.');
    }
    $puedeEntregarDirecto = $ventaLocalDirecta && $nuevoEstado === 'Entregado'
        && in_array($pedido['estado'], ['Confirmado', 'Preparando', 'Listo para recoger'], true);
    if (!$puedeEntregarDirecto && (!isset($siguiente[$pedido['estado']]) || !in_array($nuevoEstado, $siguiente[$pedido['estado']], true))) {
        throw new RuntimeException('El pedido debe avanzar en orden: Pendiente → Confirmado → Preparando → Listo → Entregado.');
    }
    if ($nuevoEstado === 'Cancelado' && $motivo === '') throw new RuntimeException('Para cancelar debes indicar un motivo.');

    if ($nuevoEstado === 'Cancelado') {
        $update = $pdo->prepare('UPDATE pedidos SET estado=?,motivo_cancelacion=?,cancelado_por=?,cancelado_en=CURRENT_TIMESTAMP WHERE id=?');
        $update->execute([$nuevoEstado, $motivo, $actorId ?: null, $pedidoId]);
    } else {
        $pdo->prepare('UPDATE pedidos SET estado=? WHERE id=?')->execute([$nuevoEstado, $pedidoId]);
    }
    registrar_historial_pedido($pdo, $pedidoId, (string)$pedido['estado'], $nuevoEstado, $motivo, $actorId);
    if (!empty($pedido['usuario_id'])) {
        $notice = $pdo->prepare('INSERT INTO notificaciones (usuario_id,pedido_id,titulo,mensaje) VALUES (?,?,?,?)');
        $notice->execute([(int)$pedido['usuario_id'], $pedidoId, 'Actualización de pedido', 'Tu pedido ' . $pedido['numero_pedido'] . ' ahora está: ' . $nuevoEstado . '.']);
    }
    $pedido['estado'] = $nuevoEstado;
    return $pedido;
}

function cancelar_pedido_cliente(PDO $pdo, int $pedidoId, int $usuarioId, string $motivo): array
{
    if ($motivo === '') throw new RuntimeException('Para cancelar debes indicar un motivo.');
    $stmt = $pdo->prepare("SELECT * FROM pedidos WHERE id=? AND usuario_id=? FOR UPDATE");
    $stmt->execute([$pedidoId, $usuarioId]);
    $pedido = $stmt->fetch();
    if (!$pedido) throw new RuntimeException('Pedido no encontrado.');
    if (!in_array($pedido['estado'], ['Pendiente', 'Confirmado'], true)) throw new RuntimeException('El pedido ya está en preparación y no se puede cancelar.');
    $pdo->prepare('UPDATE pedidos SET estado=\'Cancelado\',motivo_cancelacion=?,cancelado_por=?,cancelado_en=CURRENT_TIMESTAMP WHERE id=?')
        ->execute([$motivo, $usuarioId, $pedidoId]);
    registrar_historial_pedido($pdo, $pedidoId, (string)$pedido['estado'], 'Cancelado', $motivo, $usuarioId);
    $pedido['estado'] = 'Cancelado';
    return $pedido;
}

function solicitar_reemplazo(PDO $pdo, int $pedidoId, int $detalleId, int $nuevoProductoId, string $motivo, int $actorId, bool $master, ?int $branchScope): array
{
    if ($motivo === '') throw new RuntimeException('Indica por qué se solicita el reemplazo.');
    $sql = 'SELECT p.*, d.producto_id AS producto_original_id, d.cantidad, d.precio_unitario AS precio_original FROM pedidos p JOIN pedido_detalle d ON d.pedido_id=p.id WHERE p.id=? AND d.id=?';
    $params = [$pedidoId, $detalleId];
    if (!$master) { $sql .= ' AND p.sucursal_id=?'; $params[] = $branchScope; }
    $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $row = $stmt->fetch();
    if (!$row) throw new RuntimeException('Detalle de pedido no encontrado o fuera de tu sucursal.');
    if (!in_array($row['estado'], ['Pendiente', 'Confirmado'], true)) throw new RuntimeException('Solo puedes reemplazar antes de preparar el pedido.');
    $pending = $pdo->prepare("SELECT 1 FROM pedido_reemplazos WHERE detalle_id=? AND estado='pendiente'"); $pending->execute([$detalleId]);
    if ($pending->fetchColumn()) throw new RuntimeException('Este detalle ya tiene un reemplazo pendiente.');
    $product = $pdo->prepare('SELECT id,nombre,tamano,precio_base,activo FROM productos WHERE id=?'); $product->execute([$nuevoProductoId]); $product = $product->fetch();
    if (!$product || !(int)$product['activo']) throw new RuntimeException('El producto de reemplazo no está disponible.');
    $stock = $pdo->prepare('SELECT stock_actual FROM inventario_sucursal WHERE producto_id=? AND sucursal_id=?'); $stock->execute([$nuevoProductoId, (int)$row['sucursal_id']]);
    $available = $stock->fetchColumn();
    if ($available !== false && (int)$available < (int)$row['cantidad']) throw new RuntimeException('El producto de reemplazo tampoco tiene inventario suficiente.');
    $difference = ((float)$product['precio_base'] - (float)$row['precio_original']) * (int)$row['cantidad'];
    $insert = $pdo->prepare('INSERT INTO pedido_reemplazos(pedido_id,detalle_id,producto_original_id,producto_nuevo_id,cantidad,precio_original,precio_nuevo,diferencia_total,motivo,solicitado_por) VALUES(?,?,?,?,?,?,?,?,?,?) RETURNING id');
    $insert->execute([$pedidoId,$detalleId,$row['producto_original_id'],$nuevoProductoId,$row['cantidad'],$row['precio_original'],$product['precio_base'],$difference,$motivo,$actorId]);
    return ['id'=>(int)$insert->fetchColumn(),'pedido'=>$row,'producto'=>$product,'diferencia_total'=>$difference];
}

function responder_reemplazo(PDO $pdo, int $reemplazoId, int $usuarioId, string $decision, ?int $clienteId = null): array
{
    if (!in_array($decision, ['aceptado', 'rechazado'], true)) throw new RuntimeException('Decisión de reemplazo no válida.');
    $sql = "SELECT r.*,p.usuario_id,p.estado AS estado_pedido,p.numero_pedido,p.nombre_cliente,p.email_cliente,d.nombre_producto AS nombre_original,d.tamano_producto,pn.nombre AS nombre_nuevo,pn.tamano AS tamano_nuevo FROM pedido_reemplazos r JOIN pedidos p ON p.id=r.pedido_id JOIN pedido_detalle d ON d.id=r.detalle_id JOIN productos pn ON pn.id=r.producto_nuevo_id WHERE r.id=? FOR UPDATE";
    $stmt=$pdo->prepare($sql); $stmt->execute([$reemplazoId]); $r=$stmt->fetch();
    if (!$r) throw new RuntimeException('Reemplazo no encontrado.');
    if ($clienteId !== null && (int)$r['usuario_id'] !== $clienteId) throw new RuntimeException('No puedes responder este reemplazo.');
    if ($r['estado'] !== 'pendiente') throw new RuntimeException('Este reemplazo ya fue respondido.');
    if (!in_array($r['estado_pedido'], ['Pendiente','Confirmado'], true)) throw new RuntimeException('El pedido ya está en preparación.');
    if ($decision === 'aceptado') {
        $pdo->prepare('UPDATE pedido_detalle SET producto_id=?,variante_id=NULL,nombre_producto=?,tamano_producto=?,precio_unitario=?,subtotal=? WHERE id=?')->execute([$r['producto_nuevo_id'],$r['nombre_nuevo'],$r['tamano_nuevo'],$r['precio_nuevo'],(float)$r['precio_nuevo']*(int)$r['cantidad'],$r['detalle_id']]);
        $pdo->prepare('UPDATE pedidos SET subtotal=(SELECT COALESCE(SUM(subtotal),0) FROM pedido_detalle WHERE pedido_id=?), total=(SELECT COALESCE(SUM(subtotal),0) FROM pedido_detalle WHERE pedido_id=?)+costo_envio WHERE id=?')->execute([$r['pedido_id'],$r['pedido_id'],$r['pedido_id']]);
        registrar_historial_pedido($pdo,(int)$r['pedido_id'],(string)$r['estado_pedido'],(string)$r['estado_pedido'],'Reemplazo aceptado: '.$r['nombre_original'].' por '.$r['nombre_nuevo'],$usuarioId);
    } else {
        registrar_historial_pedido($pdo,(int)$r['pedido_id'],(string)$r['estado_pedido'],(string)$r['estado_pedido'],'Reemplazo rechazado por el cliente',$usuarioId);
    }
    $pdo->prepare('UPDATE pedido_reemplazos SET estado=?,respondido_por=?,respondido_en=CURRENT_TIMESTAMP WHERE id=?')->execute([$decision,$usuarioId,$reemplazoId]);
    if (!empty($r['usuario_id'])) {
        $message = $decision === 'aceptado' ? 'El reemplazo fue aceptado y el total del pedido fue actualizado.' : 'El reemplazo fue rechazado; el personal debe revisar el pedido.';
        $pdo->prepare('INSERT INTO notificaciones (usuario_id,pedido_id,titulo,mensaje) VALUES (?,?,?,?)')->execute([(int)$r['usuario_id'], (int)$r['pedido_id'], 'Respuesta de reemplazo', $message]);
    }
    $r['estado']=$decision;
    return $r;
}
