<?php
require_once __DIR__ . '/_bootstrap.php';
$stmt = $pdo->query("SELECT id, nombre, descripcion, tamano, precio_base AS precio, imagen, stock_actual AS stock_disponible, (stock_actual > 0) AS disponible, max_salsas, max_toppings_clasicos, max_toppings_especiales FROM productos WHERE activo = 1 AND (es_edicion_limitada = 0 OR (disponible_desde IS NULL OR disponible_desde <= CURRENT_DATE) AND (disponible_hasta IS NULL OR disponible_hasta >= CURRENT_DATE)) ORDER BY nombre");
$productos = $stmt->fetchAll();
foreach ($productos as &$producto) $producto['imagen'] = imagen_url_publica($producto['imagen']);
unset($producto);
api_json(['productos' => $productos]);
