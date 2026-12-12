<?php
require_once __DIR__ . '/_bootstrap.php';

$user = api_user();
api_require_permission($user, 'productos.gestionar');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa POST.'], 405);
if (!isset($_FILES['imagen_archivo']) || $_FILES['imagen_archivo']['error'] === UPLOAD_ERR_NO_FILE) {
    api_json(['error' => 'Selecciona una imagen.'], 422);
}

$upload = $_FILES['imagen_archivo'];
if ($upload['error'] !== UPLOAD_ERR_OK) api_json(['error' => 'No se pudo cargar la imagen.'], 422);
if (!is_uploaded_file($upload['tmp_name'])) api_json(['error' => 'La imagen no es una carga válida.'], 422);
if ($upload['size'] > 5 * 1024 * 1024) api_json(['error' => 'La imagen no puede superar los 5 MB.'], 422);

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? finfo_file($finfo, $upload['tmp_name']) : mime_content_type($upload['tmp_name']);
if ($finfo) finfo_close($finfo);
$dimensions = @getimagesize($upload['tmp_name']);
if (!isset($allowed[$mime]) || $dimensions === false || (int)$dimensions[0] < 1 || (int)$dimensions[1] < 1 || (int)$dimensions[0] > 4096 || (int)$dimensions[1] > 4096) {
    api_json(['error' => 'Formato no permitido. Usa JPG, PNG, WEBP o GIF.'], 422);
}

$filename = 'producto_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
$datos = file_get_contents($upload['tmp_name']);
if ($datos === false) api_json(['error' => 'No se pudo leer la imagen.'], 422);

$stmt = $pdo->prepare('INSERT INTO imagenes_productos (archivo, mime, datos) VALUES (?, ?, ?)');
$stmt->bindValue(1, $filename, PDO::PARAM_STR);
$stmt->bindValue(2, $mime, PDO::PARAM_STR);
$stmt->bindValue(3, $datos, PDO::PARAM_LOB);
$stmt->execute();

$relative = 'api/imagen_producto.php?archivo=' . rawurlencode($filename);
$url = sitio_url_publico() . '/' . $relative;
api_json(['ok' => true, 'imagen' => $url]);
