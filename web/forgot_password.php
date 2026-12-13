<?php
// forgot_password.php - Recuperación de contraseña local
require_once __DIR__ . '/config/db.php';

if (esta_autenticado()) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = limpiar($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Tu sesión de formulario ha expirado. Intenta de nuevo.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo electrónico válido.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } elseif ($password !== $password_confirm) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT u.id, r.id AS rol_id, r.tipo, r.nombre, r.puede_gestionar_roles
                FROM usuarios u LEFT JOIN roles r ON r.id = u.rol_id
                WHERE LOWER(u.email) = LOWER(?) LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // No revelamos si el correo existe. El mensaje es el mismo en ambos casos.
            $esEmpleado = $user && ($user['tipo'] ?? '') === 'tienda'
                && (stripos((string)($user['nombre'] ?? ''), 'emplead') !== false
                    || ((int)($user['puede_gestionar_roles'] ?? 0) !== 1 && (int)($user['rol_id'] ?? 0) !== 3));
            if ($user && !$esEmpleado) {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $update = $pdo->prepare('UPDATE usuarios SET password = ?, debe_cambiar_password = 0 WHERE id = ?');
                $update->execute([$hash, $user['id']]);
            }

            $success = 'Si el correo está registrado, la contraseña fue actualizada. Ya puedes iniciar sesión.';
            $email = '';
        } catch (Exception $e) {
            error_log('Error recuperación contraseña: ' . $e->getMessage());
            $error = 'Ocurrió un error en el sistema. Intenta de nuevo.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card border-0 shadow-lg rounded-4 p-4">
                <div class="text-center mb-4">
                    <span class="display-4">▦</span>
                    <h2 class="font-heading text-danger">Recuperar contraseña</h2>
                    <p class="text-muted">Actualiza la contraseña de tu cuenta</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger rounded-3 py-2"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success rounded-3 py-2"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <form method="POST" action="forgot_password.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <div class="mb-3">
                        <label class="form-label font-heading">Correo electrónico</label>
                        <input type="email" name="email" class="form-control rounded-3" value="<?= htmlspecialchars($email) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-heading">Nueva contraseña</label>
                        <input type="password" name="password" class="form-control rounded-3" minlength="6" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label font-heading">Confirmar contraseña</label>
                        <input type="password" name="password_confirm" class="form-control rounded-3" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-poststick w-100 py-3 mb-3">CAMBIAR CONTRASEÑA</button>
                </form>
                <div class="text-center"><a href="login.php" class="text-danger fw-bold">Volver a iniciar sesión</a></div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
