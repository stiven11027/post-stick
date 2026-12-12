<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();

// El perfil no es un módulo disponible para personal operativo. Se valida
// también en GET para impedir el acceso mediante un enlace directo.
$roleStmt = $pdo->prepare('SELECT r.nombre, r.tipo, r.puede_gestionar_roles FROM usuarios u LEFT JOIN roles r ON r.id = u.rol_id WHERE u.id = ? LIMIT 1');
$roleStmt->execute([$user['id']]);
$role = $roleStmt->fetch() ?: [];
$roleName = strtolower(trim((string)($role['nombre'] ?? '')));
$esEmpleado = ($role['tipo'] ?? '') === 'tienda'
    && (strpos($roleName, 'emplead') !== false
        || ((int)($role['puede_gestionar_roles'] ?? 0) !== 1 && (int)($user['rol_id'] ?? 0) !== 3));
if ($esEmpleado) {
    api_json(['error' => 'El rol Empleado no tiene acceso al módulo de perfil.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = api_body();

    $nombre = trim((string)($body['nombre'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $telefono = trim((string)($body['telefono'] ?? ''));
    $direccion = trim((string)($body['direccion'] ?? ''));
    $passwordActual = (string)($body['password_actual'] ?? '');
    $passwordNueva = (string)($body['password_nueva'] ?? '');

    if ($nombre === '') api_json(['error' => 'El nombre no puede estar vacío.'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_json(['error' => 'Ingresa un correo válido.'], 422);
    if (mb_strlen($nombre) > 120) api_json(['error' => 'El nombre es demasiado largo.'], 422);
    if (mb_strlen($telefono) > 40) api_json(['error' => 'El teléfono es demasiado largo.'], 422);
    if (mb_strlen($direccion) > 255) api_json(['error' => 'La dirección es demasiado larga.'], 422);

    $cambiarPassword = $passwordActual !== '' || $passwordNueva !== '';
    if ($cambiarPassword) {
        if ($passwordActual === '' || $passwordNueva === '') {
            api_json(['error' => 'Para cambiar la contraseña debes completar ambos campos.'], 422);
        }
        if (mb_strlen($passwordNueva) < 8) {
            api_json(['error' => 'La nueva contraseña debe tener al menos 8 caracteres.'], 422);
        }
        $passwordStmt = $pdo->prepare('SELECT password FROM usuarios WHERE id = ? LIMIT 1');
        $passwordStmt->execute([$user['id']]);
        $hash = (string)$passwordStmt->fetchColumn();
        if ($hash === '' || !password_verify($passwordActual, $hash)) {
            api_json(['error' => 'La contraseña actual no es correcta.'], 422);
        }
    }

    $emailCheck = $pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email) = LOWER(?) AND id <> ? LIMIT 1');
    $emailCheck->execute([$email, $user['id']]);
    if ($emailCheck->fetchColumn()) api_json(['error' => 'Ese correo ya está registrado por otro usuario.'], 409);
    if ($telefono !== '') {
        $phoneCheck = $pdo->prepare('SELECT 1 FROM usuarios WHERE telefono = ? AND id <> ? LIMIT 1');
        $phoneCheck->execute([$telefono, $user['id']]);
        if ($phoneCheck->fetchColumn()) api_json(['error' => 'Ese teléfono ya está registrado por otro usuario.'], 409);
    }

    if ($cambiarPassword) {
        $stmt = $pdo->prepare('UPDATE usuarios SET nombre = ?, email = ?, telefono = ?, direccion = ?, password = ?, debe_cambiar_password = FALSE WHERE id = ?');
        $stmt->execute([$nombre, $email, $telefono ?: null, $direccion, password_hash($passwordNueva, PASSWORD_DEFAULT), $user['id']]);
    } else {
        $stmt = $pdo->prepare('UPDATE usuarios SET nombre = ?, email = ?, telefono = ?, direccion = ? WHERE id = ?');
        $stmt->execute([$nombre, $email, $telefono ?: null, $direccion, $user['id']]);
    }
}

$stmt = $pdo->prepare('SELECT u.id, u.nombre, u.email, u.telefono, u.direccion, u.rol_id, r.nombre AS rol_nombre FROM usuarios u LEFT JOIN roles r ON r.id = u.rol_id WHERE u.id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch() ?: $user;
$profile['permisos'] = api_user_permissions($profile);
api_json(['usuario' => $profile]);
