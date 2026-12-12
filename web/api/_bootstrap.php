<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Token');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

// Evita que un error fatal de PHP devuelva una página HTML (la app solo
// puede interpretar JSON). El detalle queda en los logs de Render.
register_shutdown_function(static function (): void {
    $error = error_get_last();
    if (!$error || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    while (ob_get_level() > 0) ob_end_clean();
    error_log('API fatal error: ' . ($error['message'] ?? 'Error desconocido') . ' en ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? ''));
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Error interno de la API. Revisa los logs de Render.'], JSON_UNESCAPED_UNICODE);
});

set_exception_handler(static function (Throwable $error): never {
    while (ob_get_level() > 0) ob_end_clean();
    error_log('API uncaught exception: ' . $error->getMessage() . ' en ' . $error->getFile() . ':' . $error->getLine());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Error interno de la API. Revisa los logs de Render.'], JSON_UNESCAPED_UNICODE);
    exit;
});

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
require_once __DIR__ . '/../config/db.php';

function api_json($data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function api_body(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}
function api_bearer(): string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $header, $m)) return trim($m[1]);
    return trim((string)($_SERVER['HTTP_X_API_TOKEN'] ?? ''));
}
function api_user(bool $required = true): ?array {
    global $pdo;
    $token = api_bearer();
    if ($token === '') { if ($required) api_json(['error' => 'Falta el token de acceso.'], 401); return null; }
    $stmt = $pdo->prepare('SELECT u.id, u.nombre, u.email, u.rol_id FROM api_tokens a JOIN usuarios u ON u.id = a.usuario_id WHERE a.token_hash = ? AND a.expira_en > CURRENT_TIMESTAMP');
    $stmt->execute([hash('sha256', $token)]);
    $user = $stmt->fetch();
    if (!$user && $required) api_json(['error' => 'Token inválido o vencido.'], 401);
    return $user ?: null;
}

function api_has_permission(array $user, string $permission): bool {
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM roles r WHERE r.id = ? AND (r.tipo = 'master' OR r.id = 1 OR EXISTS (SELECT 1 FROM rol_permisos rp JOIN permisos p ON p.id = rp.permiso_id WHERE rp.rol_id = r.id AND p.clave = ?))");
    $stmt->execute([$user['rol_id'], $permission]);
    return (bool)$stmt->fetchColumn();
}

function api_require_permission(array $user, string $permission): void {
    if (!api_has_permission($user, $permission)) api_json(['error' => 'No tienes permiso para consultar este módulo.'], 403);
}

function api_user_permissions(array $user): array {
    global $pdo;
    $stmt = $pdo->prepare("SELECT DISTINCT p.clave FROM permisos p LEFT JOIN rol_permisos rp ON rp.permiso_id=p.id AND rp.rol_id=? JOIN roles r ON r.id=? WHERE r.tipo='master' OR r.id=1 OR rp.rol_id IS NOT NULL ORDER BY p.clave");
    $stmt->execute([(int)$user['rol_id'], (int)$user['rol_id']]);
    return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}
