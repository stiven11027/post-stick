<?php
// admin/pedidos.php - Order Management & Status Transitions
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/../includes/pedido_inventario.php';
require_once __DIR__ . '/../includes/pedido_flujo.php';
require_once __DIR__ . '/../includes/resend_mailer.php';

$msg = '';
$error = '';
$branch_filter = es_master() ? '' : ' AND p.sucursal_id = ' . (int)sucursal_actual_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'solicitar_reemplazo') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        try {
            $pdo->beginTransaction();
            $replacement = solicitar_reemplazo($pdo, (int)($_POST['pedido_id'] ?? 0), (int)($_POST['detalle_id'] ?? 0), (int)($_POST['producto_nuevo_id'] ?? 0), limpiar($_POST['motivo'] ?? ''), (int)($_SESSION['usuario_id'] ?? 0), es_master(), sucursal_actual_id());
            $pdo->commit();
            $order = $replacement['pedido'];
            if (!empty($order['usuario_id'])) $pdo->prepare('INSERT INTO notificaciones (usuario_id,pedido_id,titulo,mensaje) VALUES (?,?,?,?)')->execute([$order['usuario_id'], $order['id'], 'Reemplazo pendiente', 'Revisa y aprueba el reemplazo propuesto para tu pedido.']);
            notificar_pedido_por_email($order, 'Reemplazo pendiente');
            $msg = 'Reemplazo solicitado; el cliente debe aprobarlo antes de preparar.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo solicitar el reemplazo.';
        }
    }
}

// Handle Status Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $pedido_id = (int)$_POST['pedido_id'];
        $nuevo_estado = $_POST['nuevo_estado'] ?? '';

        $estados_permitidos = ['Pendiente', 'Confirmado', 'Preparando', 'Listo para recoger', 'Entregado', 'Cancelado'];
        if (in_array($nuevo_estado, $estados_permitidos)) {
            $update_scope = es_master() ? '' : ' AND sucursal_id = ' . (int)sucursal_actual_id();
            try {
                $pdo->beginTransaction();
                cambiar_estado_pedido($pdo, $pedido_id, $nuevo_estado, limpiar($_POST['motivo_cancelacion'] ?? ''), (int)($_SESSION['usuario_id'] ?? 0), es_master(), sucursal_actual_id());
                if ($nuevo_estado === 'Entregado') aplicar_inventario_entrega($pdo, $pedido_id, (int)($_SESSION['usuario_id'] ?? 0));
                $emailOrder = $pdo->prepare('SELECT nombre_cliente,email_cliente,numero_pedido FROM pedidos WHERE id=?');
                $emailOrder->execute([$pedido_id]);
                $emailData = $emailOrder->fetch() ?: [];
                $pdo->commit();
                notificar_pedido_por_email($emailData, $nuevo_estado);
                $msg = 'Estado del pedido #' . $pedido_id . ' actualizado a ' . $nuevo_estado . '.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo actualizar el pedido.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_payment' && verificar_csrf($_POST['csrf_token'] ?? '')) {
    try {
        $paymentId = (int)($_POST['pedido_id'] ?? 0);
        $scope = es_master() ? '' : ' AND sucursal_id=' . (int)sucursal_actual_id();
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE pedidos SET pago_confirmado=1,pago_confirmado_por=?,pago_confirmado_en=CURRENT_TIMESTAMP WHERE id=?{$scope}");
        $stmt->execute([(int)($_SESSION['usuario_id'] ?? 0), $paymentId]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('No se encontró el pedido.');
        $orderQ = $pdo->prepare('SELECT mesa_id,modo_local,estado,inventario_descontado FROM pedidos WHERE id=?');
        $orderQ->execute([$paymentId]);
        $order = $orderQ->fetch();
        if ($order && (int)($order['mesa_id'] ?? 0) > 0 && ($order['modo_local'] ?? '') === 'venta_rapida') {
            if ($order['estado'] !== 'Entregado') {
                cambiar_estado_pedido($pdo, $paymentId, 'Entregado', '', (int)($_SESSION['usuario_id'] ?? 0), es_master(), sucursal_actual_id());
            }
            if ((int)($order['inventario_descontado'] ?? 0) !== 1) {
                aplicar_inventario_entrega($pdo, $paymentId, (int)($_SESSION['usuario_id'] ?? 0));
            }
        }
        $pdo->commit();
        $emailOrder = $pdo->prepare('SELECT nombre_cliente,email_cliente,numero_pedido,estado FROM pedidos WHERE id=?');
        $emailOrder->execute([$paymentId]);
        $emailData = $emailOrder->fetch() ?: [];
        notificar_pedido_por_email($emailData, (string)($emailData['estado'] ?? 'Confirmado'));
        $msg = 'Pago confirmado para el pedido #' . $paymentId . '.';
    } catch (Throwable $e) { $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo confirmar el pago.'; }
}

$estado_filter = $_GET['estado'] ?? 'todos';

try {
    if ($estado_filter !== 'todos') {
        $stmt = $pdo->prepare("SELECT p.*, m.numero AS mesa_numero, pr.nombre as punto_nombre, s.nombre as sucursal_nombre FROM pedidos p LEFT JOIN mesas m ON m.id=p.mesa_id LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id LEFT JOIN sucursales s ON s.id=p.sucursal_id WHERE p.estado = ?{$branch_filter} ORDER BY p.id DESC");
        $stmt->execute([$estado_filter]);
    } else {
        $stmt = $pdo->query("SELECT p.*, m.numero AS mesa_numero, pr.nombre as punto_nombre, s.nombre as sucursal_nombre FROM pedidos p LEFT JOIN mesas m ON m.id=p.mesa_id LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id LEFT JOIN sucursales s ON s.id=p.sucursal_id WHERE 1=1{$branch_filter} ORDER BY p.id DESC");
    }
    $pedidos = $stmt->fetchAll();
} catch (Exception $e) {
    $pedidos = [];
}

// Single Order Detail Modal view
$selected_pedido = null;
if (isset($_GET['id'])) {
    $detail_id = (int)$_GET['id'];
    $stmt_sp = $pdo->prepare("SELECT p.*, m.numero AS mesa_numero, pr.nombre as punto_nombre, pr.direccion as punto_direccion, s.nombre as sucursal_nombre FROM pedidos p LEFT JOIN mesas m ON m.id=p.mesa_id LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id LEFT JOIN sucursales s ON s.id=p.sucursal_id WHERE p.id = ?{$branch_filter}");
    $stmt_sp->execute([$detail_id]);
    $selected_pedido = $stmt_sp->fetch();

    if ($selected_pedido) {
        $stmt_det = $pdo->prepare("SELECT * FROM pedido_detalle WHERE pedido_id = ?");
        $stmt_det->execute([$selected_pedido['id']]);
        $selected_pedido['detalles'] = $stmt_det->fetchAll();

        foreach ($selected_pedido['detalles'] as &$det) {
            $stmt_s = $pdo->prepare("SELECT nombre_salsa FROM pedido_salsas WHERE detalle_id = ?");
            $stmt_s->execute([$det['id']]);
            $det['salsas'] = $stmt_s->fetchAll(PDO::FETCH_COLUMN);
            
            $stmt_t = $pdo->prepare("SELECT nombre_topping FROM pedido_toppings WHERE detalle_id = ?");
            $stmt_t->execute([$det['id']]);
            $det['toppings'] = $stmt_t->fetchAll(PDO::FETCH_COLUMN);

            $stmt_a = $pdo->prepare("SELECT nombre_adicion, cantidad, precio_unitario FROM pedido_adiciones WHERE detalle_id = ?");
            $stmt_a->execute([$det['id']]);
            $det['adiciones'] = $stmt_a->fetchAll();
        }
        unset($det);
        $replacementStmt = $pdo->prepare("SELECT r.*, pn.nombre AS producto_nuevo, pn.tamano AS tamano_nuevo FROM pedido_reemplazos r JOIN productos pn ON pn.id=r.producto_nuevo_id WHERE r.pedido_id=? ORDER BY r.id DESC");
        $replacementStmt->execute([$selected_pedido['id']]);
        $selected_pedido['reemplazos'] = $replacementStmt->fetchAll();
    }
}
$replacement_products = $pdo->query('SELECT id,nombre,tamano,precio_base FROM productos WHERE activo=1 ORDER BY nombre,tamano')->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Gestión de Pedidos 🛍️</h1>
        <p class="text-muted">Controla y actualiza los estados de preparación y entrega</p>
    </div>
</div>

<!-- STATUS FILTERS -->
<div class="mb-4 d-flex flex-wrap gap-2">
    <a href="pedidos.php" class="btn btn-sm <?= $estado_filter === 'todos' ? 'btn-danger' : 'btn-outline-danger' ?> rounded-pill">Todos</a>
    <a href="pedidos.php?estado=Pendiente" class="btn btn-sm <?= $estado_filter === 'Pendiente' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark' ?> rounded-pill">Pendientes</a>
    <a href="pedidos.php?estado=Confirmado" class="btn btn-sm <?= $estado_filter === 'Confirmado' ? 'btn-info text-dark' : 'btn-outline-info text-dark' ?> rounded-pill">Confirmados</a>
    <a href="pedidos.php?estado=Preparando" class="btn btn-sm <?= $estado_filter === 'Preparando' ? 'btn-primary' : 'btn-outline-primary' ?> rounded-pill">Preparando</a>
    <a href="pedidos.php?estado=Listo+para+recoger" class="btn btn-sm <?= $estado_filter === 'Listo para recoger' ? 'btn-purple text-white' : 'btn-outline-secondary' ?> rounded-pill">Listos p/ Recoger</a>
    <a href="pedidos.php?estado=Entregado" class="btn btn-sm <?= $estado_filter === 'Entregado' ? 'btn-success' : 'btn-outline-success' ?> rounded-pill">Entregados</a>
    <a href="pedidos.php?estado=Cancelado" class="btn btn-sm <?= $estado_filter === 'Cancelado' ? 'btn-secondary' : 'btn-outline-secondary' ?> rounded-pill">Cancelados</a>
</div>

<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- ORDERS TABLE -->
<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4"># Pedido</th>
                        <th>Sucursal</th>
                        <th>Cliente</th>
                        <th>Modalidad</th>
                        <th>Total</th>
                        <th>Cambiar Estado</th>
                        <th>Fecha</th>
                        <th class="text-end pe-4">Detalles</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pedidos as $p): ?>
                        <tr>
                            <td class="ps-4 font-heading fw-bold text-danger"><?= htmlspecialchars($p['numero_pedido']) ?></td>
                            <td><span class="badge bg-light text-dark rounded-pill"><?= htmlspecialchars($p['sucursal_nombre'] ?? 'Principal') ?></span></td>
                            <td>
                                <strong><?= htmlspecialchars($p['nombre_cliente']) ?></strong>
                                <div class="small text-muted"><?= htmlspecialchars($p['telefono_cliente']) ?></div>
                            </td>
                            <td>
                                <?php if (!empty($p['mesa_id'])): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis rounded-pill">🍽️ Mesa <?= htmlspecialchars((string)($p['mesa_numero'] ?? $p['mesa_id'])) ?></span>
                                    <div class="small text-muted">Pedido local en mesa</div>
                                <?php elseif ($p['tipo_entrega'] === 'domicilio'): ?>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill">🏠 Domicilio</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">📍 Recogida</span>
                                    <div class="small text-muted"><?= htmlspecialchars($p['punto_nombre'] ?? '') ?> (<?= htmlspecialchars($p['hora_recogida'] ?? '') ?>)</div>
                                <?php endif; ?>
                            </td>
                            <td class="font-heading fw-bold text-danger"><?= formato_cop($p['total']) ?></td>
                            <td>
                                <form method="POST" action="pedidos.php" class="d-flex align-items-center gap-2" onsubmit="return prepararCambioEstado(this)">
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="pedido_id" value="<?= $p['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <select name="nuevo_estado" class="form-select form-select-sm rounded-pill" onchange="this.form.requestSubmit()">
                                        <option value="Pendiente" <?= $p['estado'] === 'Pendiente' ? 'selected' : '' ?>>Pendiente</option>
                                        <option value="Confirmado" <?= $p['estado'] === 'Confirmado' ? 'selected' : '' ?>>Confirmado</option>
                                        <option value="Preparando" <?= $p['estado'] === 'Preparando' ? 'selected' : '' ?>>Preparando</option>
                                        <option value="Listo para recoger" <?= $p['estado'] === 'Listo para recoger' ? 'selected' : '' ?>>Listo para recoger</option>
                                        <option value="Entregado" <?= $p['estado'] === 'Entregado' ? 'selected' : '' ?>>Entregado</option>
                                        <option value="Cancelado" <?= $p['estado'] === 'Cancelado' ? 'selected' : '' ?>>Cancelado</option>
                                    </select>
                                </form>
                                <?php if ((int)($p['pago_confirmado'] ?? 0) !== 1): ?>
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="action" value="confirm_payment">
                                        <input type="hidden" name="pedido_id" value="<?= (int)$p['id'] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <button class="btn btn-sm btn-outline-success rounded-pill" type="submit"><i class="fas fa-check me-1"></i>Confirmar pago</button>
                                    </form>
                                <?php else: ?><span class="badge bg-success-subtle text-success mt-2">Pago confirmado</span><?php endif; ?>
                            </td>
                            <td class="small"><?= date('d/m H:i', strtotime($p['fecha_creacion'])) ?></td>
                            <td class="text-end pe-4">
                                <div class="d-flex justify-content-end gap-2">
                                    <a href="../factura.php?pedido=<?= urlencode($p['numero_pedido']) ?>" class="btn btn-sm btn-danger rounded-pill px-3" title="Ver Factura PDF">
                                        <i class="fas fa-file-pdf me-1"></i> Factura
                                    </a>
                                    <a href="pedidos.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                        Ver Copa <i class="fas fa-search ms-1"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
function prepararCambioEstado(form) {
    const select = form.querySelector('[name="nuevo_estado"]');
    if (select.value !== 'Cancelado') return true;
    let reason = form.querySelector('[name="motivo_cancelacion"]');
    if (!reason) { reason = document.createElement('input'); reason.type = 'hidden'; reason.name = 'motivo_cancelacion'; form.appendChild(reason); }
    reason.value = window.prompt('Indica el motivo de la cancelación:') || '';
    if (!reason.value.trim()) { select.value = select.dataset.previous || 'Pendiente'; return false; }
    return true;
}
function confirmarReemplazo(form) {
    return window.confirm('Se enviará la propuesta al cliente y deberá aprobarla antes de preparar. ¿Continuar?');
}
document.querySelectorAll('[name="nuevo_estado"]').forEach((select) => { select.dataset.previous = select.value; });
</script>

<!-- ORDER DETAIL MODAL -->
<?php if ($selected_pedido): ?>
<div class="modal fade show d-block" tabindex="-1" style="background:rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title font-heading text-white mb-0">Detalle del Pedido #<?= htmlspecialchars($selected_pedido['numero_pedido']) ?></h5>
                <a href="pedidos.php" class="btn-close btn-close-white"></a>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <h6 class="font-heading text-danger">Cliente:</h6>
                        <p class="mb-1"><strong><?= htmlspecialchars((string)($selected_pedido['nombre_cliente'] ?? 'Cliente no registrado'), ENT_QUOTES, 'UTF-8') ?></strong></p>
                        <p class="mb-1">Email: <?= htmlspecialchars((string)($selected_pedido['email_cliente'] ?? 'No registrado'), ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="mb-0">Tel: <?= htmlspecialchars((string)($selected_pedido['telefono_cliente'] ?? 'No registrado'), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="font-heading text-danger">Entrega:</h6>
                        <?php if (!empty($selected_pedido['mesa_id'])): ?>
                            <p class="mb-0">🍽️ <strong>Mesa:</strong> <?= htmlspecialchars((string)($selected_pedido['mesa_numero'] ?? $selected_pedido['mesa_id']), ENT_QUOTES, 'UTF-8') ?></p>
                        <?php elseif ($selected_pedido['tipo_entrega'] === 'domicilio'): ?>
                            <p class="mb-0">🏠 <strong>Domicilio:</strong> <?= htmlspecialchars((string)($selected_pedido['direccion_entrega'] ?? 'Sin dirección'), ENT_QUOTES, 'UTF-8') ?></p>
                        <?php else: ?>
                            <p class="mb-1">📍 <strong>Recogida:</strong> <?= htmlspecialchars((string)($selected_pedido['punto_nombre'] ?? 'Sin punto asignado'), ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="mb-0">Hora: <?= htmlspecialchars((string)($selected_pedido['fecha_recogida'] ?? 'Sin fecha'), ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars((string)($selected_pedido['hora_recogida'] ?? 'Sin hora'), ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <h6 class="font-heading text-danger mb-3">Ingredientes Elegidos por el Cliente:</h6>
                <div class="list-group mb-3">
                    <?php foreach ($selected_pedido['detalles'] as $d): ?>
                        <div class="list-group-item p-3 rounded-3 mb-2 border">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="font-heading fs-5 text-danger"><?= htmlspecialchars($d['nombre_producto']) ?> (<?= htmlspecialchars($d['tamano_producto']) ?>)</strong>
                                <span class="badge bg-secondary font-heading">Cant: <?= $d['cantidad'] ?></span>
                            </div>
                            <div class="mt-2 small">
                                <?php if (!empty($d['salsas'])): ?>
                                    <div><strong>🍫 Salsas:</strong> <?= implode(', ', array_map('htmlspecialchars', $d['salsas'])) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($d['toppings'])): ?>
                                    <div><strong>🍪 Toppings:</strong> <?= implode(', ', array_map('htmlspecialchars', $d['toppings'])) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($d['adiciones'])): ?>
                                    <div class="text-danger"><strong>⭐ Adiciones Extra:</strong> 
                                        <?= implode(', ', array_map(function($a) { return htmlspecialchars($a['nombre_adicion']); }, $d['adiciones'])) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if (in_array($selected_pedido['estado'], ['Pendiente', 'Confirmado'], true)): ?>
                                <form method="POST" class="mt-3 p-2 bg-light rounded-3" onsubmit="return confirmarReemplazo(this)">
                                    <input type="hidden" name="action" value="solicitar_reemplazo">
                                    <input type="hidden" name="pedido_id" value="<?= (int)$selected_pedido['id'] ?>">
                                    <input type="hidden" name="detalle_id" value="<?= (int)$d['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <label class="form-label small fw-bold mb-1">Proponer reemplazo</label>
                                    <div class="row g-2">
                                        <div class="col-md-6"><select name="producto_nuevo_id" class="form-select form-select-sm" required><option value="">Producto disponible…</option><?php foreach ($replacement_products as $rp): ?><option value="<?= (int)$rp['id'] ?>"><?= htmlspecialchars($rp['nombre'] . ' · ' . $rp['tamano'] . ' · ' . formato_cop($rp['precio_base'])) ?></option><?php endforeach; ?></select></div>
                                        <div class="col-md-4"><input name="motivo" class="form-control form-control-sm" placeholder="Motivo obligatorio" required></div>
                                        <div class="col-md-2"><button class="btn btn-sm btn-outline-danger w-100">Solicitar</button></div>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex justify-content-between fs-4 font-heading text-danger bg-light p-3 rounded-3">
                    <span>Total del Pedido:</span>
                    <span><?= formato_cop($selected_pedido['total']) ?></span>
                </div>
                <?php if (!empty($selected_pedido['reemplazos'])): ?><div class="mt-3"><h6 class="font-heading text-danger">Reemplazos</h6><?php foreach ($selected_pedido['reemplazos'] as $r): ?><div class="small border rounded-3 p-2 mb-1"><?= htmlspecialchars($r['nombre_producto'] ?? '') ?> → <?= htmlspecialchars($r['producto_nuevo']) ?> · <?= htmlspecialchars($r['estado']) ?> · Diferencia <?= formato_cop($r['diferencia_total']) ?></div><?php endforeach; ?></div><?php endif; ?>
            </div>
            <div class="modal-footer border-0 p-4">
                <a href="../factura.php?pedido=<?= urlencode($selected_pedido['numero_pedido']) ?>" class="btn btn-danger font-heading rounded-pill px-4 me-auto">
                    <i class="fas fa-file-pdf me-2"></i> Abrir Factura PDF
                </a>
                <a href="pedidos.php" class="btn btn-secondary rounded-pill px-4">Cerrar</a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
