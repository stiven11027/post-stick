<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $clientId = get_google_client_id();
    api_json(['habilitado' => $clientId !== '', 'client_id' => $clientId]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa GET o POST.'], 405);

$clientId = get_google_client_id();
$idToken = trim((string)(api_body()['id_token'] ?? ''));
if ($clientId === '') api_json(['error' => 'El inicio con Google no está configurado en la web.'], 503);
if ($idToken === '' || strlen($idToken) > 10000) api_json(['error' => 'Token de Google inválido.'], 422);

// Google verifica la firma del JWT y devuelve sus claims; la API valida audiencia,
// emisor, expiración y correo verificado antes de crear una sesión propia.
$tokenInfoUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken);
$raw = false;
$status = 0;
if (function_exists('curl_init')) {
    $curl = curl_init($tokenInfoUrl);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true]);
    $raw = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
} else {
    $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 10, 'ignore_errors' => true]]);
    $raw = @file_get_contents($tokenInfoUrl, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    if (preg_match('/\s(\d{3})\s/', $statusLine, $match)) $status = (int)$match[1];
}
$claims = is_string($raw) ? json_decode($raw, true) : null;
if ($status !== 200 || !is_array($claims)
    || !hash_equals($clientId, (string)($claims['aud'] ?? ''))
    || !in_array((string)($claims['iss'] ?? ''), ['accounts.google.com', 'https://accounts.google.com'], true)
    || (int)($claims['exp'] ?? 0) <= time()
    || empty($claims['email_verified'])
    || empty($claims['sub'])
    || !filter_var($claims['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
    api_json(['error' => 'No se pudo verificar tu cuenta de Google.'], 401);
}

try {
    $pdo->beginTransaction();
    $find = $pdo->prepare('SELECT id,nombre,email,rol_id FROM usuarios WHERE google_sub=? OR LOWER(email)=LOWER(?) LIMIT 1 FOR UPDATE');
    $find->execute([(string)$claims['sub'], (string)$claims['email']]);
    $user = $find->fetch();
    if ($user) {
        if ((int)$user['rol_id'] !== 2) {
            $pdo->rollBack();
            api_json(['error' => 'El acceso con Google solo está habilitado para cuentas de cliente.'], 403);
        }
        $pdo->prepare('UPDATE usuarios SET google_sub=? WHERE id=?')->execute([(string)$claims['sub'], $user['id']]);
    } else {
        $name = trim((string)($claims['name'] ?? 'Cliente Google'));
        $insert = $pdo->prepare('INSERT INTO usuarios(rol_id,nombre,email,password,google_sub) VALUES(2,?,?,?,?) RETURNING id,nombre,email,rol_id');
        $insert->execute([$name !== '' ? $name : 'Cliente Google', (string)$claims['email'], password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), (string)$claims['sub']]);
        $user = $insert->fetch();
    }
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO api_tokens(usuario_id,token_hash,expira_en) VALUES(?,?,CURRENT_TIMESTAMP + INTERVAL '90 days')")
        ->execute([$user['id'], hash('sha256', $token)]);
    $pdo->commit();
    if (function_exists('asegurar_tarjeta_fidelidad')) asegurar_tarjeta_fidelidad((int)$user['id']);
    $user['permisos'] = api_user_permissions($user);
    api_json(['token' => $token, 'usuario' => $user]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Google login error: ' . $e->getMessage());
    api_json(['error' => 'No se pudo iniciar sesión con Google.'], 500);
}
