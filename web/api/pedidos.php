<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_body();
    require_once __DIR__ . '/../includes/venta_pos.php';
    require_once __DIR__ . '/../includes/resend_mailer.php';
    api_require_permission($user, 'pedidos.gestionar');
    try {
        $role = $pdo->prepare('SELECT tipo,sucursal_id FROM roles WHERE id=?');
        $role->execute([$user['rol_id']]);
        $roleData = $role->fetch() ?: [];
        $isMaster = ($roleData['tipo'] ?? '') === 'master' || (int)$user['rol_id'] === 1;
        $selectedBranch = $isMaster ? (int)($data['sucursal_id'] ?? 1) : (int)($roleData['sucursal_id'] ?? 0);
        if ($selectedBranch < 1) throw new RuntimeException('Tu usuario no tiene una sucursal asignada.');
        $modoLocal = limpiar($data['modo_local'] ?? 'venta_rapida');
        $venta = registrar_venta_pos($pdo, $data['items'] ?? [], $selectedBranch,
            (int)($data['mesa_id'] ?? 0), limpiar($data['nombre_cliente'] ?? ''), limpiar($data['telefono'] ?? ''),
            limpiar($data['metodo_pago'] ?? 'efectivo'), limpiar($data['tarjeta_busqueda'] ?? ''), (int)$user['id'], $modoLocal);
        notificar_pedido_por_email([
            'email_cliente' => '',
            'nombre_cliente' => trim((string)($data['nombre_cliente'] ?? '')) ?: 'Venta local',
            'numero_pedido' => $venta['numero_pedido'],
        ], (string)($venta['estado'] ?? 'Confirmado'), 'invoice');
        api_json(['ok' => true] + $venta, 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (get_class($e) === RuntimeException::class) api_json(['error' => $e->getMessage()], 422);
        error_log('API creación pedido error: ' . $e->getMessage());
        api_json(['error' => 'No se pudo registrar el pedido.'], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') api_json(['error' => 'Usa GET o POST.'], 405);
if (api_has_permission($user, 'pedidos.gestionar')) {
    $role = $pdo->prepare('SELECT tipo, sucursal_id FROM roles WHERE id=?');
    $role->execute([$user['rol_id']]);
    $roleData = $role->fetch() ?: [];
    if (($roleData['tipo'] ?? '') === 'master' || (int)$user['rol_id'] === 1) {
        $stmt = $pdo->query('SELECT id, numero_pedido, total, estado, fecha_creacion, mesa_id, sucursal_id FROM pedidos ORDER BY id DESC LIMIT 100');
    } else {
        $stmt = $pdo->prepare('SELECT id, numero_pedido, total, estado, fecha_creacion, mesa_id, sucursal_id FROM pedidos WHERE sucursal_id=? ORDER BY id DESC LIMIT 100');
        $stmt->execute([(int)($roleData['sucursal_id'] ?? 0)]);
    }
    $pedidos = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare('SELECT id, numero_pedido, total, estado, fecha_creacion, mesa_id FROM pedidos WHERE usuario_id = ? ORDER BY id DESC LIMIT 50');
    $stmt->execute([$user['id']]);
    $pedidos = $stmt->fetchAll();
}
api_json(['pedidos' => $pedidos]);
