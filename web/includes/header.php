<?php
// includes/header.php - Global Header & Navigation
require_once __DIR__ . '/../config/db.php';

// Calculate current cart item count
$cart_count = 0;
$session_id = $_SESSION['cart_session_id'] ?? '';
$user_id = $_SESSION['usuario_id'] ?? null;

try {
    if ($user_id) {
        $stmt = $pdo->prepare("SELECT SUM(cd.cantidad) as total FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id WHERE c.usuario_id = ?");
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->prepare("SELECT SUM(cd.cantidad) as total FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id WHERE c.session_id = ?");
        $stmt->execute([$session_id]);
    }
    $res = $stmt->fetch();
    $cart_count = $res['total'] ? (int)$res['total'] : 0;
} catch (Exception $e) {
    $cart_count = 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#D90429">
    <title><?= htmlspecialchars(get_config('nombre_tienda', 'Post Stick')) ?> ❤️ - <?= htmlspecialchars(get_config('eslogan', 'Fresas hechas para enamorar')) ?></title>
    <meta name="description" content="Las mejores fresas con crema artesanales. Personaliza tu copa con tus toppings y salsas favoritas. ¡Haz tu pedido online!">
    
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="alternate icon" href="assets/img/favicon.svg">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <?php if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php'): ?>
        <link rel="preload" as="image" href="<?= htmlspecialchars(imagen_url_publica('assets/img/hero_fresas_crema.jpg')) ?>" fetchpriority="high">
    <?php endif; ?>
    <!-- Custom Post Stick Styles -->
    <link href="assets/css/style.css" rel="stylesheet">
    <style>:root{--primary-red:<?= color_config('color_primario','#D90429') ?>;--primary-red-hover:<?= color_config('color_hover','#EF233C') ?>;--primary-pink:<?= color_config('color_acento','#FF85A1') ?>;--light-pink:<?= color_config('color_acento','#FF85A1') ?>;--soft-pink-bg:<?= color_config('color_fondo','#FFF0F3') ?>;--cream-bg:<?= color_config('color_fondo','#FFF8E7') ?>;--dark-chocolate:<?= color_config('color_oscuro','#3D2314') ?>;--chocolate-light:<?= color_config('color_oscuro','#5A3825') ?>;}</style>
</head>
<body>

<!-- TOP DELIVERY BANNER BAR -->
<div class="bg-danger text-white py-1 fs-7 top-delivery-banner">
    <div class="container d-flex flex-wrap justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <span><i class="fas fa-motorcycle me-1"></i> <strong>Domicilio:</strong> <?= formato_cop(get_config('costo_envio', 5000)) ?> en Fusagasugá</span>
            <span class="d-none d-md-inline">|</span>
            <span class="d-none d-md-inline"><i class="fas fa-store me-1"></i> <strong>Recogida en tienda:</strong> ¡Sin costo adicional!</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="index.php#ubicacion" class="text-white text-decoration-underline small"><i class="fas fa-map-marker-alt me-1"></i> Ver Puntos Físicos</a>
        </div>
    </div>
</div>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-poststick sticky-top">
    <div class="container">
        <a class="navbar-brand navbar-brand-logo" href="index.php">
            <img src="assets/img/favicon.svg" width="26" height="26" alt="" aria-hidden="true"> <span><?= htmlspecialchars(get_config('nombre_tienda', 'Post Stick')) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#poststickNavbar" aria-controls="poststickNavbar" aria-expanded="false" aria-label="Abrir menú de navegación">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="poststickNavbar">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="index.php">Inicio</a></li>
                <li class="nav-item"><a class="nav-link" href="productos.php">Productos</a></li>
                <li class="nav-item"><a class="nav-link" href="personalizar.php?id=1">Personaliza</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#como-funciona">¿Cómo funciona?</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#ubicacion">Ubicación</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#contacto">Contacto</a></li>
            </ul>

            <div class="d-flex align-items-center gap-3">
                <!-- Search Button -->
                <button class="btn btn-sm btn-outline-secondary border-0 rounded-circle" data-bs-toggle="modal" data-bs-target="#searchModal" title="Buscar" aria-label="Buscar productos">
                    <i class="fas fa-search fs-5 text-secondary"></i>
                </button>

                <!-- User Account Menu -->
                <?php if (esta_autenticado()): ?>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light border dropdown-toggle rounded-pill px-3" type="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1 text-danger"></i> <?= htmlspecialchars($_SESSION['usuario_nombre']) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow">
                            <?php if (es_admin()): ?>
                                <li><a class="dropdown-menu-item text-danger fw-bold dropdown-item" href="admin/index.php"><i class="fas fa-chart-line me-2"></i> Panel Admin</a></li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            <?php if (!es_empleado()): ?><li><a class="dropdown-item" href="perfil.php"><i class="fas fa-user me-2"></i> Mi Perfil</a></li><?php endif; ?>
                            <li><a class="dropdown-item" href="tarjeta.php"><i class="fas fa-stamp me-2"></i> Mi tarjeta de sellos</a></li>
                            <li><a class="dropdown-item" href="mis-pedidos.php"><i class="fas fa-shopping-bag me-2"></i> Mis Pedidos</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="text-decoration-none text-dark font-weight-500" title="Mi Cuenta">
                        <i class="fas fa-user fs-5 me-1 text-danger"></i> <span class="d-none d-xl-inline">Mi cuenta</span>
                    </a>
                <?php endif; ?>

                <!-- Shopping Cart Badge -->
                <a href="carrito.php" class="position-relative btn btn-light rounded-circle p-2 border" title="Ver Carrito">
                    <i class="fas fa-shopping-cart fs-5 text-danger"></i>
                    <?php if ($cart_count > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                            <?= $cart_count ?>
                        </span>
                    <?php endif; ?>
                </a>

                <!-- CTA Button -->
                <a href="productos.php" class="btn btn-poststick d-none d-sm-inline-block">COMPRAR AHORA</a>
            </div>
        </div>
    </div>
</nav>

<!-- SEARCH MODAL -->
<div class="modal fade" id="searchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-body p-4">
                <form action="productos.php" method="GET" class="d-flex gap-2">
                    <input type="text" name="q" class="form-control form-control-lg rounded-pill" placeholder="Buscar producto, topping o salsa..." required>
                    <button type="submit" class="btn btn-poststick rounded-pill px-4">Buscar</button>
                </form>
            </div>
        </div>
    </div>
</div>
