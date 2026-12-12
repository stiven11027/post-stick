<?php
declare(strict_types=1);

/**
 * Descuenta producto terminado y materias primas exactamente una vez al
 * entregar un pedido. Debe ejecutarse dentro de una transacción abierta.
 */
function aplicar_inventario_entrega(PDO $pdo, int $pedidoId, int $actorId): void
{
    $orderStmt = $pdo->prepare('SELECT id,sucursal_id,mesa_id,inventario_descontado,tarjeta_fidelidad_id FROM pedidos WHERE id=? FOR UPDATE');
    $orderStmt->execute([$pedidoId]);
    $order = $orderStmt->fetch();
    if (!$order) throw new RuntimeException('Pedido no encontrado.');
    if ((int)$order['inventario_descontado'] === 1) return;
    $branch = (int)$order['sucursal_id'];
    if ($branch < 1) throw new RuntimeException('El pedido no tiene sucursal asignada.');

    $detailStmt = $pdo->prepare('SELECT id,producto_id,cantidad FROM pedido_detalle WHERE pedido_id=? ORDER BY id');
    $detailStmt->execute([$pedidoId]);
    $details = $detailStmt->fetchAll();
    if (!$details) throw new RuntimeException('El pedido no tiene productos.');

    $productNeeds = [];
    $matterNeeds = [];
    foreach ($details as $detail) {
        $productId = (int)$detail['producto_id'];
        $quantity = (int)$detail['cantidad'];
        $productNeeds[$productId] = ($productNeeds[$productId] ?? 0) + $quantity;

        $recipe = $pdo->prepare('SELECT materia_prima_id,gramos_por_unidad FROM recetas_materias_primas WHERE producto_id=?');
        $recipe->execute([$productId]);
        foreach ($recipe as $row) {
            $matterId = (int)$row['materia_prima_id'];
            $matterNeeds[$matterId] = ($matterNeeds[$matterId] ?? 0) + ((float)$row['gramos_por_unidad'] * $quantity);
        }

        $componentQueries = [
            ['pedido_salsas', 'salsa_id', 'salsa'],
            ['pedido_toppings', 'topping_id', 'topping'],
            ['pedido_adiciones', 'adicion_id', 'adicion'],
        ];
        foreach ($componentQueries as [$table, $idColumn, $type]) {
            $unitsSql = $type === 'adicion' ? 'COALESCE(c.cantidad,1)' : '1';
            $component = $pdo->prepare("SELECT c.$idColumn componente_id, $unitsSql unidades FROM $table c WHERE c.detalle_id=?");
            $component->execute([(int)$detail['id']]);
            foreach ($component as $row) {
                $componentRecipe = $pdo->prepare('SELECT materia_prima_id,gramos_por_unidad FROM recetas_componentes WHERE componente_tipo=? AND componente_id=?');
                $componentRecipe->execute([$type, (int)$row['componente_id']]);
                foreach ($componentRecipe as $recipeRow) {
                    $matterId = (int)$recipeRow['materia_prima_id'];
                    $units = (float)$row['unidades'] * $quantity;
                    $matterNeeds[$matterId] = ($matterNeeds[$matterId] ?? 0) + ((float)$recipeRow['gramos_por_unidad'] * $units);
                }
            }
        }
    }

    $productRows = [];
    $ensureProductStock = $pdo->prepare('INSERT INTO inventario_sucursal (producto_id,sucursal_id,stock_actual,stock_minimo)
        SELECT id,?,stock_actual,stock_minimo FROM productos WHERE id=?
        ON CONFLICT (producto_id,sucursal_id) DO NOTHING');
    $productCheck = $pdo->prepare('SELECT p.id,p.nombre,i.stock_actual
        FROM productos p JOIN inventario_sucursal i ON i.producto_id=p.id AND i.sucursal_id=?
        WHERE p.id=? FOR UPDATE');
    foreach ($productNeeds as $productId => $quantity) {
        $ensureProductStock->execute([$branch, $productId]);
        $productCheck->execute([$branch, $productId]);
        $row = $productCheck->fetch();
        if (!$row || (int)$row['stock_actual'] < $quantity) throw new RuntimeException('Inventario insuficiente para ' . ($row['nombre'] ?? 'un producto') . '.');
        $productRows[$productId] = $row;
    }

    $matterRows = [];
    $matterCheck = $pdo->prepare('SELECT m.nombre, i.stock_gramos FROM materias_primas m JOIN inventario_materias_primas i ON i.materia_prima_id=m.id AND i.sucursal_id=? WHERE m.id=? FOR UPDATE');
    foreach ($matterNeeds as $matterId => $grams) {
        $matterCheck->execute([$branch, $matterId]);
        $row = $matterCheck->fetch();
        if (!$row || (float)$row['stock_gramos'] < $grams) throw new RuntimeException('Materia prima insuficiente para ' . ($row['nombre'] ?? 'el pedido') . '.');
        $matterRows[$matterId] = $row;
    }

    $productUpdate = $pdo->prepare('UPDATE inventario_sucursal SET stock_actual=stock_actual-? WHERE producto_id=? AND sucursal_id=?');
    $productMovement = $pdo->prepare("INSERT INTO inventario_movimientos (producto_id,sucursal_id,tipo,cantidad,motivo,usuario_id) VALUES (?,?,'salida',?,?,?)");
    foreach ($productNeeds as $productId => $quantity) {
        $productUpdate->execute([$quantity, $productId, $branch]);
        $productMovement->execute([$productId, $branch, $quantity, 'Entrega pedido #' . $pedidoId, $actorId]);
    }

    $matterUpdate = $pdo->prepare('UPDATE inventario_materias_primas SET stock_gramos=stock_gramos-? WHERE materia_prima_id=? AND sucursal_id=?');
    $matterMovement = $pdo->prepare("INSERT INTO inventario_materia_movimientos (materia_prima_id,sucursal_id,tipo,cantidad_gramos,stock_anterior,stock_nuevo,pedido_id,usuario_id,motivo) VALUES (?,?,?,?,?,?,?,?,?)");
    foreach ($matterNeeds as $matterId => $grams) {
        $before = (float)$matterRows[$matterId]['stock_gramos'];
        $after = $before - $grams;
        $matterUpdate->execute([$grams, $matterId, $branch]);
        $matterMovement->execute([$matterId, $branch, 'salida', $grams, $before, $after, $pedidoId, $actorId, 'Consumo por entrega']);
    }

    // El sello se coloca al entregar, nunca al crear el pedido. La restricción
    // única por tarjeta y pedido evita duplicarlo si se confirma dos veces.
    if (!empty($order['tarjeta_fidelidad_id'])) {
        $cardStmt = $pdo->prepare('SELECT id,usuario_id,sellos FROM tarjetas_fidelidad WHERE id=? FOR UPDATE');
        $cardStmt->execute([(int)$order['tarjeta_fidelidad_id']]);
        $card = $cardStmt->fetch();
        if ($card) {
            $stamp = $pdo->prepare('INSERT INTO sellos_fidelidad (tarjeta_id,pedido_id,usuario_id,creado_por) VALUES (?,?,?,?) ON CONFLICT (tarjeta_id,pedido_id) DO NOTHING');
            $stamp->execute([(int)$card['id'], $pedidoId, (int)$card['usuario_id'], $actorId]);
            if ($stamp->rowCount() === 1) {
                $before = (int)$card['sellos'];
                if ($before >= 10) throw new RuntimeException('La tarjeta ya tiene 10 sellos y requiere redimir la Fress Mini.');
                $after = $before + 1;
                $pdo->prepare('UPDATE tarjetas_fidelidad SET sellos=? WHERE id=?')->execute([$after, (int)$card['id']]);
                $pdo->prepare("INSERT INTO historial_sellos (tarjeta_id,cliente_id,empleado_id,accion,sellos_antes,sellos_despues) VALUES (?,?,?,'agregar_sello',?,?)")
                    ->execute([(int)$card['id'], (int)$card['usuario_id'], $actorId, $before, $after]);
            }
        }
    }
    $pdo->prepare('UPDATE pedidos SET inventario_descontado=1 WHERE id=?')->execute([$pedidoId]);
    if (!empty($order['mesa_id'])) {
        $open = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE mesa_id=? AND estado NOT IN ('Entregado','Cancelado')");
        $open->execute([(int)$order['mesa_id']]);
        if ((int)$open->fetchColumn() === 0) {
            $pdo->prepare("UPDATE mesas SET estado='libre' WHERE id=?")->execute([(int)$order['mesa_id']]);
        }
    }
}
