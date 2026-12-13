<?php
// perfil.php - Customer Account Profile Management
require_once __DIR__ . '/config/db.php';

if (!esta_autenticado()) {
    header("Location: login.php");
    exit;
}

// El personal operativo no tiene módulo de perfil ni permiso para cambiar su contraseña.
if (es_empleado()) {
    header("Location: admin/index.php");
    exit;
}

$user_id = $_SESSION['usuario_id'];
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Tu sesión de formulario ha expirado. Por favor intenta de nuevo.';
    } else {
        $nombre = limpiar($_POST['nombre'] ?? '');
        $telefono = limpiar($_POST['telefono'] ?? '');
        $direccion = limpiar($_POST['direccion'] ?? '');
        $password_actual = $_POST['password_actual'] ?? '';
        $password_nueva = $_POST['password_nueva'] ?? '';

        if (empty($nombre)) {
            $error = 'El nombre no puede estar vacío.';
        } else {
            try {
                $proceed = true;
                if (!empty($password_nueva)) {
                    // Verify current password before updating (Item 3)
                    $stmt_pwd = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
                    $stmt_pwd->execute([$user_id]);
                    $curr_user = $stmt_pwd->fetch();

                    if (!$curr_user || !password_verify($password_actual, $curr_user['password'])) {
                        $error = 'La contraseña actual es incorrecta.';
                        $proceed = false;
                    } elseif (strlen($password_nueva) < 8) {
                        $error = 'La nueva contraseña debe tener al menos 8 caracteres.';
                        $proceed = false;
                    } else {
                        $hash = password_hash($password_nueva, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare("UPDATE usuarios SET nombre = ?, telefono = ?, direccion = ?, password = ?, debe_cambiar_password = 0 WHERE id = ?");
                        $stmt->execute([$nombre, $telefono, $direccion, $hash, $user_id]);
                        unset($_SESSION['debe_cambiar_password']);
                        $msg = 'Perfil y contraseña actualizados exitosamente.';
                    }
                }
                
                if ($proceed && empty($password_nueva)) {
                    $stmt = $pdo->prepare("UPDATE usuarios SET nombre = ?, telefono = ?, direccion = ? WHERE id = ?");
                    $stmt->execute([$nombre, $telefono, $direccion, $user_id]);
                    $msg = 'Perfil actualizado exitosamente.';
                }

                if ($proceed) {
                    $_SESSION['usuario_nombre'] = $nombre;
                }
            } catch (Exception $e) {
                error_log("Error actualizar perfil: " . $e->getMessage());
                $error = 'Ocurrió un error al actualizar el perfil. Por favor intenta de nuevo.';
            }
        }
    }
}

// Fetch Profile Data
try {
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    $card_stmt = $pdo->prepare("SELECT codigo, sellos, premios_entregados FROM tarjetas_fidelidad WHERE usuario_id = ? LIMIT 1");
    $card_stmt->execute([$user_id]);
    $tarjeta = $card_stmt->fetch() ?: null;
} catch (Exception $e) {
    error_log("Error cargar perfil: " . $e->getMessage());
    die("Ocurrió un error al cargar el perfil.");
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card border-0 shadow-lg rounded-4 p-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="bg-danger text-white rounded-circle p-3 fs-3">
                        <i class="fas fa-user"></i>
                    </div>
                    <div>
                        <h2 class="font-heading mb-0">Mi Perfil</h2>
                        <p class="text-muted mb-0">Administra tus datos de contacto</p>
                    </div>
                </div>

                <?php if (!empty($_SESSION['debe_cambiar_password']) || isset($_GET['force_password_change'])): ?>
                    <div class="alert alert-warning rounded-3 py-3 mb-4">
                        <i class="fas fa-exclamation-triangle me-2"></i> Por motivos de seguridad, debes cambiar tu contraseña por defecto antes de continuar.
                    </div>
                <?php endif; ?>

                <?php if ($msg): ?>
                    <div class="alert alert-success rounded-3 py-2"><?= htmlspecialchars($msg) ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger rounded-3 py-2"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <?php if ($tarjeta): ?>
                    <div class="bg-light rounded-4 p-3 mb-4 border">
                        <div class="small text-muted">Mi tarjeta de sellos</div>
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="text-danger fs-4"><?= htmlspecialchars($tarjeta['codigo']) ?></strong>
                            <span class="badge bg-danger rounded-pill"><?= (int)$tarjeta['sellos'] ?>/10 sellos</span>
                        </div>
                        <div class="small text-muted mt-1">Muéstrala en caja por nombre o por este código.</div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="perfil.php">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                    <div class="mb-3">
                        <label class="form-label font-heading">Nombre Completo</label>
                        <input type="text" name="nombre" class="form-control rounded-3" value="<?= htmlspecialchars($user['nombre']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Correo Electrónico</label>
                        <input type="email" class="form-control rounded-3 bg-light" value="<?= htmlspecialchars($user['email']) ?>" readonly>
                        <small class="text-muted">El correo electrónico no se puede modificar.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Teléfono / WhatsApp</label>
                        <input type="tel" name="telefono" class="form-control rounded-3" value="<?= htmlspecialchars((string)($user['telefono'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Dirección por Defecto</label>
                        <input type="text" name="direccion" class="form-control rounded-3" value="<?= htmlspecialchars((string)($user['direccion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Contraseña Actual (Requerida solo si vas a cambiarla)</label>
                        <input type="password" name="password_actual" class="form-control rounded-3" placeholder="Tu contraseña actual">
                    </div>

                    <div class="mb-4">
                        <label class="form-label font-heading">Nueva Contraseña (Opcional, min 8 caracteres)</label>
                        <input type="password" name="password_nueva" class="form-control rounded-3" minlength="8" placeholder="Nueva contraseña (mínimo 8 caracteres)">
                    </div>

                    <button type="submit" class="btn btn-poststick w-100 py-3">GUARDAR CAMBIOS</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
