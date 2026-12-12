<?php
// admin/ventas.php - Sales Analytics & Revenue Reports
require_once __DIR__ . '/includes/header.php';

$sales_message = '';
$sales_error = '';
$report_debug = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'limpiar_datos_operativos') {
    try {
        if (!es_master()) throw new RuntimeException('Solo el usuario Master puede limpiar las ventas.');
        if (!verificar_csrf($_POST['csrf_token'] ?? '')) throw new RuntimeException('La sesión expiró. Recarga la página.');
        if (trim($_POST['confirmacion'] ?? '') !== 'REINICIAR DATOS') throw new RuntimeException('Escribe REINICIAR DATOS para confirmar.');
        $pdo->beginTransaction();
        $deleted = (int)$pdo->query('SELECT COUNT(*) FROM pedidos')->fetchColumn();
        $pdo->exec('DELETE FROM pedidos');
        $pdo->exec('DELETE FROM carrito');
        $pdo->exec('DELETE FROM inventario_movimientos');
        $pdo->exec('DELETE FROM inventario_materia_movimientos');
        $pdo->exec('DELETE FROM inventario_alertas');
        $pdo->exec('DELETE FROM notificaciones');
        $pdo->exec("DELETE FROM usuarios WHERE rol_id=2");
        $pdo->exec("UPDATE mesas SET estado='libre'");
        $pdo->commit();
        $sales_message = "Se reiniciaron los datos operativos ({$deleted} pedidos). Se conservaron Master, empleados, productos, sucursales, roles y configuración.";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $sales_error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudieron limpiar las ventas.';
    }
}

try {
    $periodo = $_GET['periodo'] ?? '';
    if (in_array($periodo, ['hoy', 'semana', 'mes'], true)) {
        $date_to = date('Y-m-d');
        $date_from = $periodo === 'hoy' ? $date_to : ($periodo === 'semana' ? date('Y-m-d', strtotime('monday this week')) : date('Y-m-01'));
    } else {
        $date_from = preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : date('Y-m-01');
        $date_to = preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : date('Y-m-d');
    }
    $selected_branch = es_master() ? (int)($_GET['sucursal_id'] ?? 0) : (int)sucursal_actual_id();
    $branch_filter = $selected_branch > 0 ? ' AND sucursal_id = ' . $selected_branch : '';
    $product_branch_filter = $selected_branch > 0 ? ' AND pe.sucursal_id = ' . $selected_branch : '';
    // La venta pertenece al período si se creó o se pagó dentro del período.
    // Esto evita perderla por una diferencia de zona horaria entre Render y Colombia.
    $period_filter = " AND (fecha_creacion::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date OR pago_confirmado_en::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date)";
    $product_period_filter = " AND (pe.fecha_creacion::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date OR pe.pago_confirmado_en::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date)";
    $history_period_filter = " AND (p.fecha_creacion::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date OR p.pago_confirmado_en::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date)";
    // Total Revenue (excluding cancelled)
    // Algunas instalaciones antiguas guardaron este campo como booleano y
    // otras como SMALLINT. Convertirlo a texto evita que el reporte falle o
    // esconda ventas cuando se mezclan ambas versiones del esquema.
    $paid_filter = " AND COALESCE(pago_confirmado::text, '0') IN ('1', 't', 'true')";
    $stmt_tot = $pdo->query("SELECT SUM(total) as total_ventas, COUNT(*) as total_pedidos FROM pedidos WHERE estado != 'Cancelado'{$paid_filter}{$branch_filter}{$period_filter}");
    $res_tot = $stmt_tot->fetch();
    $total_ventas = (float)($res_tot['total_ventas'] ?? 0);
    $total_pedidos = (int)($res_tot['total_pedidos'] ?? 0);
    $promedio_pedido = $total_pedidos > 0 ? ($total_ventas / $total_pedidos) : 0;

    $profit_filter = es_master() ? '' : ' AND pe.sucursal_id = ' . (int)sucursal_actual_id();
    $stmt_profit = $pdo->query("SELECT SUM((pd.precio_unitario - COALESCE(pr.costo, 0)) * pd.cantidad) AS utilidad FROM pedido_detalle pd JOIN pedidos pe ON pe.id = pd.pedido_id JOIN productos pr ON pr.id = pd.producto_id WHERE pe.estado != 'Cancelado' AND COALESCE(pe.pago_confirmado::text, '0') IN ('1', 't', 'true'){$profit_filter}{$product_period_filter}");
    $utilidad_bruta = (float)($stmt_profit->fetchColumn() ?? 0);

    // Domicilio vs Recogida totals
    $stmt_dom = $pdo->query("SELECT SUM(total) as total, COUNT(*) as cantidad FROM pedidos WHERE tipo_entrega = 'domicilio' AND estado != 'Cancelado'{$paid_filter}{$branch_filter}{$period_filter}");
    $res_dom = $stmt_dom->fetch();

    $stmt_rec = $pdo->query("SELECT SUM(total) as total, COUNT(*) as cantidad FROM pedidos WHERE tipo_entrega = 'recogida' AND estado != 'Cancelado'{$paid_filter}{$branch_filter}{$period_filter}");
    $res_rec = $stmt_rec->fetch();

    // Sales history table
    $stmt_hist = $pdo->query("SELECT p.*, s.nombre AS sucursal_nombre FROM pedidos p LEFT JOIN sucursales s ON s.id=p.sucursal_id WHERE p.estado != 'Cancelado' AND COALESCE(p.pago_confirmado::text, '0') IN ('1', 't', 'true'){$branch_filter}{$history_period_filter} ORDER BY p.id DESC");
    $ventas_historial = $stmt_hist->fetchAll();

    $stmt_products = $pdo->query("SELECT pd.producto_id, pd.nombre_producto, SUM(pd.cantidad) AS cantidad_vendida, SUM(pd.subtotal) AS ingresos, SUM((pd.precio_unitario - COALESCE(pr.costo,0)) * pd.cantidad) AS utilidad FROM pedido_detalle pd JOIN pedidos pe ON pe.id=pd.pedido_id LEFT JOIN productos pr ON pr.id=pd.producto_id WHERE pe.estado != 'Cancelado' AND COALESCE(pe.pago_confirmado::text, '0') IN ('1', 't', 'true'){$product_branch_filter}{$product_period_filter} GROUP BY pd.producto_id, pd.nombre_producto ORDER BY cantidad_vendida DESC, pd.nombre_producto");
    $productos_vendidos = $stmt_products->fetchAll();
    $sucursales = $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll();
    if (es_master()) {
        // El diagnóstico es auxiliar: nunca debe ocultar el reporte si falla.
        try {
            // Las fechas ya fueron validadas como YYYY-MM-DD. Se interpolan aquí
            // para evitar que PDO/PostgreSQL interprete mal los placeholders junto
            // a ::date.
            $debug = $pdo->query("SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE COALESCE(pago_confirmado::text, '0') IN ('1','t','true')) AS pagados, COUNT(*) FILTER (WHERE (fecha_creacion::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date OR pago_confirmado_en::date BETWEEN '" . $date_from . "'::date AND '" . $date_to . "'::date) AND COALESCE(pago_confirmado::text, '0') IN ('1','t','true')) AS pagados_periodo FROM pedidos");
            $report_debug = $debug->fetch() ?: null;
        } catch (Throwable $debug_error) {
            error_log('Ventas debug error: ' . $debug_error->getMessage());
            $report_debug = null;
        }
    }

} catch (Exception $e) {
    error_log('Ventas report error: ' . $e->getMessage());
    $total_ventas = 0;
    $total_pedidos = 0;
    $promedio_pedido = 0;
    $utilidad_bruta = 0;
    $res_dom = ['total' => 0, 'cantidad' => 0];
    $res_rec = ['total' => 0, 'cantidad' => 0];
    $ventas_historial = [];
    $productos_vendidos = [];
    $sucursales = [];
    $date_from = date('Y-m-01');
    $date_to = date('Y-m-d');
    $selected_branch = 0;
    $report_debug = null;
    $sales_error = es_master() ? 'Error del reporte: ' . $e->getMessage() : 'No se pudo cargar el reporte de ventas.';
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Ventas</h1>
        <p class="text-muted">Consulta pedidos y productos vendidos por periodo</p>
    </div>
</div>

<?php if ($sales_message): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($sales_message) ?></div><?php endif; ?>
<?php if ($sales_error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($sales_error) ?></div><?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-outline-danger rounded-pill" href="ventas.php?periodo=hoy<?= $selected_branch ? '&sucursal_id=' . $selected_branch : '' ?>">Hoy</a><a class="btn btn-outline-danger rounded-pill" href="ventas.php?periodo=semana<?= $selected_branch ? '&sucursal_id=' . $selected_branch : '' ?>">Esta semana</a><a class="btn btn-outline-danger rounded-pill" href="ventas.php?periodo=mes<?= $selected_branch ? '&sucursal_id=' . $selected_branch : '' ?>">Este mes</a></div>
<form class="card border-0 shadow-sm rounded-4 p-3 mb-4" method="GET"><div class="row g-3 align-items-end"><div class="col-md-3"><label class="form-label">Desde</label><input type="date" name="desde" class="form-control" value="<?= htmlspecialchars($date_from) ?>"></div><div class="col-md-3"><label class="form-label">Hasta</label><input type="date" name="hasta" class="form-control" value="<?= htmlspecialchars($date_to) ?>"></div><?php if (es_master()): ?><div class="col-md-4"><label class="form-label">Sucursal</label><select name="sucursal_id" class="form-select"><option value="0">Todas las sucursales</option><?php foreach ($sucursales as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $selected_branch === (int)$s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nombre']) ?></option><?php endforeach; ?></select></div><?php endif; ?><div class="col-md-2"><button class="btn btn-danger w-100"><i class="fas fa-filter me-2"></i>Filtrar</button></div></div></form>

<?php if (es_master() && $report_debug): ?><div class="alert alert-secondary rounded-3 py-2"><strong>Estado del reporte:</strong> <?= (int)$report_debug['total'] ?> pedidos registrados · <?= (int)$report_debug['pagados'] ?> pagados · <?= (int)$report_debug['pagados_periodo'] ?> pagados en el período seleccionado.</div><?php endif; ?>

<?php if (es_master()): ?><form class="card border-danger border-2 rounded-4 p-3 mb-4" method="POST" onsubmit="return confirm('Se borrarán los datos operativos, clientes, movimientos y alertas. Se conservarán usuarios internos, catálogo y configuración. ¿Deseas continuar?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="limpiar_datos_operativos"><div class="d-flex flex-wrap gap-3 align-items-end"><div class="flex-grow-1"><label class="form-label text-danger fw-bold">Zona Master: reiniciar datos operativos</label><input name="confirmacion" class="form-control" placeholder="Escribe REINICIAR DATOS para confirmar" autocomplete="off"></div><button class="btn btn-outline-danger" type="submit"><i class="fas fa-trash me-2"></i>Reiniciar datos</button></div><small class="text-danger d-block mt-2">Borra ventas, pedidos, clientes, carritos, movimientos, alertas y notificaciones. Conserva Master, empleados, productos, sucursales, roles, configuración e inventario actual.</small></form><?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Ingresos Totales acumulados</div>
            <div class="stat-value text-danger"><?= formato_cop($total_ventas) ?></div>
            <small class="text-muted">Pedidos completados</small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card" style="border-left-color: #2a9d8f;">
            <div class="stat-label">Utilidad Bruta</div>
            <div class="stat-value text-success"><?= formato_cop($utilidad_bruta) ?></div>
            <small class="text-muted">Ventas menos costo de productos</small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card" style="border-left-color: #2a9d8f;">
            <div class="stat-label">Pedidos Exitosos</div>
            <div class="stat-value"><?= $total_pedidos ?></div>
            <small class="text-success fw-bold">Ticket promedio: <?= formato_cop($promedio_pedido) ?></small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card" style="border-left-color: #7209b7;">
            <div class="stat-label">Desglose por Modalidad</div>
            <div class="d-flex justify-content-between mt-2">
                <small>🏠 Domicilios: <strong><?= formato_cop($res_dom['total'] ?? 0) ?></strong> (<?= $res_dom['cantidad'] ?? 0 ?>)</small>
            </div>
            <div class="d-flex justify-content-between">
                <small>📍 Recogidas: <strong><?= formato_cop($res_rec['total'] ?? 0) ?></strong> (<?= $res_rec['cantidad'] ?? 0 ?>)</small>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-header bg-white p-4 border-0">
        <h4 class="font-heading mb-0 text-danger"><i class="fas fa-list me-2"></i> Historial de Ventas</h4>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4"># Pedido</th>
                        <th>Sucursal</th>
                        <th>Cliente</th>
                        <th>Modalidad</th>
                        <th>Método Pago</th>
                        <th>Total</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ventas_historial as $v): ?>
                        <tr>
                            <td class="ps-4 font-heading fw-bold text-danger"><?= htmlspecialchars($v['numero_pedido']) ?></td>
                            <td><?= htmlspecialchars($v['sucursal_nombre'] ?? 'Principal') ?></td>
                            <td><?= htmlspecialchars($v['nombre_cliente']) ?></td>
                            <td>
                                <?php if ($v['tipo_entrega'] === 'domicilio'): ?>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill">🏠 Domicilio</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">📍 Recogida</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="text-uppercase small fw-bold"><?= htmlspecialchars($v['metodo_pago']) ?></span></td>
                            <td class="font-heading fw-bold text-danger"><?= formato_cop($v['total']) ?></td>
                            <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($v['fecha_creacion'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="card-header bg-white p-4 border-0"><h4 class="font-heading mb-1 text-danger"><i class="fas fa-boxes-stacked me-2"></i>Productos vendidos</h4><p class="text-muted mb-0">Cantidad e ingresos del periodo seleccionado</p></div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Producto</th><th>Cantidad</th><th>Ingresos</th><th>Utilidad estimada</th></tr></thead><tbody><?php if (!$productos_vendidos): ?><tr><td colspan="4" class="text-center text-muted p-4">No hay productos vendidos en este periodo.</td></tr><?php else: foreach ($productos_vendidos as $producto): ?><tr><td class="ps-4 fw-semibold"><?= htmlspecialchars($producto['nombre_producto']) ?></td><td><?= (int)$producto['cantidad_vendida'] ?></td><td class="fw-semibold text-danger"><?= formato_cop($producto['ingresos']) ?></td><td><?= formato_cop($producto['utilidad']) ?></td></tr><?php endforeach; endif; ?></tbody></table></div></div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
