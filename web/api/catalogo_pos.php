<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/horarios_recogida.php';
$user = api_user();
// El catálogo y sus límites sirven para personalizar desde la tienda móvil.
$catalog = [
    'salsas' => $pdo->query('SELECT id, nombre, imagen FROM salsas WHERE activo = 1 ORDER BY nombre')->fetchAll(),
    'toppings' => $pdo->query('SELECT id, nombre, tipo, imagen FROM toppings WHERE activo = 1 ORDER BY tipo, nombre')->fetchAll(),
    'adiciones' => $pdo->query('SELECT id, nombre, precio, imagen FROM adiciones WHERE activo = 1 ORDER BY nombre')->fetchAll(),
    'sucursales' => $pdo->query('SELECT id, nombre FROM sucursales WHERE activo = 1 ORDER BY nombre')->fetchAll(),
    'puntos_recogida' => $pdo->query('SELECT p.id, p.nombre, p.sucursal_id, s.nombre AS sucursal_nombre FROM puntos_recogida p JOIN sucursales s ON s.id=p.sucursal_id WHERE p.activo = 1 AND s.activo = 1 ORDER BY p.nombre')->fetchAll(),
    'horarios_recogida' => horarios_activos_por_punto($pdo),
    'variantes' => $pdo->query('SELECT id, producto_id, nombre, precio_adicional FROM producto_variantes WHERE activo = 1 ORDER BY producto_id, nombre')->fetchAll(),
];
api_json($catalog);
