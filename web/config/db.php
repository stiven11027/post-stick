<?php
ob_start();
date_default_timezone_set('America/Bogota');

// Carga opcional de variables locales sin exponer credenciales en el repositorio.
$env_file = __DIR__ . '/../.env';
if (is_readable($env_file)) {
    foreach (file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $env_line) {
        $env_line = trim($env_line);
        if ($env_line === '' || $env_line[0] === '#' || strpos($env_line, '=') === false) continue;
        [$env_key, $env_value] = explode('=', $env_line, 2);
        $env_key = trim($env_key); $env_value = trim($env_value);
        if (strlen($env_value) >= 2 && (($env_value[0] === '"' && substr($env_value, -1) === '"') || ($env_value[0] === "'" && substr($env_value, -1) === "'"))) {
            $env_value = substr($env_value, 1, -1);
        }
        if (getenv($env_key) === false) putenv($env_key . '=' . $env_value);
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_name('POSTSTICK_SESSID');
    // Render termina TLS delante del contenedor y comunica el protocolo original
    // mediante X-Forwarded-Proto. Reconocerlo evita enviar la sesión sin Secure.
    $forwarded_proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    $is_https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwarded_proto === 'https';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Evitar que el navegador guarde en cache paginas que dependen de la sesion
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

// CSP aplicada y conservada en modo reporte para detectar recursos nuevos.
$csp_policy = "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://accounts.google.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:; img-src 'self' data: blob: https:; connect-src 'self' https://accounts.google.com https://oauth2.googleapis.com; frame-src 'self' https://accounts.google.com;";
header('Content-Security-Policy: ' . $csp_policy);
header('Content-Security-Policy-Report-Only: ' . $csp_policy);

// Support DATABASE_URL if present as fallback (Render Managed PostgreSQL)
if (getenv('DATABASE_URL') && (!getenv('DB_HOST') || trim(getenv('DB_HOST')) === '')) {
    $db_parts = parse_url(getenv('DATABASE_URL'));
    if ($db_parts) {
        if (!empty($db_parts['host'])) putenv('DB_HOST=' . $db_parts['host']);
        if (!empty($db_parts['user'])) putenv('DB_USER=' . $db_parts['user']);
        if (isset($db_parts['pass'])) putenv('DB_PASS=' . $db_parts['pass']);
        if (!empty($db_parts['path'])) putenv('DB_NAME=' . ltrim($db_parts['path'], '/'));
        if (!empty($db_parts['port'])) putenv('DB_PORT=' . $db_parts['port']);
    }
}

$required_env = ['DB_HOST', 'DB_USER', 'DB_PASS', 'DB_NAME', 'SITE_URL'];
$missing_env = array_filter($required_env, static function ($name) {
    $value = getenv($name);
    return $value === false || trim($value) === '';
});
if ($missing_env) {
    error_log('Missing required environment variables: ' . implode(', ', $missing_env));
    http_response_code(500);
    die('<div style="font-family:sans-serif;text-align:center;padding:50px;"><h2 style="color:#d90429;">POST STICK - Configuración incompleta</h2><p>El servicio no está disponible temporalmente.</p></div>');
}

define('DB_HOST', getenv('DB_HOST'));
define('DB_USER', getenv('DB_USER'));
$db_pass = getenv('DB_PASS');
define('DB_PASS', $db_pass === false ? '' : $db_pass);
define('DB_NAME', getenv('DB_NAME'));
define('SITE_URL', getenv('SITE_URL'));
$db_port = getenv('DB_PORT') ?: '5432';
$db_sslmode = getenv('DB_SSLMODE') ?: 'prefer';

if (!ctype_digit($db_port) || (int)$db_port < 1 || (int)$db_port > 65535) {
    error_log('DB_PORT must be a valid TCP port number.');
    http_response_code(500);
    die('<div style="font-family:sans-serif;text-align:center;padding:50px;"><h2 style="color:#d90429;">POST STICK - Configuración incompleta</h2><p>El servicio no está disponible temporalmente.</p></div>');
}

if (!in_array($db_sslmode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
    error_log('DB_SSLMODE is invalid.');
    http_response_code(500);
    die('<div style="font-family:sans-serif;text-align:center;padding:50px;"><h2 style="color:#d90429;">POST STICK - Configuración incompleta</h2><p>El servicio no está disponible temporalmente.</p></div>');
}

define('DB_PORT', (int)$db_port);
define('DB_SSLMODE', $db_sslmode);

// La carpeta de imágenes puede apuntar a un disco persistente de Render.
// En desarrollo conserva el comportamiento actual dentro de assets/img.
$image_upload_dir = getenv('IMAGE_UPLOAD_DIR');
$image_upload_url = getenv('IMAGE_UPLOAD_URL');
define('IMAGE_UPLOAD_DIR', $image_upload_dir !== false && trim($image_upload_dir) !== ''
    ? rtrim(trim($image_upload_dir), '/\\')
    : __DIR__ . '/../assets/img');
define('IMAGE_UPLOAD_URL', $image_upload_url !== false && trim($image_upload_url) !== ''
    ? trim($image_upload_url, '/\\')
    : 'assets/img');

function sitio_url_publico(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (in_array($host, ['post-stick-dbbq.onrender.com', 'localhost', '127.0.0.1'], true)) {
        $forwarded = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        $scheme = $forwarded === 'https' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $host;
    }
    return rtrim(SITE_URL, '/');
}

function imagen_url_publica(?string $imagen): string
{
    $imagen = trim((string) $imagen);
    $base = sitio_url_publico();
    $fallback = $base . '/assets/img/hero_fresas_crema.jpg';
    if ($imagen === '') return $fallback;

    if (preg_match('#^https?://#i', $imagen)) {
        $ruta = parse_url($imagen, PHP_URL_PATH) ?: '';
        // Render Free no conserva el filesystem entre despliegues. Las rutas
        // antiguas de uploads ya no son confiables; usa el respaldo para no
        // renderizar una imagen rota. Las nuevas imágenes usan la tabla BYTEA.
        if (str_starts_with($ruta, '/storage/uploads/')) {
            return $fallback;
        }
        if (str_starts_with($ruta, '/assets/')) {
            $imagen = ltrim($ruta, '/');
        } else {
            return $imagen;
        }
    }

    if (str_starts_with('/' . ltrim($imagen, '/'), '/storage/uploads/')) {
        return $fallback;
    }

    $relative = ltrim($imagen, '/');
    $local_file = __DIR__ . '/../' . $relative;
    $extension = strtolower(pathinfo($local_file, PATHINFO_EXTENSION));
    if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
        $optimized = substr($local_file, 0, -strlen($extension)) . 'webp';
        if (is_file($optimized)) {
            $relative = substr($relative, 0, -strlen($extension)) . 'webp';
        }
    }
    return $base . '/' . $relative;
}

try {
    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        DB_HOST,
        (int)$db_port,
        DB_NAME,
        $db_sslmode
    );
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Render suele ejecutar PostgreSQL en UTC. Fijamos la zona de la sesión
    // para que CURRENT_DATE/CURRENT_TIMESTAMP coincidan con la hora de Colombia.
    $pdo->exec("SET TIME ZONE 'America/Bogota'");
} catch (PDOException $e) {
    error_log("DB Connection Error: " . $e->getMessage());
    http_response_code(500);
    die("<div style='font-family:sans-serif; text-align:center; padding:50px;'>
            <h2 style='color:#d90429;'>🍓 POST STICK - Servicio No Disponible</h2>
            <p>El servicio no está disponible temporalmente por mantenimiento o conexión.</p>
         </div>");
}

// Actualiza los datos de ubicación heredados de la instalación inicial.
// Solo reemplaza los valores exactos asociados a las sedes antiguas de Bogotá;
// no modifica direcciones personalizadas registradas por los usuarios.
try {
    $pdo->exec("UPDATE configuracion
        SET valor = 'Fusagasugá, Cundinamarca, Colombia'
        WHERE clave = 'direccion_principal'
          AND (valor ILIKE '%Bogot%' OR valor ILIKE '%Calle 63%')");
    $pdo->exec("UPDATE sucursales
        SET direccion = 'Fusagasugá, Cundinamarca'
        WHERE direccion ILIKE '%Bogot%' OR direccion ILIKE '%Calle 63%' OR direccion ILIKE '%Carrera 14%'");
    $pdo->exec("UPDATE puntos_recogida
        SET nombre = CASE id
            WHEN 1 THEN 'Post Stick Fusagasugá Centro'
            WHEN 2 THEN 'Post Stick Fusagasugá'
            ELSE nombre
        END,
        direccion = 'Fusagasugá, Cundinamarca'
        WHERE direccion ILIKE '%Bogot%' OR direccion ILIKE '%Calle 63%' OR direccion ILIKE '%Carrera 14%'");
} catch (PDOException $e) {
    error_log('No se pudo actualizar la ubicación de las sedes: ' . $e->getMessage());
}

// Garantiza la auditoría de tarjetas de sellos en instalaciones existentes.
// Es idempotente y evita que una operación de fidelidad se quede sin trazabilidad.
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS historial_sellos (
        id SERIAL PRIMARY KEY,
        tarjeta_id INT NOT NULL REFERENCES tarjetas_fidelidad(id) ON DELETE CASCADE,
        cliente_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
        empleado_id INT REFERENCES usuarios(id) ON DELETE SET NULL,
        accion VARCHAR(30) NOT NULL CHECK (accion IN ('agregar_sello', 'redimir')),
        sellos_antes INT NOT NULL CHECK (sellos_antes BETWEEN 0 AND 10),
        sellos_despues INT NOT NULL CHECK (sellos_despues BETWEEN 0 AND 10),
        fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS historial_sellos_fecha_idx ON historial_sellos(fecha_creacion DESC)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS historial_sellos_tarjeta_idx ON historial_sellos(tarjeta_id)');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS usuarios_email_lower_unique ON usuarios (LOWER(email))');
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS usuarios_telefono_unique ON usuarios (telefono) WHERE telefono IS NOT NULL AND BTRIM(telefono) <> ''");
    $pdo->exec('ALTER TABLE puntos_recogida ADD COLUMN IF NOT EXISTS sucursal_id INT REFERENCES sucursales(id) ON DELETE RESTRICT');
    $pdo->exec('UPDATE puntos_recogida SET sucursal_id = 1 WHERE sucursal_id IS NULL');
    $pdo->exec('ALTER TABLE puntos_recogida ALTER COLUMN sucursal_id SET DEFAULT 1');
    $pdo->exec('ALTER TABLE puntos_recogida ALTER COLUMN sucursal_id SET NOT NULL');
    $pdo->exec('ALTER TABLE mesas ADD COLUMN IF NOT EXISTS sucursal_id INT REFERENCES sucursales(id) ON DELETE CASCADE');
    $pdo->exec('UPDATE mesas SET sucursal_id = 1 WHERE sucursal_id IS NULL');
    $pdo->exec('ALTER TABLE mesas ALTER COLUMN sucursal_id SET DEFAULT 1');
    $pdo->exec('ALTER TABLE mesas ALTER COLUMN sucursal_id SET NOT NULL');
    $pdo->exec('ALTER TABLE mesas DROP CONSTRAINT IF EXISTS mesas_numero_key');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS mesas_sucursal_numero_unique ON mesas(sucursal_id, numero)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS notificaciones (
        id SERIAL PRIMARY KEY,
        usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
        pedido_id INT REFERENCES pedidos(id) ON DELETE CASCADE,
        titulo VARCHAR(150) NOT NULL,
        mensaje TEXT NOT NULL,
        leida SMALLINT NOT NULL DEFAULT 0,
        fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS notificaciones_usuario_idx ON notificaciones(usuario_id, leida, id DESC)');
} catch (PDOException $e) {
    error_log('No se pudo preparar la auditoría de sellos: ' . $e->getMessage());
}

// La persistencia de imágenes es independiente de las migraciones históricas.
// Así una instalación antigua puede seguir aceptando cargas aunque otra
// migración opcional falle.
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS imagenes_productos (
        id SERIAL PRIMARY KEY,
        archivo VARCHAR(120) NOT NULL UNIQUE,
        mime VARCHAR(80) NOT NULL,
        datos BYTEA NOT NULL,
        fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {
    error_log('No se pudo preparar la persistencia de imágenes: ' . $e->getMessage());
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['cart_session_id'])) {
    $_SESSION['cart_session_id'] = session_id();
}

function formato_cop($monto) {
    return '$' . number_format((float)$monto, 0, ',', '.') . ' COP';
}

function limpiar($data) {
    return trim((string)$data);
}

function verificar_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function esta_autenticado() {
    return isset($_SESSION['usuario_id']);
}

function rol_actual() {
    static $role = null;
    if ($role !== null) return $role;
    if (!isset($_SESSION['usuario_rol'])) return null;
    global $pdo;
    try {
        $stmt = $pdo->prepare('SELECT * FROM roles WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$_SESSION['usuario_rol']]);
        $role = $stmt->fetch() ?: null;
    } catch (Exception $e) { $role = null; }
    return $role;
}

function es_master() {
    $role = rol_actual();
    return $role && ($role['tipo'] === 'master' || (int)$role['id'] === 1);
}

function es_admin() {
    $role = rol_actual();
    return $role && in_array($role['tipo'], ['master', 'tienda'], true);
}

function es_empleado() {
    $role = rol_actual();
    if (!$role || ($role['tipo'] ?? '') !== 'tienda') {
        return false;
    }

    // Los roles de tienda que no administran roles son personal operativo.
    // También se reconoce explícitamente el rol llamado "Empleado".
    $nombre = strtolower(trim((string)($role['nombre'] ?? '')));
    return strpos($nombre, 'emplead') !== false
        || ((int)($role['puede_gestionar_roles'] ?? 0) !== 1 && (int)($role['id'] ?? 0) !== 3);
}

function puede_gestionar_roles() {
    $role = rol_actual();
    return $role && (int)$role['puede_gestionar_roles'] === 1;
}

function puede_ver_panel_master() {
    $role = rol_actual();
    return $role && ((int)$role['puede_ver_panel_master'] === 1 || $role['tipo'] === 'master');
}

function sucursal_actual_id() {
    $role = rol_actual();
    return $role && !empty($role['sucursal_id']) ? (int)$role['sucursal_id'] : null;
}

function tiene_permiso($clave) {
    // El administrador principal conserva acceso total al panel.
    if (es_master()) {
        return true;
    }
    // El Administrador de Tienda siempre puede consultar Ventas de su sucursal.
    // La pantalla mantiene el filtro de sucursal y la acción de reinicio sigue
    // protegida exclusivamente para Master.
    if ($clave === 'ventas.ver' && puede_gestionar_roles()) {
        return true;
    }
    if (!isset($_SESSION['usuario_rol'])) {
        return false;
    }
    global $pdo;
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM rol_permisos rp INNER JOIN permisos p ON p.id = rp.permiso_id WHERE rp.rol_id = ? AND p.clave = ? LIMIT 1');
        $stmt->execute([$_SESSION['usuario_rol'], $clave]);
        return (bool)$stmt->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}

function get_config($clave, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = ?");
        $stmt->execute([$clave]);
        $res = $stmt->fetch();
        return $res ? $res['valor'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function color_config($clave, $default) {
    $value = get_config($clave, $default);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : $default;
}

function get_google_client_id() {
    $env_val = getenv('GOOGLE_CLIENT_ID');
    if ($env_val !== false && trim($env_val) !== '') {
        return trim($env_val);
    }
    return get_config('google_client_id', '');
}

function asegurar_tarjeta_fidelidad($usuario_id) {
    global $pdo;
    $usuario_id = (int)$usuario_id;
    if ($usuario_id <= 0) return null;
    try {
        $existing = $pdo->prepare('SELECT codigo FROM tarjetas_fidelidad WHERE usuario_id = ? LIMIT 1');
        $existing->execute([$usuario_id]);
        $codigo_existente = $existing->fetchColumn();
        if ($codigo_existente) return $codigo_existente;
        $codigo = str_pad((string)$usuario_id, 4, '0', STR_PAD_LEFT);
        $insert = $pdo->prepare('INSERT INTO tarjetas_fidelidad (codigo, usuario_id) VALUES (?, ?) ON CONFLICT (usuario_id) DO NOTHING');
        try { $insert->execute([$codigo, $usuario_id]); }
        catch (PDOException $e) {
            $codigo = 'FL-' . strtoupper(bin2hex(random_bytes(4)));
            $insert->execute([$codigo, $usuario_id]);
        }
        $existing->execute([$usuario_id]);
        return $existing->fetchColumn() ?: null;
    } catch (Exception $e) {
        error_log('No se pudo asegurar tarjeta de fidelidad: ' . $e->getMessage());
        return null;
    }
}
