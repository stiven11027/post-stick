<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();
$staff = api_has_permission($user, 'clientes.ver');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$staff) api_require_permission($user, 'clientes.ver');
    $body = api_body();
    $query = trim((string)($body['busqueda'] ?? $body['codigo'] ?? ''));
    $action = trim((string)($body['accion'] ?? 'agregar_sello'));
    if ($query === '' || !in_array($action, ['agregar_sello', 'redimir'], true)) api_json(['error' => 'Indica el nombre o código de tarjeta y una acción válida.'], 422);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare("SELECT t.id,t.codigo,t.sellos,t.premios_entregados,t.usuario_id,u.nombre,u.email FROM tarjetas_fidelidad t JOIN usuarios u ON u.id=t.usuario_id WHERE t.activa=1 AND (UPPER(t.codigo)=UPPER(?) OR LOWER(u.nombre)=LOWER(?) OR LOWER(u.email)=LOWER(?) OR u.nombre ILIKE ?) FOR UPDATE OF t");
        $find->execute([$query, $query, $query, '%' . $query . '%']);
        $matches = $find->fetchAll();
        if (count($matches) !== 1) throw new RuntimeException($matches ? 'La búsqueda coincide con varios clientes. Usa el código de tarjeta.' : 'No se encontró una tarjeta activa para ese cliente.');
        $card = $matches[0];
        $sellosAntes = (int)$card['sellos'];
        $reward = null;
        if ($action === 'agregar_sello') {
            if ((int)$card['sellos'] >= 10) throw new RuntimeException('La tarjeta ya tiene 10 sellos. Redime la Fress Mini primero.');
            $position = (int)$card['sellos'] + 1;
            $pdo->prepare('UPDATE tarjetas_fidelidad SET sellos = sellos + 1 WHERE id = ?')->execute([$card['id']]);
            $sellosDespues = $sellosAntes + 1;
            $rewardConfig = [5 => ['descuento', 15], 8 => ['descuento', 10], 9 => ['gratis', 0]];
            if (isset($rewardConfig[$position])) {
                [$type, $percent] = $rewardConfig[$position];
                $code = 'FRE-' . strtoupper(bin2hex(random_bytes(4)));
                $pdo->prepare('INSERT INTO tarjeta_premios (tarjeta_id,posicion,tipo,porcentaje,codigo) VALUES (?,?,?,?,?) ON CONFLICT (tarjeta_id,posicion) DO UPDATE SET tipo=EXCLUDED.tipo,porcentaje=EXCLUDED.porcentaje,codigo=EXCLUDED.codigo,usado=0,fecha_creacion=CURRENT_TIMESTAMP')->execute([$card['id'], $position, $type, $percent, $code]);
                $reward = ['posicion' => $position, 'tipo' => $type, 'porcentaje' => $percent, 'codigo' => $code, 'usado' => 0];
            }
        } else {
            if ((int)$card['sellos'] < 10) throw new RuntimeException('La tarjeta aún no tiene 10 sellos.');
            $pdo->prepare('UPDATE tarjetas_fidelidad SET sellos=0,premios_entregados=premios_entregados+1 WHERE id=?')->execute([$card['id']]);
            $sellosDespues = 0;
        }
        $pdo->prepare('INSERT INTO historial_sellos (tarjeta_id, cliente_id, empleado_id, accion, sellos_antes, sellos_despues) VALUES (?,?,?,?,?,?)')->execute([$card['id'], $card['usuario_id'], $user['id'], $action, $sellosAntes, $sellosDespues]);
        $pdo->commit();
        api_json(['ok' => true, 'accion' => $action, 'mensaje' => $action === 'redimir' ? 'Fress Mini redimida; la tarjeta volvió a cero sellos.' : 'Sello agregado.', 'tarjeta' => ['codigo' => $card['codigo'], 'sellos' => $action === 'redimir' ? 0 : (int)$card['sellos'] + 1, 'premios_entregados' => (int)$card['premios_entregados'] + ($action === 'redimir' ? 1 : 0), 'nombre' => $card['nombre'], 'email' => $card['email']], 'premio' => $reward], 200);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (get_class($e) === RuntimeException::class) api_json(['error' => $e->getMessage()], 422);
        error_log('API sello error: ' . $e->getMessage());
        api_json(['error' => 'No se pudo actualizar la tarjeta.'], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') api_json(['error' => 'Usa GET o POST.'], 405);

if ($staff) {
    $search = trim((string)($_GET['q'] ?? ''));
    $stmt = $pdo->prepare("SELECT t.id,t.codigo,t.sellos,t.premios_entregados,u.nombre,u.email FROM tarjetas_fidelidad t JOIN usuarios u ON u.id=t.usuario_id WHERE t.activa=1 AND (?='' OR UPPER(t.codigo)=UPPER(?) OR u.nombre ILIKE ? OR u.email ILIKE ?) ORDER BY u.nombre LIMIT 100");
    $term = '%' . $search . '%';
    $stmt->execute([$search, $search, $term, $term]);
    api_json(['items' => $stmt->fetchAll()]);
}

$stmt = $pdo->prepare('SELECT id,codigo,sellos,premios_entregados FROM tarjetas_fidelidad WHERE usuario_id=? AND activa=1 LIMIT 1');
$stmt->execute([$user['id']]);
$card = $stmt->fetch();
if (!$card) api_json(['tarjeta' => null, 'premios' => []]);
$rewards = $pdo->prepare('SELECT posicion,tipo,porcentaje,codigo,usado FROM tarjeta_premios WHERE tarjeta_id=? ORDER BY posicion');
$rewards->execute([$card['id']]);
unset($card['id']);
api_json(['tarjeta' => $card, 'premios' => $rewards->fetchAll()]);
