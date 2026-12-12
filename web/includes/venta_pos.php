<?php
require_once __DIR__ . '/pedido_inventario.php';

function registrar_venta_pos(PDO $pdo, $lines, int $selected_branch, int $mesa_id, string $nombre, string $telefono, string $metodo, string $tarjeta_busqueda, int $actorId, string $modo_local = 'venta_rapida'): array {
    if (!is_array($lines) || !$lines) throw new RuntimeException('Agrega al menos un producto al pedido.');
    if (!in_array($metodo, ['efectivo', 'tarjeta', 'nequi'], true)) throw new RuntimeException('Método de pago no válido.');
    if (!in_array($modo_local, ['venta_rapida', 'para_llevar'], true)) throw new RuntimeException('Modo de venta no válido.');
    if ($modo_local === 'para_llevar' && trim($nombre) === '') throw new RuntimeException('Indica el nombre del cliente para el pedido para llevar.');
    if ($modo_local === 'para_llevar' && $mesa_id > 0) throw new RuntimeException('Un pedido para llevar no puede tener una mesa asignada.');
    $pdo->beginTransaction();

    $tarjeta = null;
    if ($tarjeta_busqueda !== '') {
        $card_stmt = $pdo->prepare("SELECT t.id, t.usuario_id, t.sellos, u.nombre AS usuario_nombre FROM tarjetas_fidelidad t JOIN usuarios u ON u.id=t.usuario_id WHERE t.activa=1 AND (UPPER(t.codigo)=UPPER(?) OR LOWER(u.nombre)=LOWER(?) OR u.nombre ILIKE ?) FOR UPDATE OF t");
        $card_stmt->execute([$tarjeta_busqueda, $tarjeta_busqueda, '%' . $tarjeta_busqueda . '%']);
        $matches = $card_stmt->fetchAll();
        if (count($matches) > 1) throw new RuntimeException('Hay varios clientes con ese nombre. Busca por el código de tarjeta.');
        $tarjeta = $matches[0] ?? null;
        if (!$tarjeta) throw new RuntimeException('No se encontró una tarjeta activa por ese nombre o código.');
        if ((int)$tarjeta['sellos'] >= 10) throw new RuntimeException('La tarjeta tiene 10 sellos y requiere redimir la Fress Mini.');
    }
    if ($mesa_id > 0) {
        $mesa_stmt = $pdo->prepare('SELECT id FROM mesas WHERE id = ? AND sucursal_id = ? AND activo = 1 FOR UPDATE');
        $mesa_stmt->execute([$mesa_id, $selected_branch]);
        if (!$mesa_stmt->fetchColumn()) throw new RuntimeException('La mesa seleccionada no existe, está inactiva o pertenece a otra sucursal.');
    }

    $find = $pdo->prepare('SELECT p.id,p.nombre,p.tamano,p.precio_base,p.max_salsas,p.max_toppings_clasicos,p.max_toppings_especiales,COALESCE(i.stock_actual,p.stock_actual) AS stock_actual FROM productos p LEFT JOIN inventario_sucursal i ON i.producto_id=p.id AND i.sucursal_id=? WHERE p.id = ? AND p.activo = 1 AND (p.es_edicion_limitada = 0 OR (CURRENT_DATE >= p.disponible_desde AND (p.disponible_hasta IS NULL OR CURRENT_DATE <= p.disponible_hasta))) FOR UPDATE OF p');
    $variant_find = $pdo->prepare('SELECT id,nombre,precio_adicional FROM producto_variantes WHERE id = ? AND producto_id = ? AND activo = 1');
    $validate_ids = static function (PDO $pdo, array $ids, string $table, ?string $type = null): bool {
        if (!$ids) return true;
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT COUNT(*) FROM {$table} WHERE activo=1 AND id IN ({$marks})";
        $params = $ids;
        if ($type !== null) { $sql .= ' AND tipo = ?'; $params[] = $type; }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() === count($ids);
    };
    $lineas = [];
    $subtotal = 0;

    foreach ($lines as $line) {
        $product_id = (int)($line['producto_id'] ?? 0);
        $quantity = min(20, max(1, (int)($line['cantidad'] ?? 1)));
        $find->execute([$selected_branch, $product_id]);
        $product = $find->fetch();
        if (!$product) throw new RuntimeException('Uno de los productos ya no está disponible.');
        if ((int)$product['stock_actual'] < $quantity) throw new RuntimeException('Stock insuficiente para ' . $product['nombre'] . '.');

        $salsas = array_values(array_unique(array_map('intval', $line['salsas'] ?? [])));
        $clasicos = array_values(array_unique(array_map('intval', $line['toppings_clasicos'] ?? [])));
        $especiales = array_values(array_unique(array_map('intval', $line['toppings_especiales'] ?? [])));
        $adiciones = array_values(array_unique(array_map('intval', $line['adiciones'] ?? [])));
        if (count($salsas) > (int)$product['max_salsas'] || count($clasicos) > (int)$product['max_toppings_clasicos'] || count($especiales) > (int)$product['max_toppings_especiales']) {
            throw new RuntimeException('La selección de salsas y toppings supera los límites de ' . $product['nombre'] . '.');
        }
        if (!$validate_ids($pdo, $salsas, 'salsas') || !$validate_ids($pdo, $clasicos, 'toppings', 'clasico') || !$validate_ids($pdo, $especiales, 'toppings', 'especial')) {
            throw new RuntimeException('Una salsa o topping seleccionado no está disponible.');
        }

        $variante_id = (int)($line['variante_id'] ?? 0);
        $variante = null;
        if ($variante_id > 0) {
            $variant_find->execute([$variante_id, $product_id]);
            $variante = $variant_find->fetch();
            if (!$variante) throw new RuntimeException('La variante seleccionada no es válida.');
        }

        $adiciones_procesadas = [];
        $adicion_price = 0;
        if ($adiciones) {
            $marks = implode(',', array_fill(0, count($adiciones), '?'));
            $ad_stmt = $pdo->prepare("SELECT id,precio FROM adiciones WHERE activo=1 AND id IN ($marks)");
            $ad_stmt->execute($adiciones);
            foreach ($ad_stmt->fetchAll() as $ad) {
                $adiciones_procesadas[] = ['id' => (int)$ad['id'], 'precio' => (float)$ad['precio']];
                $adicion_price += (float)$ad['precio'];
            }
        }
        $price = (float)$product['precio_base'] + (float)($variante['precio_adicional'] ?? 0) + $adicion_price;
        $line_total = $price * $quantity;
        $subtotal += $line_total;
        $lineas[] = [$product, $quantity, $price, $line_total, $variante, $salsas, $clasicos, $especiales, $adiciones_procesadas];
    }

    $number = 'POS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    // Mostrador se entrega al registrar. En mesa primero se toma el pedido;
    // el pago y la entrega se confirman después desde el módulo Pedidos.
    $entregaInmediata = $modo_local === 'venta_rapida' && $mesa_id <= 0;
    $estado = $entregaInmediata ? 'Entregado' : 'Confirmado';
    $insert = $pdo->prepare("INSERT INTO pedidos (numero_pedido, usuario_id, sucursal_id, nombre_cliente, email_cliente, telefono_cliente, tipo_entrega, notas, subtotal, costo_envio, total, metodo_pago, estado, mesa_id, tarjeta_fidelidad_id, cliente_anonimo, modo_local, pago_confirmado, pago_confirmado_por, pago_confirmado_en) VALUES (?, ?, ?, ?, ?, ?, 'recogida', ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL) RETURNING id");
    $insert->execute([$number, $tarjeta['usuario_id'] ?? null, $selected_branch, $nombre ?: 'Venta local', $tarjeta ? 'cliente@freslove.local' : 'anonimo@posstic.local', $telefono ?: 'N/A', $modo_local === 'para_llevar' ? 'Pedido local para llevar' : ($mesa_id > 0 ? 'Pedido local en mesa' : 'Venta de mostrador local'), $subtotal, $subtotal, $metodo, $estado, $mesa_id ?: null, $tarjeta['id'] ?? null, $tarjeta ? 0 : 1, $modo_local, $entregaInmediata ? 1 : 0, $entregaInmediata ? $actorId : null]);
    $pedido_id = (int)$insert->fetchColumn();
    $history = $pdo->prepare('INSERT INTO pedido_historial (pedido_id, estado_anterior, estado_nuevo, motivo, usuario_id) VALUES (?, NULL, ?, ?, ?)');
    $history->execute([$pedido_id, $estado, $entregaInmediata ? 'Venta de mostrador registrada y entregada' : ($mesa_id > 0 ? 'Pedido de mesa tomado; pago pendiente' : 'Pedido local para llevar registrado y pago pendiente'), $actorId]);

    $detail = $pdo->prepare('INSERT INTO pedido_detalle (pedido_id,producto_id,variante_id,nombre_producto,tamano_producto,cantidad,precio_unitario,subtotal) VALUES (?,?,?,?,?,?,?,?) RETURNING id');
    foreach ($lineas as [$product, $quantity, $price, $line_total, $variante, $salsas, $clasicos, $especiales, $adiciones_procesadas]) {
        $detail->execute([$pedido_id, $product['id'], $variante['id'] ?? null, $product['nombre'], $variante['nombre'] ?? $product['tamano'], $quantity, $price, $line_total]);
        $detalle_id = (int)$detail->fetchColumn();
        foreach ($salsas as $salsa_id) {
            $valid = $pdo->prepare('SELECT id,nombre FROM salsas WHERE id=? AND activo=1');
            $valid->execute([$salsa_id]);
            $row = $valid->fetch();
            if ($row) $pdo->prepare('INSERT INTO pedido_salsas (detalle_id,salsa_id,nombre_salsa) VALUES (?,?,?)')->execute([$detalle_id, $row['id'], $row['nombre']]);
        }
        foreach (array_merge($clasicos, $especiales) as $top_id) {
            $valid = $pdo->prepare('SELECT id,nombre,tipo FROM toppings WHERE id=? AND activo=1');
            $valid->execute([$top_id]);
            $row = $valid->fetch();
            if ($row) $pdo->prepare('INSERT INTO pedido_toppings (detalle_id,topping_id,nombre_topping,tipo_topping) VALUES (?,?,?,?)')->execute([$detalle_id, $row['id'], $row['nombre'], $row['tipo']]);
        }
        foreach ($adiciones_procesadas as $ad) {
            $pdo->prepare('INSERT INTO pedido_adiciones (detalle_id,adicion_id,nombre_adicion,cantidad,precio_unitario) SELECT ?,id,nombre,1,precio FROM adiciones WHERE id=?')->execute([$detalle_id, $ad['id']]);
        }
    }
    if ($entregaInmediata) aplicar_inventario_entrega($pdo, $pedido_id, $actorId);
    if ($mesa_id > 0 && !$entregaInmediata) $pdo->prepare("UPDATE mesas SET estado='ocupada' WHERE id=?")->execute([$mesa_id]);
    $pdo->commit();
    return [
        'pedido_id' => $pedido_id,
        'numero_pedido' => $number,
        'total' => $subtotal,
        'estado' => $estado,
    ];
}
