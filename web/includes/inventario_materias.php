<?php
declare(strict_types=1);


/**
 * Abre una alerta solo al entrar en nivel bajo. La alerta se muestra en el
 * panel; el correo está desactivado por decisión del negocio.
 */
function evaluar_alerta_materia_prima(int $materiaId, int $sucursalId, ?int $usuarioId = null): void
{
    global $pdo;
    $stock = $pdo->prepare('SELECT i.stock_gramos, i.minimo_gramos, m.nombre
        FROM inventario_materias_primas i
        JOIN materias_primas m ON m.id = i.materia_prima_id
        WHERE i.materia_prima_id = ? AND i.sucursal_id = ?');
    $stock->execute([$materiaId, $sucursalId]);
    $row = $stock->fetch();
    if (!$row || (float)$row['stock_gramos'] > (float)$row['minimo_gramos']) return;

    $open = $pdo->prepare("SELECT id FROM inventario_alertas WHERE materia_prima_id = ? AND sucursal_id = ? AND estado = 'abierta' LIMIT 1");
    $open->execute([$materiaId, $sucursalId]);
    if ($open->fetchColumn()) return;

    $insert = $pdo->prepare("INSERT INTO inventario_alertas (materia_prima_id, sucursal_id) VALUES (?, ?) RETURNING id");
    $insert->execute([$materiaId, $sucursalId]);
    $alertId = (int)$insert->fetchColumn();
    marcar_productos_afectados($materiaId, $sucursalId);
}

function marcar_productos_afectados(int $materiaId, int $sucursalId): void
{
    global $pdo;
    $pdo->prepare('UPDATE inventario_sucursal i SET revisar_disponibilidad=1
        WHERE i.sucursal_id=? AND EXISTS (
            SELECT 1 FROM recetas_materias_primas r
            WHERE r.producto_id=i.producto_id AND r.materia_prima_id=?
        )')->execute([$sucursalId, $materiaId]);
}

function cerrar_alerta_materia_prima(int $alertId, int $usuarioId, bool $reabrir = false): void
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT a.id, a.materia_prima_id, a.sucursal_id, a.estado, m.nombre, i.stock_gramos, i.minimo_gramos
        FROM inventario_alertas a
        JOIN materias_primas m ON m.id = a.materia_prima_id
        JOIN inventario_materias_primas i ON i.materia_prima_id = a.materia_prima_id AND i.sucursal_id = a.sucursal_id
        WHERE a.id = ? FOR UPDATE');
    $stmt->execute([$alertId]);
    $alert = $stmt->fetch();
    if (!$alert) throw new RuntimeException('Alerta no encontrada.');
    if ($reabrir) {
        if ($alert['estado'] !== 'cerrada') throw new RuntimeException('La alerta ya está abierta.');
        $pdo->prepare("UPDATE inventario_alertas SET estado='abierta', reabierta_en=CURRENT_TIMESTAMP, reabierta_por=?, cerrada_en=NULL, cerrada_por=NULL, correo_enviado=0 WHERE id=?")
            ->execute([$usuarioId, $alertId]);
        marcar_productos_afectados((int)$alert['materia_prima_id'], (int)$alert['sucursal_id']);
        return;
    }
    if ($alert['estado'] !== 'abierta') throw new RuntimeException('La alerta ya está cerrada.');
    $pdo->prepare("UPDATE inventario_alertas SET estado='cerrada', cerrada_en=CURRENT_TIMESTAMP, cerrada_por=? WHERE id=?")
        ->execute([$usuarioId, $alertId]);
}

/** Corrige una entrada o desperdicio ya registrado, manteniendo auditoría. */
function editar_movimiento_materia_prima(PDO $pdo, int $movimientoId, float $nuevaCantidad,
    ?int $proveedorId, ?float $costo, string $motivo, int $usuarioId,
    bool $master, ?int $sucursalScope): array
{
    if ($nuevaCantidad <= 0 || trim($motivo) === '') {
        throw new RuntimeException('La cantidad debe ser mayor que cero y debes indicar el motivo de la corrección.');
    }
    $sql = 'SELECT id,materia_prima_id,sucursal_id,tipo,cantidad_gramos,pedido_id
        FROM inventario_materia_movimientos WHERE id=?';
    $params = [$movimientoId];
    if (!$master) { $sql .= ' AND sucursal_id=?'; $params[] = $sucursalScope; }
    $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $movement = $stmt->fetch();
    if (!$movement) throw new RuntimeException('Movimiento no encontrado o fuera de tu sucursal.');
    if (!in_array($movement['tipo'], ['entrada', 'desperdicio'], true) || $movement['pedido_id'] !== null) {
        throw new RuntimeException('Solo se pueden editar entradas o desperdicios manuales.');
    }

    $stockStmt = $pdo->prepare('SELECT stock_gramos FROM inventario_materias_primas
        WHERE materia_prima_id=? AND sucursal_id=? FOR UPDATE');
    $stockStmt->execute([(int)$movement['materia_prima_id'], (int)$movement['sucursal_id']]);
    $current = $stockStmt->fetchColumn();
    if ($current === false) throw new RuntimeException('No existe el inventario de la materia prima.');
    $current = (float)$current;
    $oldEffect = $movement['tipo'] === 'entrada' ? (float)$movement['cantidad_gramos'] : -(float)$movement['cantidad_gramos'];
    $newEffect = $movement['tipo'] === 'entrada' ? $nuevaCantidad : -$nuevaCantidad;
    $after = $current - $oldEffect + $newEffect;
    if ($after < 0) throw new RuntimeException('La corrección dejaría el inventario en negativo.');

    $pdo->prepare('UPDATE inventario_materias_primas SET stock_gramos=? WHERE materia_prima_id=? AND sucursal_id=?')
        ->execute([$after, (int)$movement['materia_prima_id'], (int)$movement['sucursal_id']]);
    $auditReason = 'Corrección por usuario #' . $usuarioId . ': ' . trim($motivo);
    $pdo->prepare('UPDATE inventario_materia_movimientos
        SET cantidad_gramos=?, stock_nuevo=?, proveedor_id=?, costo=?, usuario_id=?, motivo=? WHERE id=?')
        ->execute([$nuevaCantidad, $after, $proveedorId, $costo, $usuarioId, $auditReason, $movimientoId]);
    evaluar_alerta_materia_prima((int)$movement['materia_prima_id'], (int)$movement['sucursal_id'], $usuarioId);
    return ['id'=>$movimientoId, 'stock_nuevo'=>$after];
}
