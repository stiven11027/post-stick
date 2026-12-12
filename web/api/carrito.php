<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();

function api_cart_id(PDO $pdo, int $userId, bool $create = false): ?int {
    $stmt = $pdo->prepare('SELECT id FROM carrito WHERE usuario_id=? LIMIT 1');
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id || !$create) return $id ? (int)$id : null;
    $stmt = $pdo->prepare('INSERT INTO carrito (usuario_id,session_id) VALUES (?,?) ON CONFLICT (usuario_id) DO UPDATE SET fecha_actualizacion=CURRENT_TIMESTAMP RETURNING id');
    $stmt->execute([$userId, 'api-user-' . $userId]);
    return (int)$stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $cartId = api_cart_id($pdo, (int)$user['id']);
    if (!$cartId) api_json(['items' => [], 'total' => 0]);
    $stmt = $pdo->prepare('SELECT cd.id,cd.producto_id,cd.variante_id,cd.cantidad,cd.precio_unitario,cd.subtotal,p.nombre,p.tamano,p.imagen FROM carrito_detalle cd JOIN productos p ON p.id=cd.producto_id WHERE cd.carrito_id=? ORDER BY cd.id DESC');
    $stmt->execute([$cartId]);
    $items = $stmt->fetchAll();
    foreach ($items as &$item) {
        $id = (int)$item['id'];
        $q = $pdo->prepare('SELECT salsa_id FROM carrito_salsas WHERE detalle_id=?'); $q->execute([$id]); $item['salsas'] = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        $q = $pdo->prepare('SELECT ct.topping_id,t.tipo FROM carrito_toppings ct JOIN toppings t ON t.id=ct.topping_id WHERE ct.detalle_id=?'); $q->execute([$id]);
        $item['toppings_clasicos'] = []; $item['toppings_especiales'] = [];
        foreach ($q->fetchAll() as $top) { $key = $top['tipo'] === 'clasico' ? 'toppings_clasicos' : 'toppings_especiales'; $item[$key][] = (int)$top['topping_id']; }
        $q = $pdo->prepare('SELECT adicion_id,cantidad FROM carrito_adiciones WHERE detalle_id=?'); $q->execute([$id]); $item['adiciones'] = $q->fetchAll();
    }
    unset($item);
    api_json(['items' => $items, 'total' => array_sum(array_map(static fn($item) => (float)$item['subtotal'], $items))]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa GET o POST.'], 405);
$body = api_body();
$action = trim((string)($body['accion'] ?? 'agregar'));
try {
    $pdo->beginTransaction();
    $cartId = api_cart_id($pdo, (int)$user['id'], true);
    if ($action === 'agregar') {
        $productId = (int)($body['producto_id'] ?? 0);
        $quantity = min(20, max(1, (int)($body['cantidad'] ?? 1)));
        $productStmt = $pdo->prepare('SELECT id,nombre,tamano,precio_base,stock_actual,max_salsas,max_toppings_clasicos,max_toppings_especiales FROM productos WHERE id=? AND activo=1 AND stock_actual>=? AND (es_edicion_limitada=0 OR (disponible_desde IS NULL OR disponible_desde<=CURRENT_DATE) AND (disponible_hasta IS NULL OR disponible_hasta>=CURRENT_DATE)) FOR UPDATE');
        $productStmt->execute([$productId, $quantity]); $product = $productStmt->fetch();
        if (!$product) throw new RuntimeException('El producto no está disponible o no tiene suficiente inventario.');
        $sauces = array_values(array_unique(array_map('intval', is_array($body['salsas'] ?? null) ? $body['salsas'] : [])));
        $classic = array_values(array_unique(array_map('intval', is_array($body['toppings_clasicos'] ?? null) ? $body['toppings_clasicos'] : [])));
        $special = array_values(array_unique(array_map('intval', is_array($body['toppings_especiales'] ?? null) ? $body['toppings_especiales'] : [])));
        $additions = array_values(array_unique(array_map('intval', is_array($body['adiciones'] ?? null) ? $body['adiciones'] : [])));
        if (count($sauces)>(int)$product['max_salsas'] || count($classic)>(int)$product['max_toppings_clasicos'] || count($special)>(int)$product['max_toppings_especiales']) throw new RuntimeException('Superaste el máximo de salsas o toppings de este producto.');
        $verify = static function (string $table, array $ids, ?string $type = null) use ($pdo): bool {
            if (!$ids) return true;
            $params = $ids; $sql = 'SELECT COUNT(*) FROM ' . $table . ' WHERE activo=1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            if ($type !== null) { $sql .= ' AND tipo=?'; $params[] = $type; }
            $stmt = $pdo->prepare($sql); $stmt->execute($params); return (int)$stmt->fetchColumn() === count($ids);
        };
        if (!$verify('salsas', $sauces) || !$verify('toppings', $classic, 'clasico') || !$verify('toppings', $special, 'especial')) throw new RuntimeException('Una salsa o topping ya no está disponible.');
        $variantId = (int)($body['variante_id'] ?? 0); $variant = null;
        if ($variantId) { $v = $pdo->prepare('SELECT id,precio_adicional FROM producto_variantes WHERE id=? AND producto_id=? AND activo=1'); $v->execute([$variantId,$productId]); $variant=$v->fetch(); if (!$variant) throw new RuntimeException('La variante seleccionada no es válida.'); }
        $extraPrice = 0; $extraRows = [];
        if ($additions) { $q=$pdo->prepare('SELECT id,nombre,precio FROM adiciones WHERE activo=1 AND id IN (' . implode(',',array_fill(0,count($additions),'?')) . ')'); $q->execute($additions); $extraRows=$q->fetchAll(); if(count($extraRows)!==count($additions)) throw new RuntimeException('Una adición ya no está disponible.'); foreach($extraRows as $row) $extraPrice+=(float)$row['precio']; }
        $unitPrice=(float)$product['precio_base']+(float)($variant['precio_adicional']??0)+$extraPrice;
        $detail=$pdo->prepare('INSERT INTO carrito_detalle(carrito_id,producto_id,variante_id,cantidad,precio_unitario,subtotal) VALUES(?,?,?,?,?,?) RETURNING id');
        $detail->execute([$cartId,$productId,$variantId?:null,$quantity,$unitPrice,$unitPrice*$quantity]); $detailId=(int)$detail->fetchColumn();
        foreach($sauces as $id) $pdo->prepare('INSERT INTO carrito_salsas(detalle_id,salsa_id) VALUES(?,?)')->execute([$detailId,$id]);
        foreach(array_merge($classic,$special) as $id) $pdo->prepare('INSERT INTO carrito_toppings(detalle_id,topping_id) VALUES(?,?)')->execute([$detailId,$id]);
        foreach($extraRows as $row) $pdo->prepare('INSERT INTO carrito_adiciones(detalle_id,adicion_id,cantidad,precio_unitario) VALUES(?,?,1,?)')->execute([$detailId,$row['id'],$row['precio']]);
    } elseif ($action === 'cantidad') {
        $detailId=(int)($body['detalle_id']??0); $quantity=min(20,max(1,(int)($body['cantidad']??1)));
        $stmt=$pdo->prepare('UPDATE carrito_detalle SET cantidad=?,subtotal=precio_unitario*? WHERE id=? AND carrito_id=?'); $stmt->execute([$quantity,$quantity,$detailId,$cartId]);
        if(!$stmt->rowCount()) throw new RuntimeException('El producto no existe en tu carrito.');
    } elseif ($action === 'eliminar') {
        $stmt=$pdo->prepare('DELETE FROM carrito_detalle WHERE id=? AND carrito_id=?'); $stmt->execute([(int)($body['detalle_id']??0),$cartId]);
        if(!$stmt->rowCount()) throw new RuntimeException('El producto no existe en tu carrito.');
    } elseif ($action === 'vaciar') {
        $pdo->prepare('DELETE FROM carrito_detalle WHERE carrito_id=?')->execute([$cartId]);
    } else throw new RuntimeException('Acción de carrito no válida.');
    $pdo->prepare('UPDATE carrito SET fecha_actualizacion=CURRENT_TIMESTAMP WHERE id=?')->execute([$cartId]);
    $pdo->commit();
    api_json(['ok'=>true,'mensaje'=>'Carrito actualizado.']);
} catch (Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    if(get_class($e)===RuntimeException::class) api_json(['error'=>$e->getMessage()],422);
    error_log('API carrito error: '.$e->getMessage()); api_json(['error'=>'No se pudo actualizar el carrito.'],500);
}
