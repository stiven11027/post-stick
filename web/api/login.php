<?php
require_once __DIR__ . '/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa POST.'], 405);
$data = api_body();
$email = trim((string)($data['email'] ?? ''));
$password = (string)($data['password'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') api_json(['error' => 'Correo y contraseña son obligatorios.'], 422);
try {
    // La tabla usuarios del proyecto no tiene columna activo; todos los registros son válidos para iniciar sesión.
    $stmt = $pdo->prepare('SELECT u.id, u.nombre, u.email, u.password, u.rol_id, r.nombre AS rol_nombre FROM usuarios u LEFT JOIN roles r ON r.id = u.rol_id WHERE LOWER(u.email) = LOWER(?) LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user && !password_verify($password, $user['password'])) {
        api_json(['error' => 'Credenciales incorrectas.'], 401);
    }

    // La app tiene un registro separado; no se crean cuentas por un correo
    // escrito por error en la pantalla de inicio de sesión.
    if (!$user) {
        api_json(['error' => 'La cuenta no existe. Regístrate primero.'], 401);
    }
    $token = bin2hex(random_bytes(32));
    $insert = $pdo->prepare("INSERT INTO api_tokens (usuario_id, token_hash, expira_en) VALUES (?, ?, CURRENT_TIMESTAMP + INTERVAL '90 days')");
    $insert->execute([$user['id'], hash('sha256', $token)]);
    unset($user['password']);
    $user['permisos'] = api_user_permissions($user);
    api_json(['token' => $token, 'usuario' => $user]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('API login database error: ' . $e->getMessage());
    api_json(['error' => 'No se pudo crear la cuenta. Verifica la migración de base de datos en Render.'], 500);
}
