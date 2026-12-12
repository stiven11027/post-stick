<?php
// google_login.php - Procesamiento de inicio de sesión con Google Identity Services (GIS)
require_once __DIR__ . '/config/db.php';

if (esta_autenticado()) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

$credential = trim((string)($_POST['credential'] ?? ''));
$acepta_legal = isset($_POST['acepta_legal']) && $_POST['acepta_legal'] === '1';

if (empty($credential)) {
    $_SESSION['login_error'] = 'No se recibió la credencial de autenticación de Google.';
    header("Location: login.php");
    exit;
}

// 1. Validar el ID Token con el endpoint oficial de Google. Nunca se usan
// los datos enviados por el navegador como identidad del usuario.
$url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential);

$payload_json = null;

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $payload_json = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($http_code !== 200) {
        $payload_json = null;
    }
}

if (!$payload_json) {
    $payload_json = @file_get_contents($url);
}

if (!$payload_json) {
    $_SESSION['login_error'] = 'No fue posible validar la identidad con Google. Por favor intenta de nuevo.';
    header("Location: login.php");
    exit;
}

$data = json_decode($payload_json, true);

if (!is_array($data)
    || empty($data['email'])
    || empty($data['sub'])
    || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)
    || !in_array($data['email_verified'] ?? null, [true, 1, '1', 'true'], true)
    || !in_array((string)($data['iss'] ?? ''), ['accounts.google.com', 'https://accounts.google.com'], true)
    || (int)($data['exp'] ?? 0) <= time()) {
    $_SESSION['login_error'] = 'La respuesta de Google no es válida o expiró.';
    header("Location: login.php");
    exit;
}

// 2. Validar que la audiencia coincida con el Client ID configurado (si está definido)
$configured_client_id = get_google_client_id();
if (empty($configured_client_id) || !isset($data['aud']) || !hash_equals($configured_client_id, (string)$data['aud'])) {
    $_SESSION['login_error'] = 'El token de Google no corresponde a esta aplicación.';
    header("Location: login.php");
    exit;
}

$email = strtolower(trim($data['email']));
$nombre = trim($data['name'] ?? explode('@', $email)[0]);
if (empty($nombre)) {
    $nombre = 'Usuario Google';
}

try {
    // 3. Vincular la cuenta por el ID inmutable de Google y, para cuentas
    // antiguas, por correo. La migración agrega usuarios.google_sub.
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT u.*, r.nombre AS nombre_rol
        FROM usuarios u
        JOIN roles r ON r.id = u.rol_id
        WHERE u.google_sub = ? OR LOWER(u.email) = LOWER(?)
        ORDER BY CASE WHEN u.google_sub = ? THEN 0 ELSE 1 END
        LIMIT 1 FOR UPDATE");
    $stmt->execute([(string)$data['sub'], $email, (string)$data['sub']]);
    $user = $stmt->fetch();

    if ($user) {
        // Una cuenta ya vinculada a otro Google no se puede sustituir solo
        // porque comparta el correo: evita apropiación de cuentas.
        if (!empty($user['google_sub']) && !hash_equals((string)$user['google_sub'], (string)$data['sub'])) {
            throw new RuntimeException('Esta cuenta ya está vinculada a otra cuenta de Google.');
        }
        if (empty($user['google_sub'])) {
            $link = $pdo->prepare('UPDATE usuarios SET google_sub = ? WHERE id = ?');
            $link->execute([(string)$data['sub'], $user['id']]);
        }
    } else {
        if (!$acepta_legal) {
            throw new RuntimeException('Debes aceptar la Política de privacidad y los Términos y condiciones para crear tu cuenta.');
        }
        // Registrar automáticamente como nuevo Cliente (rol_id = 2)
        $dummy_pwd = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $stmt_ins = $pdo->prepare("
            INSERT INTO usuarios (rol_id, nombre, email, password, google_sub, debe_cambiar_password)
            VALUES (2, ?, ?, ?, ?, 0)
            RETURNING id, rol_id, nombre, email, debe_cambiar_password
        ");
        $stmt_ins->execute([$nombre, $email, $dummy_pwd, (string)$data['sub']]);
        $user = $stmt_ins->fetch();
        $user['nombre_rol'] = 'Cliente';
    }

    // Cada nuevo usuario de Google recibe su tarjeta digital automáticamente.
    if ((int)$user['rol_id'] === 2) {
        if (asegurar_tarjeta_fidelidad((int)$user['id']) === null) {
            throw new RuntimeException('No se pudo crear la tarjeta de fidelidad de la cuenta.');
        }
    }
    $pdo->commit();

    // 4. Limpiar contadores de intentos fallidos de login
    unset($_SESSION['login_attempts'], $_SESSION['login_lockout_time']);

    // 5. Preservar sesión del carrito antes de regenerar ID
    $cart_sess = $_SESSION['cart_session_id'] ?? '';
    $redirect_after_login = $_SESSION['redirect_after_login'] ?? '';
    unset($_SESSION['redirect_after_login']);

    // Regenerar ID de sesión para prevenir Session Fixation
    session_regenerate_id(true);

    $_SESSION['usuario_id'] = $user['id'];
    $_SESSION['usuario_nombre'] = $user['nombre'];
    $_SESSION['usuario_email'] = $user['email'];
    $_SESSION['usuario_rol'] = $user['rol_id'];
    $_SESSION['usuario_rol_nombre'] = $user['nombre_rol'] ?? 'Cliente';

    // 6. Asignar el carrito previo de invitado al usuario autenticado
    if ($cart_sess) {
        $_SESSION['cart_session_id'] = session_id();
        $stmt_uc = $pdo->prepare("SELECT id FROM carrito WHERE usuario_id = ?");
        $stmt_uc->execute([$user['id']]);
        $user_cart = $stmt_uc->fetch();
        if ($user_cart) {
            $stmt_gc = $pdo->prepare("SELECT id FROM carrito WHERE session_id = ? AND id != ?");
            $stmt_gc->execute([$cart_sess, $user_cart['id']]);
            $guest_cart = $stmt_gc->fetch();
            if ($guest_cart) {
                $pdo->prepare("UPDATE carrito_detalle SET carrito_id = ? WHERE carrito_id = ?")->execute([$user_cart['id'], $guest_cart['id']]);
                $pdo->prepare("DELETE FROM carrito WHERE id = ?")->execute([$guest_cart['id']]);
            }
        } else {
            $pdo->prepare("UPDATE carrito SET usuario_id = ? WHERE session_id = ?")->execute([$user['id'], $cart_sess]);
        }
    }

    session_write_close();

    if ($redirect_after_login === 'checkout.php') {
        header('Location: checkout.php');
        exit;
    }
    if (es_admin()) {
        header("Location: admin/index.php");
    } else {
        header("Location: index.php");
    }
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error google_login: " . $e->getMessage());
    $_SESSION['login_error'] = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'No se pudo crear o iniciar la cuenta con Google. Verifica que ejecutaste database/migration_mejoras.sql.';
    header("Location: login.php");
    exit;
}
