<?php
// factura.php - Professional Invoice & PDF Receipt Generator
require_once __DIR__ . '/config/db.php';

$numero_pedido = $_GET['pedido'] ?? $_GET['id'] ?? '';

if (empty($numero_pedido)) {
    header("Location: index.php");
    exit;
}

// Fetch Order Details
try {
    if (ctype_digit((string)$numero_pedido)) {
        $stmt = $pdo->prepare("SELECT p.*, pr.nombre as punto_nombre, pr.direccion as punto_direccion, pr.telefono as punto_telefono FROM pedidos p LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id WHERE p.id = ? OR p.numero_pedido = ?");
        $stmt->execute([(int)$numero_pedido, (string)$numero_pedido]);
    } else {
        $stmt = $pdo->prepare("SELECT p.*, pr.nombre as punto_nombre, pr.direccion as punto_direccion, pr.telefono as punto_telefono FROM pedidos p LEFT JOIN puntos_recogida pr ON p.punto_recogida_id = pr.id WHERE p.numero_pedido = ?");
        $stmt->execute([(string)$numero_pedido]);
    }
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
                <p>No tienes permiso para consultar esta factura.</p>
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

} catch (Exception $e) {
    header("Location: index.php");
    exit;
}

// Auto print trigger check
$auto_print = isset($_GET['print']) && $_GET['print'] == 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factura_Post Stick_<?= htmlspecialchars($pedido['numero_pedido']) ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --poststick-red: #d90429;
            --poststick-dark: #2b2d42;
            --poststick-light-bg: #fff0f3;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: #333;
            background-color: #f8f9fa;
        }

        .font-heading {
            font-family: 'Outfit', sans-serif;
            font-weight: 700;
        }

        .invoice-card {
            max-width: 850px;
            margin: 30px auto;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            padding: 40px;
            border: 1px solid #eaeaea;
            position: relative;
            overflow: hidden;
        }

        .invoice-header {
            border-bottom: 2px solid #f1f1f1;
            padding-bottom: 25px;
            margin-bottom: 25px;
        }

        .brand-logo {
            font-size: 2.2rem;
            color: var(--poststick-red);
            font-weight: 800;
            line-height: 1;
        }

        .invoice-badge {
            background-color: #fff0f3;
            color: var(--poststick-red);
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.95rem;
            font-weight: 700;
            display: inline-block;
        }

        .status-stamp {
            border: 2px solid #28a745;
            color: #28a745;
            font-weight: 800;
            text-transform: uppercase;
            padding: 4px 12px;
            border-radius: 6px;
            letter-spacing: 1px;
            display: inline-block;
            transform: rotate(-3deg);
        }

        .table-invoice th {
            background-color: #f8f9fa;
            color: #495057;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #dee2e6;
        }

        .table-invoice td {
            vertical-align: middle;
            padding: 12px 15px;
        }

        .totals-table td {
            padding: 6px 0;
        }

        .totals-grand-total {
            font-size: 1.3rem;
            color: var(--poststick-red);
            border-top: 2px solid var(--poststick-red);
            padding-top: 8px;
        }

        .watermark {
            position: absolute;
            right: 20px;
            bottom: 20px;
            font-size: 8rem;
            opacity: 0.03;
            pointer-events: none;
            user-select: none;
        }

        /* PRINT MEDIA STYLES - PDF CLEAN EXPORT */
        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .no-print {
                display: none !important;
            }

            .invoice-card {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }

            .status-stamp {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .bg-light, .table-invoice th {
                background-color: #f8f9fa !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
</head>
<body>

<!-- NO-PRINT ACTION BAR -->
<div class="no-print bg-dark text-white py-3 shadow-sm sticky-top">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <span class="font-heading text-warning me-2">🍓 Factura Post Stick:</span>
            <strong>#<?= htmlspecialchars($pedido['numero_pedido']) ?></strong>
        </div>
        <div class="d-flex gap-2">
            <button onclick="descargarFacturaPDF();" class="btn btn-danger font-heading px-4 rounded-pill me-2"><i class="fas fa-file-download me-2"></i> Descargar PDF</button>
            <button onclick="window.print();" class="btn btn-outline-light font-heading px-3 rounded-pill">
                <i class="fas fa-file-pdf me-2"></i> Imprimir / Guardar en PDF
            </button>
            <a href="pedido-confirmado.php?pedido=<?= urlencode($pedido['numero_pedido']) ?>" class="btn btn-outline-light rounded-pill px-3">
                <i class="fas fa-arrow-left me-1"></i> Volver al Pedido
            </a>
        </div>
    </div>
</div>

<div class="container py-2">
    <div class="invoice-card">
        <div class="watermark">🍓</div>

        <!-- INVOICE HEADER -->
        <div class="invoice-header">
            <div class="row align-items-center">
                <div class="col-6">
                    <div class="brand-logo font-heading mb-1">
                        🍓 Post Stick
                    </div>
                    <p class="text-muted small mb-1"><strong>Post Stick S.A.S.</strong> | NIT: 901.542.890-1</p>
                    <p class="text-muted small mb-0">Fusagasugá, Cundinamarca, Colombia | Tel: 000 000 0000</p>
                    <p class="text-muted small mb-0">demo@poststick.local | poststick.local</p>
                </div>
                <div class="col-6 text-end">
                    <h3 class="font-heading text-uppercase text-dark mb-1">FACTURA DE VENTA</h3>
                    <div class="invoice-badge mb-2">
                        Factura N°: <?= htmlspecialchars($pedido['numero_pedido']) ?>
                    </div>
                    <div class="small text-muted mb-2">
                        <strong>Fecha de Emisión:</strong> <?= date('d/m/Y h:i A', strtotime($pedido['fecha_creacion'])) ?>
                    </div>
                    <div>
                        <span class="status-stamp">
                            <i class="fas fa-check-circle me-1"></i> <?= strtoupper(htmlspecialchars($pedido['estado'])) ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- CUSTOMER & DELIVERY INFORMATION -->
        <div class="row mb-4 p-3 bg-light rounded-4 g-3">
            <div class="col-sm-6">
                <h6 class="font-heading text-danger mb-2"><i class="fas fa-user me-1"></i> Facturado a:</h6>
                <p class="mb-1"><strong><?= htmlspecialchars($pedido['nombre_cliente']) ?></strong></p>
                <p class="mb-1 small text-muted"><i class="fas fa-envelope me-1"></i> <?= htmlspecialchars($pedido['email_cliente']) ?></p>
                <p class="mb-0 small text-muted"><i class="fas fa-phone me-1"></i> <?= htmlspecialchars($pedido['telefono_cliente']) ?></p>
            </div>
            <div class="col-sm-6 border-sm-start">
                <h6 class="font-heading text-danger mb-2"><i class="fas fa-truck me-1"></i> Modalidad de Entrega:</h6>
                <?php if ($pedido['tipo_entrega'] === 'domicilio'): ?>
                    <p class="mb-1"><strong>🏠 Domicilio en Fusagasugá</strong></p>
                    <p class="mb-0 small text-muted"><strong>Dirección:</strong> <?= htmlspecialchars($pedido['direccion_entrega']) ?></p>
                <?php else: ?>
                    <p class="mb-1"><strong>📍 Recogida en Punto Físico</strong></p>
                    <p class="mb-1 small text-muted"><strong>Sede:</strong> <?= htmlspecialchars($pedido['punto_nombre'] ?? 'Post Stick') ?> (<?= htmlspecialchars($pedido['punto_direccion'] ?? '') ?>)</p>
                    <p class="mb-0 small text-muted"><strong>Horario:</strong> <?= htmlspecialchars($pedido['fecha_recogida']) ?> - <?= htmlspecialchars($pedido['hora_recogida']) ?></p>
                <?php endif; ?>
                <p class="mb-0 small text-muted mt-1"><strong>Método de Pago:</strong> <?= ucfirst(htmlspecialchars($pedido['metodo_pago'])) ?></p>
            </div>
        </div>

        <!-- ITEMS TABLE -->
        <div class="table-responsive mb-4">
            <table class="table table-invoice align-middle">
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 50%;">Descripción / Preparación Personalizada</th>
                        <th class="text-center" style="width: 10%;">Cant.</th>
                        <th class="text-end" style="width: 17%;">Precio U.</th>
                        <th class="text-end" style="width: 18%;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idx = 1; foreach ($detalles as $d): ?>
                        <tr>
                            <td class="text-center text-muted fw-bold"><?= $idx++ ?></td>
                            <td>
                                <strong class="font-heading fs-6 text-dark d-block"><?= htmlspecialchars($d['nombre_producto']) ?></strong>
                                <span class="badge bg-secondary font-heading me-2"><?= htmlspecialchars($d['tamano_producto']) ?></span>
                                
                                <div class="small text-muted mt-1">
                                    <?php if (!empty($d['salsas'])): ?>
                                        <div>🍫 <strong>Salsas:</strong> <?= implode(', ', array_map('htmlspecialchars', $d['salsas'])) ?></div>
                                    <?php endif; ?>

                                    <?php if (!empty($d['toppings'])): ?>
                                        <div>🍪 <strong>Toppings:</strong> 
                                            <?= implode(', ', array_map(function($t) { return htmlspecialchars($t['nombre_topping']); }, $d['toppings'])) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($d['adiciones'])): ?>
                                        <div class="text-danger fw-semibold">⭐ <strong>Adiciones:</strong> 
                                            <?= implode(', ', array_map(function($a) { return htmlspecialchars($a['nombre_adicion']); }, $d['adiciones'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-center font-heading fs-6 fw-bold"><?= $d['cantidad'] ?></td>
                            <td class="text-end small"><?= formato_cop($d['precio_unitario']) ?></td>
                            <td class="text-end font-heading text-danger fw-bold fs-6"><?= formato_cop($d['subtotal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- TOTALS BREAKDOWN & NOTES -->
        <div class="row align-items-end mb-4">
            <div class="col-sm-7 mb-3 mb-sm-0">
                <div class="p-3 border rounded-3 bg-light">
                    <h6 class="font-heading text-danger mb-1"><i class="fas fa-sticky-note me-1"></i> Notas del Cliente / Instrucciones:</h6>
                    <p class="small text-muted mb-0">
                        <?= !empty($pedido['notas']) ? nl2br(htmlspecialchars($pedido['notas'])) : 'Sin especificaciones adicionales.' ?>
                    </p>
                </div>
            </div>
            <div class="col-sm-5">
                <table class="w-100 totals-table">
                    <tr>
                        <td class="text-muted">Subtotal Productos:</td>
                        <td class="text-end fw-bold"><?= formato_cop($pedido['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Costo de Entrega / Envío:</td>
                        <td class="text-end fw-bold"><?= formato_cop($pedido['costo_envio']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">IVA / Impuestos (0%):</td>
                        <td class="text-end fw-bold">$0 COP</td>
                    </tr>
                    <tr class="totals-grand-total">
                        <td class="font-heading">TOTAL GENERAL:</td>
                        <td class="text-end font-heading fw-bold"><?= formato_cop($pedido['total']) ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- INVOICE FOOTER -->
        <div class="border-top pt-4 mt-4 text-center">
            <div class="row align-items-center">
                <div class="col-md-8 text-md-start mb-2 mb-md-0">
                    <p class="small text-muted mb-1">
                        🍓 <strong>¡Gracias por tu compra en Post Stick!</strong> Conserva este recibo o factura digital como soporte de tu pedido.
                    </p>
                    <p class="small text-muted mb-0">
                        Documento generado electrónicamente. No requiere firma física según regulación vigente.
                    </p>
                </div>
                <div class="col-md-4 text-md-end">
                    <span class="badge bg-dark text-white p-2 fs-7 font-heading">
                        SOPORTE: 000 000 0000
                    </span>
                </div>
            </div>
        </div>

    </div>
</div>

<?php if ($auto_print): ?>
<script>
    window.addEventListener('DOMContentLoaded', () => {
        setTimeout(() => {
            window.print();
        }, 500);
    });
</script>
<?php endif; ?>

<script>
function descargarFacturaPDF() {
    const element = document.querySelector('.invoice-card');
    const opt = {
        margin:       [8, 8, 8, 8],
        filename:     'factura_<?= htmlspecialchars($pedido['numero_pedido']) ?>.pdf',
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true, logging: false },
        jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
    };
    html2pdf().set(opt).from(element).save();
}
</script>
</body>
</html>
