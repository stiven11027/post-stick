<?php
// admin/index.php - Administrator Dashboard
require_once __DIR__ . '/includes/header.php';

// Fetch Dashboard Metrics
try {
    $branch_filter = es_master() ? '' : ' AND sucursal_id = ' . (int)sucursal_actual_id();
    // 1. Today's Sales Total
    $stmt_v = $pdo->prepare("SELECT SUM(total) as total_hoy FROM pedidos WHERE DATE(fecha_creacion) = CURRENT_DATE AND estado != 'Cancelado'{$branch_filter}");
    $stmt_v->execute();
    $ventas_hoy = (float)($stmt_v->fetch()['total_hoy'] ?? 0);

    // 2. Pending Orders Count
    $stmt_p = $pdo->query("SELECT COUNT(*) as total FROM pedidos WHERE estado = 'Pendiente'{$branch_filter}");
    $pedidos_pendientes = (int)$stmt_p->fetch()['total'];

    // 3. Pickup Orders Count
    $stmt_r = $pdo->query("SELECT COUNT(*) as total FROM pedidos WHERE tipo_entrega = 'recogida' AND estado NOT IN ('Entregado', 'Cancelado'){$branch_filter}");
    $pedidos_recoger = (int)$stmt_r->fetch()['total'];

    // 4. Customer Count
    $stmt_c = $pdo->query("SELECT COUNT(DISTINCT p.usuario_id) as total FROM pedidos p WHERE p.usuario_id IS NOT NULL{$branch_filter}");
    $total_clientes = (int)$stmt_c->fetch()['total'];

    // 5. Products Count
    $stmt_pr = $pdo->query("SELECT COUNT(*) as total FROM productos WHERE activo = 1");
    $total_productos = (int)$stmt_pr->fetch()['total'];

    // Fetch Recent 10 Orders
    $stmt_rec = $pdo->query("SELECT * FROM pedidos WHERE 1=1{$branch_filter} ORDER BY id DESC LIMIT 10");
    $pedidos_recientes = $stmt_rec->fetchAll();

} catch (Exception $e) {
    $ventas_hoy = 0;
    $pedidos_pendientes = 0;
    $pedidos_recoger = 0;
    $total_clientes = 0;
    $total_productos = 0;
    $pedidos_recientes = [];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Dashboard de Control 🍓</h1>
        <p class="text-muted">Resumen en tiempo real de <?= es_master() ? 'todas las tiendas' : 'tu sucursal' ?></p>
    </div>
    <a href="../index.php" class="btn btn-outline-danger rounded-pill">
        <i class="fas fa-external-link-alt me-1"></i> Ir a la Tienda
    </a>
</div>

<!-- STATS CARDS GRID -->
<div class="row g-3 mb-5">
    <div class="col-md-6 col-xl-4">
        <div class="stat-card">
            <div class="stat-label">Ventas del Día</div>
            <div class="stat-value text-danger"><?= formato_cop($ventas_hoy) ?></div>
            <small class="text-muted"><i class="fas fa-calendar-day me-1"></i> <?= date('d/m/Y') ?></small>
        </div>
    </div>
    <div class="col-md-6 col-xl-2">
        <div class="stat-card" style="border-left-color: #ffb703;">
            <div class="stat-label">Pedidos Pendientes</div>
            <div class="stat-value"><?= $pedidos_pendientes ?></div>
            <small class="text-warning fw-bold">Por procesar</small>
        </div>
    </div>
    <div class="col-md-6 col-xl-2">
        <div class="stat-card" style="border-left-color: #7209b7;">
            <div class="stat-label">Para Recoger</div>
            <div class="stat-value"><?= $pedidos_recoger ?></div>
            <small class="text-purple fw-bold">En punto físico</small>
        </div>
    </div>
    <div class="col-md-6 col-xl-2">
        <div class="stat-card" style="border-left-color: #4cc9f0;">
            <div class="stat-label">Clientes</div>
            <div class="stat-value"><?= $total_clientes ?></div>
            <small class="text-muted">Registrados</small>
        </div>
    </div>
    <div class="col-md-6 col-xl-2">
        <div class="stat-card" style="border-left-color: #2a9d8f;">
            <div class="stat-label">Productos</div>
            <div class="stat-value"><?= $total_productos ?></div>
            <small class="text-success fw-bold">En catálogo</small>
        </div>
    </div>
</div>

<!-- RECENT ORDERS TABLE -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white p-4 border-0 d-flex justify-content-between align-items-center">
        <h4 class="font-heading mb-0 text-danger"><i class="fas fa-shopping-cart me-2"></i> Pedidos Recientes</h4>
        <a href="pedidos.php" class="btn btn-sm btn-danger rounded-pill">Ver Todos</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4"># Pedido</th>
                        <th>Cliente</th>
                        <th>Tipo Entrega</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                        <th class="text-end pe-4">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pedidos_recientes)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No hay pedidos registrados</td></tr>
                    <?php else: ?>
                        <?php foreach ($pedidos_recientes as $p): ?>
                            <tr>
                                <td class="ps-4 font-heading fw-bold text-danger"><?= htmlspecialchars($p['numero_pedido']) ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($p['nombre_cliente']) ?></strong>
                                    <div class="small text-muted"><?= htmlspecialchars($p['telefono_cliente']) ?></div>
                                </td>
                                <td>
                                    <?php if ($p['tipo_entrega'] === 'domicilio'): ?>
                                        <span class="badge bg-primary-subtle text-primary rounded-pill">🏠 Domicilio</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">📍 Recogida</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-heading fw-bold text-danger"><?= formato_cop($p['total']) ?></td>
                                <td>
                                    <span class="badge bg-secondary rounded-pill px-3 py-2">
                                        <?= htmlspecialchars($p['estado']) ?>
                                    </span>
                                </td>
                                <td class="small"><?= date('d/m H:i', strtotime($p['fecha_creacion'])) ?></td>
                                <td class="text-end pe-4">
                                    <a href="pedidos.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger rounded-circle" title="Gestionar Pedido">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
