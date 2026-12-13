<?php
// login.php - User Login Page
require_once __DIR__ . '/config/db.php';

if (esta_autenticado()) {
    header("Location: index.php");
    exit;
}

$error = '';
if (!empty($_SESSION['login_error'])) {
    $error = $_SESSION['login_error'];
    unset($_SESSION['login_error']);
}

// Check temporary lockout
$now = time();
$lockout_time = $_SESSION['login_lockout_time'] ?? 0;

if ($lockout_time > $now) {
    $remaining_minutes = ceil(($lockout_time - $now) / 60);
    $error = "Has excedido el límite de 5 intentos fallidos. Tu acceso está bloqueado temporalmente. Intenta de nuevo en {$remaining_minutes} minuto(s).";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($lockout_time > 0 && $lockout_time <= $now) {
        unset($_SESSION['login_lockout_time']);
        $_SESSION['login_attempts'] = 0;
    }

    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Tu sesión de formulario ha expirado. Por favor intenta ingresar de nuevo.';
    } else {
        $email = limpiar($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Por favor ingresa tu correo y contraseña.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT u.*, r.nombre as nombre_rol FROM usuarios u JOIN roles r ON u.rol_id = r.id WHERE u.email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    // Clear rate limiting counter
                    unset($_SESSION['login_attempts'], $_SESSION['login_lockout_time']);

                    // Capture cart session before regenerating session ID (Item 4)
                    $cart_sess = $_SESSION['cart_session_id'] ?? '';
                    $redirect_after_login = $_SESSION['redirect_after_login'] ?? '';
                    unset($_SESSION['redirect_after_login']);

                    // Fix session fixation (Item 4)
                    session_regenerate_id(true);

                    $_SESSION['usuario_id'] = $user['id'];
                    $_SESSION['usuario_nombre'] = $user['nombre'];
                    $_SESSION['usuario_email'] = $user['email'];
                    $_SESSION['usuario_rol'] = $user['rol_id'];
                    $_SESSION['usuario_rol_nombre'] = $user['nombre_rol'];

                    // Re-assign cart session if any exists safely without duplicate key collision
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

                    // Explicitly commit session data and release session file lock before redirect
                    session_write_close();

                    // Los empleados no tienen módulo de perfil ni pueden cambiar su
                    // contraseña desde la aplicación. Si tienen una contraseña
                    // temporal, deben ser enviados al panel operativo para que el
                    // administrador de tienda la gestione.
                    if (!empty($user['debe_cambiar_password']) && !es_empleado()) {
                        header("Location: perfil.php?force_password_change=1");
                        exit;
                    }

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
                } else {
                    // Increment failed attempts (Vulnerability #6)
                    $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;

                    if ($_SESSION['login_attempts'] >= 5) {
                        $_SESSION['login_lockout_time'] = time() + 300; // 5 minutes lockout
                        $error = 'Has alcanzado el límite de 5 intentos fallidos consecutivos. Tu acceso ha sido bloqueado temporalmente por 5 minutos.';
                    } else {
                        $restantes = 5 - $_SESSION['login_attempts'];
                        $error = "Correo electrónico o contraseña incorrectos. Quedan {$restantes} intento(s) antes del bloqueo.";
                    }
                }
            } catch (Exception $e) {
                error_log("Error login: " . $e->getMessage());
                $error = 'Ocurrió un error en el sistema. Por favor intenta de nuevo.';
            }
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
                    <span class="display-4">🍓</span>
                    <h2 class="font-heading text-danger">Iniciar Sesión</h2>
                    <p class="text-muted">Accede a tu cuenta Post Stick</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger rounded-3 py-2">
                        <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <div id="firstLoginLegalNotice" class="alert alert-light border rounded-3 small mb-4">
                    <div class="d-flex gap-2 align-items-start">
                        <i class="fas fa-shield-alt text-danger mt-1"></i>
                        <div>
                            <div id="firstLoginLegalCopy">
                            <strong>Antes de crear tu cuenta</strong>
                            <p class="mb-2">Para registrarte manualmente o con Google trataremos tus datos para crear la cuenta, gestionar pedidos y brindarte atención.</p>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="acepta_legal_google" value="1">
                                <label class="form-check-label" for="acepta_legal_google">Acepto la <a href="privacidad.php" target="_blank" rel="noopener">Política de privacidad</a> y los <a href="terminos.php" target="_blank" rel="noopener">Términos y condiciones</a>.</label>
                            </div>
                            <button type="button" class="btn btn-link btn-sm px-0 text-danger" id="dismissFirstLoginNotice">Entendido</button>
                        </div>
                    </div>
                </div>

                <form method="POST" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                    <div class="mb-3">
                        <label class="form-label font-heading">Correo Electrónico</label>
                        <input type="email" name="email" class="form-control rounded-3" placeholder="demo@poststick.local" required>
                    </div>

                    <div class="mb-4">
                        <label class="form-label font-heading">Contraseña</label>
                        <input type="password" name="password" class="form-control rounded-3" placeholder="••••••••" required>
                    </div>

                    <button type="submit" class="btn btn-poststick w-100 py-3 mb-3">INGRESAR</button>
                </form>

                <div class="d-flex align-items-center my-3">
                    <hr class="flex-grow-1 my-0 text-muted opacity-25">
                    <span class="px-3 text-muted small text-uppercase fw-semibold" style="font-size: 0.75rem;">o accede con</span>
                    <hr class="flex-grow-1 my-0 text-muted opacity-25">
                </div>

                <?php 
                $google_client_id = get_google_client_id();
                if (!empty($google_client_id)): 
                ?>
                    <!-- Google Identity Services (GIS) Oficial -->
                    <div id="g_id_onload"
                         data-client_id="<?= htmlspecialchars($google_client_id) ?>"
                         data-context="signin"
                         data-ux_mode="popup"
                         data-callback="handleGoogleSignIn"
                         data-auto_prompt="false">
                    </div>
                    <div class="d-flex justify-content-center mb-3">
                        <div class="g_id_signin"
                             data-type="standard"
                             data-shape="pill"
                             data-theme="outline"
                             data-text="signin_with"
                             data-size="large"
                             data-logo_alignment="left"
                             data-width="380">
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Botón visual estilizado (Listo para activar con Google Client ID) -->
                    <button type="button" class="btn btn-outline-secondary w-100 py-2 mb-3 rounded-pill d-flex align-items-center justify-content-center gap-2 shadow-sm" onclick="showGoogleSetupModal()" style="background:#fff; color:#3c4043; border-color:#dadce0; font-weight:500; font-size:0.95rem;">
                        <svg width="18" height="18" viewBox="0 0 48 48">
                            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.79l7.97-6.2z"/>
                            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                        </svg>
                        <span>Iniciar sesión con Google</span>
                    </button>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <p class="mb-2"><a href="forgot_password.php" class="text-danger">¿Olvidaste tu contraseña?</a></p>
                    <p class="mb-0">¿Aún no tienes cuenta? <a href="registro.php" class="text-danger fw-bold">Regístrate aquí</a></p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal informativo para configuración de Google Client ID -->
<div class="modal fade" id="googleSetupModal" tabindex="-1" aria-labelledby="googleSetupModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <svg width="24" height="24" viewBox="0 0 48 48">
                        <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                        <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                        <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.79l7.97-6.2z"/>
                        <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                    </svg>
                    <h5 class="modal-title font-heading mb-0" id="googleSetupModalLabel">Inicio de Sesión con Google</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-3">
                <p class="text-muted small">El botón y el procesador de inicio de sesión con Google ya están programados. Para activarlo con tu cuenta de Google Cloud:</p>
                <ol class="small text-muted ps-3 mb-3">
                    <li class="mb-1">Ingresa a <a href="https://console.cloud.google.com/apis/credentials" target="_blank" class="text-danger fw-semibold">Google Cloud Console &rarr; Credenciales</a>.</li>
                    <li class="mb-1">Crea un <strong>ID de cliente de OAuth</strong> (Tipo: <em>Aplicación web</em>).</li>
                    <li class="mb-1">En <em>Orígenes autorizados de JavaScript</em> agrega tu dominio (ej: <code>http://localhost:8080</code> o tu URL en producción).</li>
                    <li>Guarda tu <strong>Client ID</strong> en tu archivo <code>.env</code> (<code>GOOGLE_CLIENT_ID=...</code>) o en <strong>Admin &gt; Configuración</strong>.</li>
                </ol>
                <div class="alert alert-light border small text-dark mb-0">
                    <i class="fas fa-check-circle text-success me-1"></i>
                    Al registrar tu Client ID, este mensaje desaparecerá y los clientes podrán iniciar sesión con 1 solo clic.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-danger rounded-pill px-4" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>

<script src="https://accounts.google.com/gsi/client" async defer></script>
<script>
function handleGoogleSignIn(response) {
    if (!response || !response.credential) {
        alert('No se pudo obtener la credencial de Google.');
        return;
    }
    const legalConsent = document.getElementById('acepta_legal_google');
    if (!legalConsent || !legalConsent.checked) {
        document.getElementById('firstLoginLegalNotice')?.classList.add('border-danger');
        legalConsent?.focus();
        alert('Acepta la Política de privacidad y los Términos y condiciones para crear tu cuenta.');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'google_login.php';

    const inputCred = document.createElement('input');
    inputCred.type = 'hidden';
    inputCred.name = 'credential';
    inputCred.value = response.credential;
    form.appendChild(inputCred);
    const inputLegal = document.createElement('input');
    inputLegal.type = 'hidden';
    inputLegal.name = 'acepta_legal';
    inputLegal.value = '1';
    form.appendChild(inputLegal);

    document.body.appendChild(form);
    form.submit();
}

function showGoogleSetupModal() {
    const modalEl = document.getElementById('googleSetupModal');
    if (modalEl) {
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const noticeKey = 'pos_stic_login_legal_notice_seen';
    const notice = document.getElementById('firstLoginLegalNotice');
    const dismiss = document.getElementById('dismissFirstLoginNotice');
    if (notice && localStorage.getItem(noticeKey)) document.getElementById('firstLoginLegalCopy')?.classList.add('d-none');
    dismiss?.addEventListener('click', function () {
        localStorage.setItem(noticeKey, '1');
        document.getElementById('firstLoginLegalCopy')?.classList.add('d-none');
        dismiss.classList.add('d-none');
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
