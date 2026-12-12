<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa POST.'], 405);
$data = api_body();
$nombre = trim((string)($data['nombre'] ?? ''));
$email = strtolower(trim((string)($data['email'] ?? '')));
$telefono = trim((string)($data['telefono'] ?? ''));
$password = (string)($data['password'] ?? '');

if ($nombre === '' || strlen($nombre) < 2) api_json(['error' => 'Ingresa tu nombre completo.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_json(['error' => 'Ingresa un correo válido.'], 422);
if (strlen($telefono) > 40) api_json(['error' => 'El teléfono no puede superar 40 caracteres.'], 422);
if (strlen($password) < 8) api_json(['error' => 'La contraseña debe tener mínimo 8 caracteres.'], 422);

try {
    $pdo->beginTransaction();
    $check = $pdo->prepare('SELECT id FROM usuarios WHERE LOWER(email) = LOWER(?) LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) {
        $pdo->rollBack();
        api_json(['error' => 'Este correo ya está registrado. Inicia sesión.'], 409);
    }

    if ($telefono !== '') {
        $phoneCheck = $pdo->prepare("SELECT id FROM usuarios WHERE telefono = ? AND BTRIM(telefono) <> '' LIMIT 1");
        $phoneCheck->execute([$telefono]);
        if ($phoneCheck->fetch()) {
            $pdo->rollBack();
            api_json(['error' => 'Este teléfono ya está registrado.'], 409);
        }
    }

    $insert = $pdo->prepare('INSERT INTO usuarios (rol_id, nombre, email, telefono, password, debe_cambiar_password) VALUES (2, ?, ?, ?, ?, 0) RETURNING id, nombre, email, telefono, rol_id');
    $insert->execute([$nombre, $email, $telefono !== '' ? $telefono : null, password_hash($password, PASSWORD_DEFAULT)]);
    $user = $insert->fetch();
    if (!$user || asegurar_tarjeta_fidelidad((int)$user['id']) === null) {
        throw new RuntimeException('No se pudo crear la tarjeta del cliente.');
    }

    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO api_tokens (usuario_id, token_hash, expira_en) VALUES (?, ?, CURRENT_TIMESTAMP + INTERVAL '90 days')")
        ->execute([$user['id'], hash('sha256', $token)]);
    $pdo->commit();
    api_json(['token' => $token, 'usuario' => $user], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('API registro error: ' . $e->getMessage());
    api_json(['error' => 'No se pudo crear la cuenta. Verifica la migración de base de datos.'], 500);
}
