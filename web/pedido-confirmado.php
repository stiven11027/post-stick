<?php
// pedido-confirmado.php - Order Confirmation & Receipt Screen
require_once __DIR__ . '/config/db.php';

$numero_pedido = $_GET['pedido'] ?? '';
if (empty($numero_pedido)) {
    header("Location: index.php");
    exit;
}

// Fetch Order Details
try {
    $stmt = $pdo->prepare("SELECT p.*, pr.nombre as punto_nombre, pr.direccion as punto_direccion, pr.telefono as punto_telefono FROM pedidos p LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id WHERE p.numero_pedido = ?");
    $stmt->execute([$numero_pedido]);
    $pedido = $stmt->fetch();

    if (!$pedido) {
        header("Location: index.php");
        exit;
    }

    // Ownership Verification (IDOR Protection)
    $user_id = $_SESSION['usuario_id'] ?? null;
    $es_admin = es_admin();
    $pedidos_invitado = $_SESSION['pedidos_invitado'] ?? [];

    $tiene_acceso = false;

    if ($es_admin) {
        $tiene_acceso = true;
    } elseif ($pedido['usuario_id'] !== null) {
        if ($user_id && (int)$pedido['usuario_id'] === (int)$user_id) {
            $tiene_acceso = true;
        }
    } else {
        // Guest order verification
        if (in_array($pedido['numero_pedido'], $pedidos_invitado) ||
            ($user_id && $pedido['email_cliente'] === ($_SESSION['usuario_email'] ?? ''))) {
            $tiene_acceso = true;
        }
    }

    if (!$tiene_acceso) {
        http_response_code(403);
        die("<div style='font-family:sans-serif; text-align:center; padding:50px;'>
                <h2 style='color:#d90429;'>⛔ Acceso Denegado (403)</h2>
                <p>No tienes permiso para consultar la información de este pedido.</p>
                <a href='index.php' style='color:#d90429;'>Volver al Inicio</a>
             </div>");
    }

    // Fetch Details
    $stmt_det = $pdo->prepare("SELECT * FROM pedido_detalle WHERE pedido_id = ?");
    $stmt_det->execute([$pedido['id']]);
    $detalles = $stmt_det->fetchAll();

    foreach ($detalles as &$det) {
        $stmt_s = $pdo->prepare("SELECT nombre_salsa FROM pedido_salsas WHERE detalle_id = ?");
        $stmt_s->execute([$det['id']]);
        $det['salsas'] = $stmt_s->fetchAll(PDO::FETCH_COLUMN);

        $stmt_t = $pdo->prepare("SELECT nombre_topping, tipo_topping FROM pedido_toppings WHERE detalle_id = ?");
        $stmt_t->execute([$det['id']]);
        $det['toppings'] = $stmt_t->fetchAll();

        $stmt_a = $pdo->prepare("SELECT nombre_adicion, cantidad, precio_unitario FROM pedido_adiciones WHERE detalle_id = ?");
        $stmt_a->execute([$det['id']]);
        $det['adiciones'] = $stmt_a->fetchAll();
    }
    unset($det);

    $historyStmt = $pdo->prepare("SELECT h.estado_anterior, h.estado_nuevo, h.motivo, h.fecha_creacion, COALESCE(u.nombre, 'Sistema') AS usuario_nombre FROM pedido_historial h LEFT JOIN usuarios u ON u.id = h.usuario_id WHERE h.pedido_id = ? ORDER BY h.fecha_creacion ASC, h.id ASC");
    $historyStmt->execute([$pedido['id']]);
    $historial = $historyStmt->fetchAll();

} catch (Exception $e) {
    header("Location: index.php");
    exit;
}

include __DIR__ . '/includes/header.php';
?>
<?php if (!in_array($pedido['estado'], ['Entregado', 'Cancelado'], true)): ?>
    <script>setTimeout(function () { window.location.reload(); }, 5000);</script>
<?php endif; ?>

<div class="container py-5">
    <div class="max-width-800 mx-auto">
        <div class="text-center mb-5">
            <div class="display-1 text-danger mb-2">🎉</div>
            <h1 class="display-5 font-heading text-danger">¡Pedido Recibido con Éxito!</h1>
            <p class="lead text-muted">Gracias por comprar en <strong>Post Stick</strong>. Tu pedido ya está en nuestro sistema.</p>
            <div class="alert alert-info rounded-3">Puedes consultar aquí tu factura y el seguimiento del pedido desde la web o la app.</div>
            <span class="badge bg-danger fs-5 px-4 py-2 rounded-pill font-heading">
                Pedido #: <?= htmlspecialchars($pedido['numero_pedido']) ?>
            </span>
        </div>

        <div class="card border-0 shadow-lg rounded-4 overflow-hidden mb-4">
            <div class="card-header bg-danger text-white p-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="font-heading mb-0 text-white">Estado del Pedido</h4>
                        <small class="opacity-75">Actualizado en tiempo real</small>
                    </div>
                    <span class="badge bg-light text-danger fs-6 px-3 py-2 rounded-pill font-heading">
                        <i class="fas fa-clock me-1"></i> <?= htmlspecialchars($pedido['estado']) ?>
                    </span>
                </div>
            </div>

            <div class="card-body p-4">
                <div class="row g-4 mb-4">
                    <div class="col-md-6">
                        <h5 class="font-heading text-danger">Datos del Cliente</h5>
                        <p class="mb-1"><strong>Nombre:</strong> <?= htmlspecialchars($pedido['nombre_cliente']) ?></p>
                        <p class="mb-1"><strong>Email:</strong> <?= htmlspecialchars($pedido['email_cliente']) ?></p>
                        <p class="mb-0"><strong>Teléfono:</strong> <?= htmlspecialchars($pedido['telefono_cliente']) ?></p>
                    </div>

                    <div class="col-md-6">
                        <h5 class="font-heading text-danger">Detalles de Entrega</h5>
                        <?php if ($pedido['tipo_entrega'] === 'domicilio'): ?>
                            <p class="mb-1"><strong>Modalidad:</strong> 🏠 Domicilio</p>
                            <p class="mb-0"><strong>Dirección:</strong> <?= htmlspecialchars($pedido['direccion_entrega']) ?></p>
                        <?php else: ?>
                            <p class="mb-1"><strong>Modalidad:</strong> 📍 Recoger en Punto Físico</p>
                            <p class="mb-1"><strong>Sede:</strong> <?= htmlspecialchars($pedido['punto_nombre'] ?? 'Post Stick') ?> (<?= htmlspecialchars($pedido['punto_direccion'] ?? '') ?>)</p>
                            <p class="mb-0"><strong>Fecha y Hora:</strong> <?= htmlspecialchars($pedido['fecha_recogida']) ?> - <?= htmlspecialchars($pedido['hora_recogida']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <hr class="my-4">

                <h5 class="font-heading text-danger mb-3">Detalle de Productos</h5>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle">
                        <thead class="bg-light">
                            <tr>
                                <th>Producto</th>
                                <th>Personalización</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detalles as $d): ?>
                                <tr>
                                    <td>
                                        <strong class="font-heading"><?= htmlspecialchars($d['nombre_producto']) ?></strong>
                                        <span class="badge bg-secondary ms-1"><?= htmlspecialchars($d['tamano_producto']) ?></span>
                                    </td>
                                    <td class="small">
                                        <?php if (!empty($d['salsas'])): ?>
                                            <div><strong>Salsas:</strong> <?= implode(', ', array_map('htmlspecialchars', $d['salsas'])) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($d['toppings'])): ?>
                                            <div><strong>Toppings:</strong> 
                                                <?= implode(', ', array_map(function($t) { return htmlspecialchars($t['nombre_topping']); }, $d['toppings'])) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($d['adiciones'])): ?>
                                            <div class="text-danger"><strong>Adiciones:</strong> 
                                                <?= implode(', ', array_map(function($a) { return htmlspecialchars($a['nombre_adicion']); }, $d['adiciones'])) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-heading"><?= $d['cantidad'] ?></td>
                                    <td class="text-end font-heading text-danger"><?= formato_cop($d['subtotal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row justify-content-end">
                    <div class="col-md-5">
                        <div class="p-3 bg-light rounded-3">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Subtotal:</span>
                                <strong><?= formato_cop($pedido['subtotal']) ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Envío / Entrega:</span>
                                <strong><?= formato_cop($pedido['costo_envio']) ?></strong>
                            </div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between fs-5 font-heading text-danger">
                                <span>Total Pagado:</span>
                                <span><?= formato_cop($pedido['total']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($historial)): ?>
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <h5 class="font-heading text-danger mb-3">Seguimiento del pedido</h5>
                <div class="list-group list-group-flush">
                    <?php foreach ($historial as $evento): ?>
                        <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <div><strong><?= htmlspecialchars($evento['estado_nuevo']) ?></strong><?php if (!empty($evento['motivo'])): ?> <span class="text-muted">· <?= htmlspecialchars($evento['motivo']) ?></span><?php endif; ?><div class="small text-muted">Por <?= htmlspecialchars($evento['usuario_nombre']) ?></div></div>
                            <time class="small text-muted text-nowrap"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($evento['fecha_creacion']))) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap justify-content-center gap-3">
            <button type="button" class="btn btn-danger font-heading rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#facturaModal">
                <i class="fas fa-file-invoice me-2"></i> VER FACTURA
            </button>
            <button type="button" onclick="descargarFacturaConfirmadaPDF();" class="btn btn-outline-danger font-heading rounded-pill px-4 shadow-sm">
                <i class="fas fa-download me-2"></i> DESCARGAR FACTURA.PDF
            </button>
            <a href="index.php" class="btn btn-poststick rounded-pill px-4">
                <i class="fas fa-home me-2"></i> VOLVER AL INICIO
            </a>
        </div>
    </div>
</div>

<!-- INVOICE MODAL (Misma página) -->
<div class="modal fade" id="facturaModal" tabindex="-1" aria-labelledby="facturaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header bg-danger text-white rounded-top-4 p-3">
                <h5 class="modal-title font-heading text-white mb-0" id="facturaModalLabel">
                    🍓 Factura / Comprobante N° <?= htmlspecialchars($pedido['numero_pedido']) ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-white" id="printableInvoice">
                <!-- FACTURA EMBEDDED CONTENT -->
                <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                    <div>
                        <h3 class="font-heading text-danger mb-0">🍓 Post Stick</h3>
                        <p class="small text-muted mb-0"><strong>Post Stick S.A.S.</strong> | NIT: 901.542.890-1</p>
                        <p class="small text-muted mb-0">Fusagasugá, Cundinamarca, Colombia | Tel: 000 000 0000</p>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-danger-subtle text-danger font-heading px-3 py-2 rounded-pill fs-6 d-block mb-1">
                            Factura #: <?= htmlspecialchars($pedido['numero_pedido']) ?>
                        </span>
                        <small class="text-muted"><?= date('d/m/Y h:i A', strtotime($pedido['fecha_creacion'])) ?></small>
                    </div>
                </div>

                <div class="row g-3 p-3 bg-light rounded-3 mb-3">
                    <div class="col-sm-6">
                        <h6 class="font-heading text-danger mb-1"><i class="fas fa-user me-1"></i> Cliente:</h6>
                        <p class="mb-0 small"><strong><?= htmlspecialchars($pedido['nombre_cliente']) ?></strong></p>
                        <p class="mb-0 small text-muted"><?= htmlspecialchars($pedido['email_cliente']) ?> | Tel: <?= htmlspecialchars($pedido['telefono_cliente']) ?></p>
                    </div>
                    <div class="col-sm-6">
                        <h6 class="font-heading text-danger mb-1"><i class="fas fa-truck me-1"></i> Entrega:</h6>
                        <?php if ($pedido['tipo_entrega'] === 'domicilio'): ?>
                            <p class="mb-0 small"><strong>🏠 Domicilio:</strong> <?= htmlspecialchars($pedido['direccion_entrega']) ?></p>
                        <?php else: ?>
                            <p class="mb-0 small"><strong>📍 Recogida:</strong> <?= htmlspecialchars($pedido['punto_nombre'] ?? 'Post Stick') ?> (<?= htmlspecialchars($pedido['hora_recogida']) ?>)</p>
                        <?php endif; ?>
                    </div>
                </div>

                <h6 class="font-heading text-danger mb-2">Detalle de Productos:</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="bg-light">
                            <tr class="small text-muted font-heading">
                                <th>Item</th>
                                <th>Descripción</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <?php foreach ($detalles as $d): ?>
                                <tr>
                                    <td class="font-heading"><?= htmlspecialchars($d['nombre_producto']) ?> (<?= htmlspecialchars($d['tamano_producto']) ?>)</td>
                                    <td>
                                        <?php if (!empty($d['salsas'])): ?><div><strong>🍫 Salsas:</strong> <?= implode(', ', array_map('htmlspecialchars', $d['salsas'])) ?></div><?php endif; ?>
                                        <?php if (!empty($d['toppings'])): ?><div><strong>🍪 Toppings:</strong> <?= implode(', ', array_map(function($t){return htmlspecialchars($t['nombre_topping']);}, $d['toppings'])) ?></div><?php endif; ?>
                                        <?php if (!empty($d['adiciones'])): ?><div class="text-danger"><strong>⭐ Adiciones:</strong> <?= implode(', ', array_map(function($a){return htmlspecialchars($a['nombre_adicion']);}, $d['adiciones'])) ?></div><?php endif; ?>
                                    </td>
                                    <td class="text-center font-heading"><?= $d['cantidad'] ?></td>
                                    <td class="text-end font-heading text-danger"><?= formato_cop($d['subtotal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="p-3 bg-light rounded-3 text-end mb-2">
                    <div class="small">Subtotal Productos: <strong><?= formato_cop($pedido['subtotal']) ?></strong></div>
                    <div class="small">Costo Envío / Entrega: <strong><?= formato_cop($pedido['costo_envio']) ?></strong></div>
                    <div class="fs-5 font-heading text-danger mt-1">TOTAL GENERAL: <?= formato_cop($pedido['total']) ?></div>
                </div>
            </div>
            <div class="modal-footer bg-light p-3">
                <button type="button" onclick="descargarFacturaConfirmadaPDF();" class="btn btn-danger font-heading rounded-pill px-4">
                    <i class="fas fa-file-download me-2"></i> DESCARGAR FACTURA.PDF
                </button>
                <button type="button" onclick="window.print();" class="btn btn-outline-secondary rounded-pill px-3">
                    <i class="fas fa-print me-1"></i> Imprimir
                </button>
                <button type="button" class="btn btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    body * {
        visibility: hidden !important;
    }
    #printableInvoice, #printableInvoice * {
        visibility: visible !important;
    }
    #printableInvoice {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        padding: 20px !important;
        background: #ffffff !important;
    }
    .modal {
        position: static !important;
        display: block !important;
    }
    .modal-dialog {
        max-width: 100% !important;
        margin: 0 !important;
    }
    .modal-header, .modal-footer, .btn-close {
        display: none !important;
    }
}
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function descargarFacturaConfirmadaPDF() {
    const el = document.getElementById('printableInvoice');
    if (!el) return;

    const opt = {
        margin:       [8, 8, 8, 8],
        filename:     'factura_<?= htmlspecialchars($pedido['numero_pedido']) ?>.pdf',
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true, logging: false },
        jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
    };

    html2pdf().set(opt).from(el).save();
}

// Descarga automatica en la primera carga del pedido confirmado
document.addEventListener('DOMContentLoaded', () => {
    const pedidoNum = '<?= htmlspecialchars($pedido['numero_pedido']) ?>';
    const storageKey = 'factura_descargada_' + pedidoNum;
    if (!sessionStorage.getItem(storageKey)) {
        sessionStorage.setItem(storageKey, '1');
        setTimeout(() => {
            descargarFacturaConfirmadaPDF();
        }, 1200);
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
