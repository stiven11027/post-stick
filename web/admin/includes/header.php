<?php
// admin/includes/header.php - Admin Header & Navigation
require_once __DIR__ . '/../../config/db.php';

if (!esta_autenticado()) {
    header("Location: ../login.php");
    exit;
}

$current_page = basename($_SERVER['PHP_SELF']);
$permission_map = [
    'index.php' => 'dashboard.ver',
    'pedidos.php' => 'pedidos.gestionar',
    'pos.php' => 'pedidos.gestionar',
    'mesas.php' => 'pedidos.gestionar',
    'productos.php' => 'productos.gestionar',
    'variantes.php' => 'productos.gestionar',
    'inventario.php' => 'productos.gestionar',
    'materias_primas.php' => 'inventario.materias.gestionar',
    'recetas.php' => 'recetas.gestionar',
    'salsas.php' => 'catalogo.gestionar',
    'toppings.php' => 'catalogo.gestionar',
    'adiciones.php' => 'catalogo.gestionar',
    'proveedores.php' => 'catalogo.gestionar',
    'puntos_recogida.php' => 'catalogo.gestionar',
    'sucursales.php' => 'configuracion.gestionar',
    'clientes.php' => 'clientes.ver',
    'tarjetas.php' => 'clientes.ver',
    'ventas.php' => 'ventas.ver',
    'configuracion.php' => 'configuracion.gestionar',
    'backup.php' => 'configuracion.gestionar',
    'roles.php' => 'roles.gestionar',
    'usuarios.php' => 'usuarios.gestionar'
];
if ($current_page === 'permisos.php' && !puede_ver_panel_master()) {
    http_response_code(403); exit('No tienes permisos para administrar roles.');
}
if ($current_page === 'roles.php' && !puede_gestionar_roles()) {
    http_response_code(403); exit('No tienes permiso para crear roles.');
}
if (isset($permission_map[$current_page]) && !tiene_permiso($permission_map[$current_page])) {
    http_response_code(403); exit('No tienes permiso para acceder a este módulo.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - POST STICK</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom Post Stick Styles -->
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        :root {
            --primary-red: <?= color_config('color_primario','#D90429') ?>;
            --primary-red-hover: <?= color_config('color_hover','#EF233C') ?>;
            --primary-pink: <?= color_config('color_acento','#FF85A1') ?>;
            --light-pink: <?= color_config('color_acento','#FF85A1') ?>;
            --soft-pink-bg: <?= color_config('color_fondo','#FFF0F3') ?>;
            --cream-bg: <?= color_config('color_fondo','#FFF8E7') ?>;
            --dark-chocolate: <?= color_config('color_oscuro','#3D2314') ?>;
            --chocolate-light: <?= color_config('color_oscuro','#5A3825') ?>;
        }

        .admin-sidebar {
            transition: all 0.3s ease-in-out;
            z-index: 1040;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1030;
        }

        .sidebar-overlay.active {
            display: block;
        }

        @media (max-width: 991.98px) {
            .admin-sidebar {
                position: fixed;
                top: 0;
                bottom: 0;
                left: -280px;
                width: 260px !important;
                height: 100vh;
                overflow-y: auto;
                box-shadow: 4px 0 20px rgba(0,0,0,0.3);
            }

            .admin-sidebar.show-sidebar {
                left: 0;
            }
        }

        @media (min-width: 992px) {
            .admin-sidebar.collapsed-desktop {
                margin-left: -260px;
            }
        }
    </style>
</head>
<body style="background-color: #f4f6f9;">

<!-- BACKDROP OVERLAY FOR MOBILE SIDEBAR -->
<div class="sidebar-overlay" id="sidebarBackdrop" onclick="toggleAdminSidebar(false)"></div>

<div class="d-flex position-relative">
    <!-- SIDEBAR -->
    <div class="admin-sidebar d-flex flex-column flex-shrink-0 p-3" id="adminSidebar" style="width: 260px;">
        <div class="d-flex align-items-center justify-content-between mb-3 px-2">
            <a href="index.php" class="d-flex align-items-center text-white text-decoration-none font-heading fs-4">
                🍓 <span>POST STICK <?= es_master() ? 'Master' : 'Tienda' ?></span>
            </a>
            <button type="button" class="btn btn-sm btn-outline-light d-lg-none" onclick="toggleAdminSidebar(false)" title="Cerrar Menú">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr class="border-secondary mt-0">

        <?php
        $nav_items = [
            ['index.php', 'dashboard.ver', 'fa-chart-pie', 'Dashboard'],
            ['pedidos.php', 'pedidos.gestionar', 'fa-shopping-bag', 'Pedidos'],
            ['pos.php', 'pedidos.gestionar', 'fa-cash-register', 'Punto de venta'],
            ['mesas.php', 'pedidos.gestionar', 'fa-chair', 'Mesas'],
            ['productos.php', 'productos.gestionar', 'fa-box-open', 'Productos'],
            ['variantes.php', 'productos.gestionar', 'fa-puzzle-piece', 'Variantes'],
            ['inventario.php', 'productos.gestionar', 'fa-warehouse', 'Inventario'],
            ['materias_primas.php', 'inventario.materias.gestionar', 'fa-scale-balanced', 'Materias primas'],
            ['recetas.php', 'recetas.gestionar', 'fa-flask', 'Recetas de inventario'],
            ['salsas.php', 'catalogo.gestionar', 'fa-wine-bottle', 'Salsas'],
            ['toppings.php', 'catalogo.gestionar', 'fa-cookie', 'Toppings'],
            ['adiciones.php', 'catalogo.gestionar', 'fa-plus-circle', 'Adiciones'],
            ['proveedores.php', 'catalogo.gestionar', 'fa-truck', 'Proveedores'],
            ['puntos_recogida.php', 'catalogo.gestionar', 'fa-store', 'Puntos de Recogida'],
            ['sucursales.php', 'configuracion.gestionar', 'fa-store-alt', 'Sucursales'],
            ['backup.php', 'configuracion.gestionar', 'fa-database', 'Copias de seguridad'],
            ['clientes.php', 'clientes.ver', 'fa-users', 'Clientes'],
            ['tarjetas.php', 'clientes.ver', 'fa-stamp', 'Tarjetas de sellos'],
            ['ventas.php', 'ventas.ver', 'fa-file-invoice-dollar', 'Ventas'],
            ['configuracion.php', 'configuracion.gestionar', 'fa-cog', 'Configuración'],
            ['roles.php', 'roles.gestionar', 'fa-user-tag', 'Roles de tienda'],
            ['usuarios.php', 'usuarios.gestionar', 'fa-users-cog', 'Usuarios']
        ];
        ?>
        <ul class="nav nav-pills flex-column mb-auto">
            <?php foreach ($nav_items as [$path, $permission, $icon, $label]): ?>
                <?php if (tiene_permiso($permission)): ?>
                    <li><a href="<?= $path ?>" class="admin-nav-item <?= $current_page === $path ? 'active' : '' ?>"><i class="fas <?= $icon ?> me-2"></i> <?= $label ?></a></li>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (puede_ver_panel_master()): ?><li><a href="permisos.php" class="admin-nav-item <?= $current_page === 'permisos.php' ? 'active' : '' ?>"><i class="fas fa-shield-alt me-2"></i> Panel Master</a></li><?php endif; ?>
        </ul>

        <hr class="border-secondary">

        <div class="dropdown">
            <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle px-2" data-bs-toggle="dropdown">
                <i class="fas fa-user-circle me-2 fs-5"></i>
                <strong><?= htmlspecialchars($_SESSION['usuario_nombre']) ?></strong>
            </a>
            <ul class="dropdown-menu dropdown-menu-dark shadow">
                <li><a class="dropdown-item" href="../index.php"><i class="fas fa-store me-2"></i> Ver Tienda</a></li>
                <?php if (!es_empleado()): ?><li><a class="dropdown-item" href="../perfil.php"><i class="fas fa-user me-2"></i> Mi perfil</a></li><?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión</a></li>
            </ul>
        </div>
    </div>

    <!-- MAIN CONTENT AREA WRAPPER -->
    <div class="flex-grow-1 d-flex flex-column" style="min-width: 0; min-height: 100vh;">
        <!-- TOP NAVIGATION BAR WITH SIDEBAR TOGGLE -->
        <nav class="navbar navbar-expand navbar-light bg-white border-bottom shadow-sm px-3 py-2 sticky-top">
            <div class="container-fluid p-0 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <button class="btn btn-outline-danger me-3" id="sidebarToggleBtn" onclick="toggleAdminSidebar()" title="Ocultar / Mostrar menú">
                        <i class="fas fa-bars"></i>
                    </button>
                    <span class="font-heading fs-5 text-danger d-none d-sm-inline">🍓 Post Stick POS</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-danger-subtle text-danger px-3 py-2 rounded-pill font-heading">
                        <i class="fas fa-user-shield me-1"></i> <?= htmlspecialchars($_SESSION['usuario_nombre']) ?>
                    </span>
                    <a href="../index.php" class="btn btn-sm btn-outline-secondary rounded-pill d-none d-md-inline-block">
                        <i class="fas fa-store me-1"></i> Tienda
                    </a>
                </div>
            </div>
        </nav>

        <!-- MAIN PAGE INNER CONTENT -->
        <div class="flex-grow-1 p-3 p-md-4 overflow-auto">
