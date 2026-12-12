<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();
api_require_permission($user, 'pedidos.gestionar');
$roleStmt = $pdo->prepare('SELECT tipo,sucursal_id FROM roles WHERE id=?');
$roleStmt->execute([(int)$user['rol_id']]);
$role = $roleStmt->fetch() ?: [];
$isMaster = ($role['tipo'] ?? '') === 'master' || (int)$user['rol_id'] === 1;
$branch = $isMaster ? (int)($_GET['sucursal_id'] ?? 0) : (int)($role['sucursal_id'] ?? 0);
if (!$isMaster && $branch < 1) api_json(['error' => 'Tu usuario no tiene una sucursal asignada.'], 403);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = api_body();
    if (($body['accion'] ?? '') !== 'cerrar') api_json(['error' => 'Acción de mesa no válida.'], 422);
    $mesaId = (int)($body['mesa_id'] ?? 0);
    if ($mesaId <= 0) api_json(['error' => 'Selecciona una mesa válida.'], 422);
    try {
        $pdo->beginTransaction();
        $lockSql = 'SELECT id,sucursal_id FROM mesas WHERE id=? AND activo=1';
        $lockParams = [$mesaId];
        if ($branch > 0) { $lockSql .= ' AND sucursal_id=?'; $lockParams[] = $branch; }
        $lockSql .= ' FOR UPDATE';
        $lock = $pdo->prepare($lockSql);
        $lock->execute($lockParams);
        if (!$lock->fetchColumn()) throw new RuntimeException('La mesa no existe o está inactiva.');
        $openSql = "SELECT COUNT(*) FROM pedidos WHERE mesa_id=? AND estado NOT IN ('Entregado','Cancelado')";
        $openParams = [$mesaId];
        if ($branch > 0) { $openSql .= ' AND sucursal_id=?'; $openParams[] = $branch; }
        $open = $pdo->prepare($openSql);
        $open->execute($openParams);
        if ((int)$open->fetchColumn() > 0) throw new RuntimeException('No se puede cerrar la mesa: primero completa o cancela los pedidos pendientes.');
        $pdo->prepare("UPDATE mesas SET estado='libre' WHERE id=?")->execute([$mesaId]);
        $pdo->commit();
        api_json(['ok' => true, 'mensaje' => 'Mesa cerrada.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (get_class($e) === RuntimeException::class) api_json(['error' => $e->getMessage()], 422);
        error_log('API cerrar mesa error: ' . $e->getMessage());
        api_json(['error' => 'No se pudo cerrar la mesa.'], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') api_json(['error' => 'Usa GET o POST.'], 405);
$itemsSql = "SELECT m.id,m.numero,CASE WHEN EXISTS (SELECT 1 FROM pedidos p WHERE p.mesa_id=m.id AND p.estado NOT IN ('Entregado','Cancelado')) THEN 'ocupada' ELSE 'libre' END AS estado,m.capacidad,m.sucursal_id FROM mesas m WHERE m.activo=1";
$itemsParams = [];
if ($branch > 0) { $itemsSql .= ' AND m.sucursal_id=?'; $itemsParams[] = $branch; }
$itemsSql .= ' ORDER BY m.numero';
$itemsStmt = $pdo->prepare($itemsSql); $itemsStmt->execute($itemsParams); $items = $itemsStmt->fetchAll();
api_json(['items' => $items]);
