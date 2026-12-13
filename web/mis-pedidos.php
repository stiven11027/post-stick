<?php
// mis-pedidos.php - Customer Order History
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/pedido_flujo.php';
require_once __DIR__ . '/includes/resend_mailer.php';

if (!esta_autenticado()) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['usuario_id'];
$cancel_error = '';
$cancel_ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'responder_reemplazo') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $cancel_error = 'La sesión del formulario expiró.';
    } else {
        try {
            $pdo->beginTransaction();
            $replacement = responder_reemplazo($pdo, (int)($_POST['reemplazo_id'] ?? 0), (int)$user_id, limpiar($_POST['decision'] ?? ''), (int)$user_id);
            $pdo->commit();
            notificar_pedido_por_email($replacement, 'Reemplazo ' . ($replacement['estado'] ?? 'respondido'));
            $cancel_ok = 'Tu respuesta al reemplazo fue registrada.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $cancel_error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo responder el reemplazo.';
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancelar_pedido') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $cancel_error = 'La sesión del formulario expiró.';
    } else {
        try {
            $pdo->beginTransaction();
            $cancelled = cancelar_pedido_cliente($pdo, (int)($_POST['pedido_id'] ?? 0), (int)$user_id, limpiar($_POST['motivo'] ?? ''));
            $pdo->commit();
            notificar_pedido_por_email($cancelled, 'Cancelado');
            $cancel_ok = 'Pedido cancelado correctamente.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $cancel_error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo cancelar el pedido.';
        }
    }
}

$notifications = $pdo->prepare('SELECT id, titulo, mensaje FROM notificaciones WHERE usuario_id = ? AND leida = 0 ORDER BY id DESC LIMIT 5');
$notifications->execute([$user_id]);
$notifications = $notifications->fetchAll();
if ($notifications) {
    $pdo->prepare('UPDATE notificaciones SET leida = 1 WHERE usuario_id = ? AND leida = 0')->execute([$user_id]);
}

try {
    $stmt = $pdo->prepare("SELECT * FROM pedidos WHERE usuario_id = ? ORDER BY id DESC");
    $stmt->execute([$user_id]);
    $pedidos = $stmt->fetchAll();
} catch (Exception $e) {
    $pedidos = [];
}
$reemplazos = [];
if ($pedidos) {
    $ids = array_map(static fn($p) => (int)$p['id'], $pedidos);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $rs = $pdo->prepare("SELECT r.*, p.nombre AS producto_nuevo, p.tamano AS tamano_nuevo, d.nombre_producto AS producto_original FROM pedido_reemplazos r JOIN productos p ON p.id=r.producto_nuevo_id JOIN pedido_detalle d ON d.id=r.detalle_id WHERE r.pedido_id IN ($marks) ORDER BY r.id DESC");
    $rs->execute($ids);
    foreach ($rs->fetchAll() as $r) $reemplazos[(int)$r['pedido_id']][] = $r;
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="display-5 font-heading mb-0">Mis Pedidos 🛍️</h1>
        <a href="productos.php" class="btn btn-poststick rounded-pill">NUEVO PEDIDO</a>
    </div>

    <?php foreach ($notifications as $notification): ?>
        <div class="alert alert-info rounded-3"><strong><?= htmlspecialchars($notification['titulo']) ?>:</strong> <?= htmlspecialchars($notification['mensaje']) ?></div>
    <?php endforeach; ?>
    <?php if ($cancel_ok): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($cancel_ok) ?></div><?php endif; ?>
    <?php if ($cancel_error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($cancel_error) ?></div><?php endif; ?>

    <?php if (empty($pedidos)): ?>
        <div class="card border-0 shadow-sm rounded-4 text-center py-5">
            <div class="card-body">
                <div class="display-1 text-muted mb-3">🍓</div>
                <h3 class="font-heading mb-2">No tienes pedidos realizados</h3>
                <p class="text-muted mb-4">¡Realiza tu primer pedido y disfruta de las mejores fresas con crema!</p>
                <a href="productos.php" class="btn btn-poststick px-4 py-2">IR AL MENÚ</a>
            </div>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4">Número de Pedido</th>
                                <th>Fecha</th>
                                <th>Tipo Entrega</th>
                                <th>Total</th>
                                <th>Estado</th>
                                <th class="text-end pe-4">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pedidos as $p): ?>
                                <tr>
                                    <td class="ps-4 fw-bold font-heading text-danger">
                                        <?= htmlspecialchars($p['numero_pedido']) ?>
                                    </td>
                                    <td><?= date('d/m/Y h:i A', strtotime($p['fecha_creacion'])) ?></td>
                                    <td>
                                        <?php if ($p['tipo_entrega'] === 'domicilio'): ?>
                                            <span class="badge bg-primary-subtle text-primary rounded-pill">🏠 Domicilio</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">📍 Recogida</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-heading fw-bold text-danger"><?= formato_cop($p['total']) ?></td>
                                    <td>
                                        <?php
                                        $badge_class = 'bg-secondary';
                                        if ($p['estado'] === 'Pendiente') $badge_class = 'bg-warning text-dark';
                                        elseif ($p['estado'] === 'Confirmado') $badge_class = 'bg-info text-dark';
                                        elseif ($p['estado'] === 'Preparando') $badge_class = 'bg-primary';
                                        elseif ($p['estado'] === 'Listo para recoger') $badge_class = 'bg-purple text-white';
                                        elseif ($p['estado'] === 'Entregado') $badge_class = 'bg-success';
                                        elseif ($p['estado'] === 'Cancelado') $badge_class = 'bg-danger';
                                        ?>
                                        <span class="badge <?= $badge_class ?> rounded-pill px-3 py-2">
                                            <?= htmlspecialchars($p['estado']) ?>
                                        </span>
                                    </td>
                                    <td class="text-end pe-4">
                                        <?php foreach (($reemplazos[(int)$p['id']] ?? []) as $r): ?>
                                            <?php if ($r['estado'] === 'pendiente'): ?>
                                                <div class="alert alert-warning small text-start mb-2">Reemplazo: <strong><?= htmlspecialchars($r['producto_original']) ?></strong> por <strong><?= htmlspecialchars($r['producto_nuevo']) ?></strong>. Diferencia: <?= formato_cop($r['diferencia_total']) ?>
                                                    <div class="mt-2 d-flex gap-1"><form method="POST"><input type="hidden" name="action" value="responder_reemplazo"><input type="hidden" name="reemplazo_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="decision" value="aceptado"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><button class="btn btn-sm btn-success">Aceptar</button></form><form method="POST"><input type="hidden" name="action" value="responder_reemplazo"><input type="hidden" name="reemplazo_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="decision" value="rechazado"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><button class="btn btn-sm btn-outline-danger">Rechazar</button></form></div>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                        <div class="d-flex justify-content-end gap-2">
                                            <a href="factura.php?pedido=<?= urlencode($p['numero_pedido']) ?>" class="btn btn-sm btn-danger rounded-pill px-3" title="Ver Factura PDF">
                                                <i class="fas fa-file-pdf me-1"></i> Factura
                                            </a>
                                            <a href="pedido-confirmado.php?pedido=<?= urlencode($p['numero_pedido']) ?>" class="btn btn-sm btn-outline-danger rounded-pill">
                                                Ver Detalle <i class="fas fa-arrow-right ms-1"></i>
                                            </a>
                                            <?php if (in_array($p['estado'], ['Pendiente', 'Confirmado'], true)): ?>
                                                <form method="POST" class="d-inline" onsubmit="return cancelarPedido(this)">
                                                    <input type="hidden" name="action" value="cancelar_pedido">
                                                    <input type="hidden" name="pedido_id" value="<?= (int)$p['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="motivo" value="">
                                                    <button class="btn btn-sm btn-outline-secondary rounded-pill">Cancelar</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
<script>
function cancelarPedido(form) {
    const motivo = window.prompt('Indica el motivo de la cancelación:');
    if (!motivo || !motivo.trim()) return false;
    form.querySelector('[name="motivo"]').value = motivo.trim();
    return window.confirm('¿Confirmas la cancelación de este pedido?');
}
</script>
