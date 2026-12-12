<?php
// admin/configuracion.php - Store & General Configuration
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $configs = [
            'nombre_tienda' => limpiar($_POST['nombre_tienda'] ?? 'Post Stick'),
            'eslogan' => limpiar($_POST['eslogan'] ?? 'Fresas hechas para enamorar ❤️'),
            'telefono_contacto' => limpiar($_POST['telefono_contacto'] ?? '000 000 0000'),
            'email_contacto' => limpiar($_POST['email_contacto'] ?? 'demo@poststick.local'),
            'direccion_principal' => limpiar($_POST['direccion_principal'] ?? ''),
            'costo_envio' => (float)($_POST['costo_envio'] ?? 5000),
            'color_primario' => limpiar($_POST['color_primario'] ?? '#D90429'),
            'color_hover' => limpiar($_POST['color_hover'] ?? '#EF233C'),
            'color_acento' => limpiar($_POST['color_acento'] ?? '#FF85A1'),
            'color_fondo' => limpiar($_POST['color_fondo'] ?? '#FFF0F3'),
            'color_oscuro' => limpiar($_POST['color_oscuro'] ?? '#3D2314'),
            'google_client_id' => limpiar($_POST['google_client_id'] ?? ''),
        ];

        foreach (['color_primario', 'color_hover', 'color_acento', 'color_fondo', 'color_oscuro'] as $color_key) {
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $configs[$color_key])) {
                $configs[$color_key] = '#D90429';
            }
        }

        try {
            foreach ($configs as $clave => $valor) {
                $stmt = $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON CONFLICT (clave) DO UPDATE SET valor = EXCLUDED.valor");
                $stmt->execute([$clave, $valor]);
            }
            $msg = 'Configuración guardada correctamente.';
        } catch (Exception $e) {
            error_log("Error guardar configuracion: " . $e->getMessage());
            $error = 'Ocurrió un error al guardar la configuración. Por favor intenta de nuevo.';
        }
    }
}

// Fetch current values
$conf = [
    'nombre_tienda' => get_config('nombre_tienda', 'Post Stick'),
    'eslogan' => get_config('eslogan', 'Fresas hechas para enamorar ❤️'),
    'telefono_contacto' => get_config('telefono_contacto', '000 000 0000'),
    'email_contacto' => get_config('email_contacto', 'demo@poststick.local'),
    'direccion_principal' => get_config('direccion_principal', 'Fusagasugá, Cundinamarca, Colombia'),
    'costo_envio' => get_config('costo_envio', '5000.00'),
    'color_primario' => color_config('color_primario', '#D90429'),
    'color_hover' => color_config('color_hover', '#EF233C'),
    'color_acento' => color_config('color_acento', '#FF85A1'),
    'color_fondo' => color_config('color_fondo', '#FFF0F3'),
    'color_oscuro' => color_config('color_oscuro', '#3D2314'),
    'google_client_id' => get_google_client_id(),
];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Configuración General ⚙️</h1>
        <p class="text-muted">Ajusta los parámetros del negocio y tarifas de domicilio</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 p-4">
            <form method="POST" action="configuracion.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                <h5 class="font-heading text-danger mb-3"><i class="fas fa-store me-2"></i> Información de Marca</h5>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label font-heading">Nombre de la Tienda</label>
                        <input type="text" name="nombre_tienda" class="form-control rounded-3" value="<?= htmlspecialchars($conf['nombre_tienda']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label font-heading">Eslogan de Marca</label>
                        <input type="text" name="eslogan" class="form-control rounded-3" value="<?= htmlspecialchars($conf['eslogan']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label font-heading">Teléfono / WhatsApp de Atención</label>
                        <input type="text" name="telefono_contacto" class="form-control rounded-3" value="<?= htmlspecialchars($conf['telefono_contacto']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label font-heading">Correo Electrónico de Contacto</label>
                        <input type="email" name="email_contacto" class="form-control rounded-3" value="<?= htmlspecialchars($conf['email_contacto']) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label font-heading">Dirección Principal Sede</label>
                        <input type="text" name="direccion_principal" class="form-control rounded-3" value="<?= htmlspecialchars($conf['direccion_principal']) ?>">
                    </div>
                </div>

                <h5 class="font-heading text-danger mb-3"><i class="fas fa-truck me-2"></i> Tarifas de Envíos</h5>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label font-heading">Costo de Domicilio (COP)</label>
                        <input type="number" step="500" name="costo_envio" class="form-control rounded-3" value="<?= htmlspecialchars($conf['costo_envio']) ?>" required>
                        <small class="text-muted">Valor cobrado por concepto de domicilio.</small>
                    </div>
                </div>

                <h5 class="font-heading text-danger mb-3"><i class="fas fa-palette me-2"></i> Paleta de colores</h5>
                <p class="text-muted small">Personaliza la apariencia de esta tienda. Los cambios se aplican al guardar.</p>
                <div class="row g-3 mb-4">
                    <div class="col-md-4"><label class="form-label">Color principal</label><input type="color" name="color_primario" class="form-control form-control-color w-100" value="<?= htmlspecialchars($conf['color_primario']) ?>"></div>
                    <div class="col-md-4"><label class="form-label">Color hover</label><input type="color" name="color_hover" class="form-control form-control-color w-100" value="<?= htmlspecialchars($conf['color_hover']) ?>"></div>
                    <div class="col-md-4"><label class="form-label">Color acento</label><input type="color" name="color_acento" class="form-control form-control-color w-100" value="<?= htmlspecialchars($conf['color_acento']) ?>"></div>
                    <div class="col-md-6"><label class="form-label">Fondo claro</label><input type="color" name="color_fondo" class="form-control form-control-color w-100" value="<?= htmlspecialchars($conf['color_fondo']) ?>"></div>
                    <div class="col-md-6"><label class="form-label">Color oscuro / pie de página</label><input type="color" name="color_oscuro" class="form-control form-control-color w-100" value="<?= htmlspecialchars($conf['color_oscuro']) ?>"></div>
                </div>

                <h5 class="font-heading text-danger mb-3"><i class="fab fa-google me-2"></i> Inicio de Sesión con Google</h5>
                <p class="text-muted small">Configura tu credencial de Google Cloud para habilitar el botón oficial de Google en Login y Registro.</p>
                <div class="row g-3 mb-4">
                    <div class="col-12">
                        <label class="form-label font-heading">Google Client ID (OAuth 2.0 Web Application)</label>
                        <input type="text" name="google_client_id" class="form-control rounded-3" value="<?= htmlspecialchars($conf['google_client_id']) ?>" placeholder="ej: 1234567890-abcdef.apps.googleusercontent.com">
                        <small class="text-muted">Obtén este ID en <a href="https://console.cloud.google.com/apis/credentials" target="_blank" class="text-danger fw-semibold">Google Cloud Console &rarr; Credenciales</a>.</small>
                    </div>
                </div>

                <button type="submit" class="btn btn-danger rounded-pill px-5 py-3 font-heading">
                    <i class="fas fa-save me-2"></i> GUARDAR CONFIGURACIÓN
                </button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
