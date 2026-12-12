<?php
declare(strict_types=1);
ini_set('display_errors', '0');

require_once __DIR__ . '/../config/db.php';

$archivo = trim((string)($_GET['archivo'] ?? ''));
if (!preg_match('/^producto_[a-f0-9]{24}\.(jpg|png|webp|gif)$/i', $archivo)) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare('SELECT mime, datos FROM imagenes_productos WHERE archivo = ? LIMIT 1');
$stmt->execute([$archivo]);
$imagen = $stmt->fetch();
if (!$imagen) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $imagen['mime']);
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
$datos = $imagen['datos'];
// PDO PostgreSQL puede devolver BYTEA como un recurso de flujo cuando se
// insertó con PARAM_LOB. Hay que leerlo antes de enviarlo al navegador.
if (is_resource($datos)) {
    $datos = stream_get_contents($datos);
}
if (!is_string($datos) || $datos === '') {
    http_response_code(404);
    exit;
}
echo $datos;
