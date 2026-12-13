<?php
// checkout.php - Order Checkout & Delivery Method Selection
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/resend_mailer.php';
require_once __DIR__ . '/includes/pedido_flujo.php';
require_once __DIR__ . '/includes/horarios_recogida.php';

if (!esta_autenticado()) {
    $_SESSION['redirect_after_login'] = 'checkout.php';
    header('Location: login.php?redirect=checkout');
    exit;
}

$session_id = $_SESSION['cart_session_id'];
$user_id = $_SESSION['usuario_id'] ?? null;

// Fetch Cart Items
try {
    if ($user_id) {
        $stmt = $pdo->prepare("SELECT c.id as carrito_id, cd.*, p.nombre as producto_nombre, p.tamano, v.nombre as variante_nombre FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id JOIN productos p ON cd.producto_id = p.id LEFT JOIN producto_variantes v ON cd.variante_id = v.id WHERE c.usuario_id = ?");
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->prepare("SELECT c.id as carrito_id, cd.*, p.nombre as producto_nombre, p.tamano, v.nombre as variante_nombre FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id JOIN productos p ON cd.producto_id = p.id LEFT JOIN producto_variantes v ON cd.variante_id = v.id WHERE c.session_id = ?");
        $stmt->execute([$session_id]);
    }
    $cart_items = $stmt->fetchAll();
} catch (Exception $e) {
    $cart_items = [];
}

if (empty($cart_items)) {
    header("Location: carrito.php");
    exit;
}

// Calculate Subtotal
$subtotal_cart = 0;
foreach ($cart_items as $ci) {
    $subtotal_cart += (float)$ci['subtotal'];
}
$costo_envio = (float)get_config('costo_envio', 5000);

// Fetch Pickup Locations & Horarios
try {
    $puntos = $pdo->query("SELECT p.*, s.nombre AS sucursal_nombre FROM puntos_recogida p JOIN sucursales s ON s.id = p.sucursal_id WHERE p.activo = 1 AND s.activo = 1 ORDER BY p.nombre ASC")->fetchAll();
    $horarios = horarios_activos_por_punto($pdo);
} catch (Exception $e) {
    $puntos = [];
    $horarios = [];
}

// Helper para convertir hora ("01:00 PM" o "13:00") a timestamp del dia dado
function parse_slot_timestamp(string $fecha, string $hora_str): ?int {
    $hora_str = trim($hora_str);
    if (preg_match('/^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i', $hora_str, $m)) {
        $h = (int)$m[1];
        $min = (int)$m[2];
        $meridiano = strtoupper($m[3] ?? '');
        if ($meridiano === 'PM' && $h < 12) $h += 12;
        if ($meridiano === 'AM' && $h === 12) $h = 0;
        return strtotime(sprintf('%s %02d:%02d:00', $fecha, $h, $min));
    }
    $ts = strtotime("$fecha $hora_str");
    return ($ts !== false) ? $ts : null;
}

// Determinar si hoy todavia tiene turnos de recogida disponibles en algun punto
$hoy_ymd = date('Y-m-d');
$now_ts = time();
$hay_turnos_hoy = false;
foreach ($horarios as $h) {
    $slot_ts = parse_slot_timestamp($hoy_ymd, $h['hora']);
    if ($slot_ts && $slot_ts >= ($now_ts + 15 * 60)) {
        $hay_turnos_hoy = true;
        break;
    }
}
$fecha_minima_recogida = $hay_turnos_hoy ? $hoy_ymd : date('Y-m-d', strtotime('+1 day'));
$fecha_defecto_recogida = $fecha_minima_recogida;

// Fetch Logged-in User Data if available
$user_data = ['nombre' => '', 'email' => '', 'telefono' => '', 'direccion' => ''];
if ($user_id) {
    $stmt_u = $pdo->prepare("SELECT nombre, email, telefono, direccion FROM usuarios WHERE id = ?");
    $stmt_u->execute([$user_id]);
    $u_res = $stmt_u->fetch();
    if ($u_res) $user_data = array_merge($user_data, $u_res);
}

// Ensure order submission token exists
if (empty($_SESSION['checkout_order_token'])) {
    $_SESSION['checkout_order_token'] = bin2hex(random_bytes(16));
}

// Process Order Placement
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'place_order') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Tu sesión de formulario ha expirado. Por favor intenta realizar tu pedido de nuevo.';
    } else {
        // Verify Single-Use Order Token (Anti Double-Submit Fix #6)
    $submitted_order_token = $_POST['order_token'] ?? '';
    $sess_order_token = $_SESSION['checkout_order_token'] ?? '';

    if (empty($submitted_order_token) || !hash_equals($sess_order_token, $submitted_order_token)) {
        if (!empty($_SESSION['pedidos_invitado'])) {
            $last_pedido = end($_SESSION['pedidos_invitado']);
            header("Location: pedido-confirmado.php?pedido=" . urlencode($last_pedido));
            exit;
        } else {
            $error = 'Este pedido ya fue procesado o la sesión expiró.';
        }
    }

    $nombre_cliente = limpiar($_POST['nombre_cliente'] ?? '');
    $email_cliente = limpiar($_POST['email_cliente'] ?? '');
    $telefono_cliente = limpiar($_POST['telefono_cliente'] ?? '');
    $tipo_entrega = $_POST['tipo_entrega'] ?? 'domicilio';
    $metodo_pago = $_POST['metodo_pago'] ?? 'efectivo';
    $notas = limpiar($_POST['notas'] ?? '');
    $acepta_legal = isset($_POST['acepta_legal']) && $_POST['acepta_legal'] === '1';

    if (!$acepta_legal) {
        $error = 'Debes aceptar la Política de privacidad y los Términos y condiciones.';
    } elseif (!in_array($tipo_entrega, ['domicilio', 'recogida'], true)) {
        $error = 'La modalidad de entrega no es válida.';
    } elseif (!in_array($metodo_pago, ['efectivo', 'tarjeta', 'nequi'], true)) {
        $error = 'El método de pago no es válido.';
    } elseif (empty($nombre_cliente) || empty($email_cliente) || empty($telefono_cliente)) {
        $error = 'Por favor completa los campos obligatorios del cliente.';
    } elseif (!filter_var($email_cliente, FILTER_VALIDATE_EMAIL)) {
        $error = 'Por favor ingresa un correo electrónico válido.';
    }

    $punto_recogida_id = null;
    $fecha_recogida = null;
    $hora_recogida = null;
    $direccion_entrega = null;
    $selected_branch = 1;
    $costo_envio_final = 0;

    if ($tipo_entrega === 'domicilio') {
        $direccion_entrega = limpiar($_POST['direccion_entrega'] ?? '');
        $costo_envio_final = $costo_envio;
        if (empty($direccion_entrega)) {
            $error = 'Por favor ingresa la dirección de entrega para domicilio.';
        }
    } else {
        $punto_recogida_id = (int)($_POST['punto_recogida_id'] ?? 0);
        $fecha_recogida = trim($_POST['fecha_recogida'] ?? '');
        $hora_recogida = trim($_POST['hora_recogida'] ?? '');
        $costo_envio_final = 0;

        if (!$punto_recogida_id || empty($fecha_recogida) || empty($hora_recogida)) {
            $error = 'Por favor selecciona la sede de recogida, fecha y hora.';
        } elseif ($fecha_recogida < $hoy_ymd) {
            $error = 'No puedes seleccionar una fecha de recogida en el pasado.';
        } else {
            $slot_ts = parse_slot_timestamp($fecha_recogida, $hora_recogida);
            if ($slot_ts === null) {
                $error = 'El horario de recogida seleccionado no es válido.';
            } elseif ($slot_ts < (time() + 15 * 60)) {
                $error = 'La hora de recogida seleccionada ya ha pasado o es demasiado pronto. Por favor elige un horario futuro.';
            } else {
                $point_stmt = $pdo->prepare('SELECT sucursal_id FROM puntos_recogida WHERE id = ? AND activo = 1');
                $point_stmt->execute([$punto_recogida_id]);
                $selected_branch = (int)($point_stmt->fetchColumn() ?: 0);
                if (!$selected_branch) {
                    $error = 'La sede seleccionada no está disponible.';
                } elseif (!horario_disponible_en_punto($pdo, $punto_recogida_id, $hora_recogida)) {
                    $error = 'El horario seleccionado no está disponible.';
                }
            }
        }
    }

    if (empty($nombre_cliente) || empty($email_cliente) || empty($telefono_cliente)) {
        $error = 'Por favor completa todos los datos personales.';
    }

    if (empty($error)) {
        $total_final = $subtotal_cart + $costo_envio_final;
        $numero_pedido = 'FL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

        $pdo->beginTransaction();

        try {
            // 1. Insert Pedido
            $stmt_p = $pdo->prepare("INSERT INTO pedidos (numero_pedido, usuario_id, sucursal_id, nombre_cliente, email_cliente, telefono_cliente, tipo_entrega, punto_recogida_id, fecha_recogida, hora_recogida, direccion_entrega, notas, subtotal, costo_envio, total, metodo_pago, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pendiente') RETURNING id");
            $stmt_p->execute([
                $numero_pedido,
                $user_id,
                $tipo_entrega === 'recogida' ? $selected_branch : 1,
                $nombre_cliente,
                $email_cliente,
                $telefono_cliente,
                $tipo_entrega,
                $punto_recogida_id,
                $fecha_recogida,
                $hora_recogida,
                $direccion_entrega,
                $notas,
                $subtotal_cart,
                $costo_envio_final,
                $total_final,
                $metodo_pago
            ]);
            $pedido_id = (int)$stmt_p->fetchColumn();
            registrar_historial_pedido($pdo, $pedido_id, null, 'Pendiente', null, $user_id ? (int)$user_id : null);

            // 2. Transfer Cart Items to Pedido Detalle
            foreach ($cart_items as $ci) {
                $stmt_pd = $pdo->prepare("INSERT INTO pedido_detalle (pedido_id, producto_id, variante_id, nombre_producto, tamano_producto, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
                $stmt_pd->execute([
                    $pedido_id,
                    $ci['producto_id'],
                    $ci['variante_id'] ?? null,
                    $ci['producto_nombre'],
                    $ci['variante_nombre'] ? $ci['tamano'] . ' - ' . $ci['variante_nombre'] : $ci['tamano'],
                    $ci['cantidad'],
                    $ci['precio_unitario'],
                    $ci['subtotal']
                ]);
                $pedido_detalle_id = (int)$stmt_pd->fetchColumn();

                // Transfer Salsas
                $stmt_cs = $pdo->prepare("SELECT s.id, s.nombre FROM carrito_salsas cs JOIN salsas s ON cs.salsa_id = s.id WHERE cs.detalle_id = ?");
                $stmt_cs->execute([$ci['id']]);
                foreach ($stmt_cs->fetchAll() as $s_item) {
                    $pdo->prepare("INSERT INTO pedido_salsas (detalle_id, salsa_id, nombre_salsa) VALUES (?, ?, ?)")->execute([$pedido_detalle_id, $s_item['id'], $s_item['nombre']]);
                }

                // Transfer Toppings
                $stmt_ct = $pdo->prepare("SELECT t.id, t.nombre, t.tipo FROM carrito_toppings ct JOIN toppings t ON ct.topping_id = t.id WHERE ct.detalle_id = ?");
                $stmt_ct->execute([$ci['id']]);
                foreach ($stmt_ct->fetchAll() as $t_item) {
                    $pdo->prepare("INSERT INTO pedido_toppings (detalle_id, topping_id, nombre_topping, tipo_topping) VALUES (?, ?, ?, ?)")->execute([$pedido_detalle_id, $t_item['id'], $t_item['nombre'], $t_item['tipo']]);
                }

                // Transfer Adiciones
                $stmt_ca = $pdo->prepare("SELECT a.id, a.nombre, ca.cantidad, ca.precio_unitario FROM carrito_adiciones ca JOIN adiciones a ON ca.adicion_id = a.id WHERE ca.detalle_id = ?");
                $stmt_ca->execute([$ci['id']]);
                foreach ($stmt_ca->fetchAll() as $a_item) {
                    $pdo->prepare("INSERT INTO pedido_adiciones (detalle_id, adicion_id, nombre_adicion, cantidad, precio_unitario) VALUES (?, ?, ?, ?, ?)")->execute([$pedido_detalle_id, $a_item['id'], $a_item['nombre'], $a_item['cantidad'], $a_item['precio_unitario']]);
                }
            }

            // 3. Clear Cart
            $carrito_id = $cart_items[0]['carrito_id'];
            $pdo->prepare("DELETE FROM carrito_detalle WHERE carrito_id = ?")->execute([$carrito_id]);

            $pdo->commit();
            notificar_pedido_por_email([
                'email_cliente' => $email_cliente,
                'nombre_cliente' => $nombre_cliente,
                'numero_pedido' => $numero_pedido,
            ], 'Pendiente', 'invoice');
            // Clear consumed order token only after successful commit (anti double-submit)
            unset($_SESSION['checkout_order_token']);

            // Track order number in guest session for IDOR protection
            if (!isset($_SESSION['pedidos_invitado']) || !is_array($_SESSION['pedidos_invitado'])) {
                $_SESSION['pedidos_invitado'] = [];
            }
            $_SESSION['pedidos_invitado'][] = $numero_pedido;

            header("Location: pedido-confirmado.php?pedido=" . urlencode($numero_pedido));
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error checkout: " . $e->getMessage());
            $error = 'Ocurrió un error al procesar tu pedido. Por favor intenta de nuevo.';
        }
    }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <h1 class="display-5 font-heading text-center mb-2">Finalizar compra demo</h1>
    <p class="text-center text-muted mb-5">Completa tus datos para procesar el pedido</p>

    <?php if ($error): ?>
        <div class="alert alert-danger rounded-4 shadow-sm py-3 mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="checkout.php" id="checkout-form">
        <input type="hidden" name="action" value="place_order">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="order_token" value="<?= $_SESSION['checkout_order_token'] ?>">
        <input type="hidden" id="checkout-subtotal-val" value="<?= $subtotal_cart ?>">
        <input type="hidden" id="checkout-shipping-val" value="<?= $costo_envio ?>">

        <div class="row g-4">
            <!-- LEFT: CUSTOMER DATA & DELIVERY MODE -->
            <div class="col-lg-8">
                <!-- STEP 1: PERSONAL INFORMATION -->
                <div class="card border-0 shadow-sm rounded-4 mb-4 p-4">
                    <h4 class="font-heading mb-3 text-danger"><i class="fas fa-user-circle me-2"></i> 1. Tus Datos Personales</h4>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label font-heading">Nombre Completo</label>
                            <input type="text" name="nombre_cliente" class="form-control rounded-3" value="<?= htmlspecialchars((string)$user_data['nombre'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label font-heading">Correo Electrónico</label>
                            <input type="email" name="email_cliente" class="form-control rounded-3" value="<?= htmlspecialchars((string)$user_data['email'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label font-heading">Teléfono / WhatsApp</label>
                            <input type="tel" name="telefono_cliente" class="form-control rounded-3" value="<?= htmlspecialchars((string)$user_data['telefono'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: DELIVERY TYPE SELECTION -->
                <?php $initial_tipo = isset($_GET['tipo']) ? $_GET['tipo'] : (isset($_GET['tipo_entrega']) ? $_GET['tipo_entrega'] : 'domicilio'); ?>
                <div class="card border-0 shadow-sm rounded-4 mb-4 p-4">
                    <h4 class="font-heading mb-3 text-danger"><i class="fas fa-truck me-2"></i> 2. Tipo de Entrega</h4>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="form-check form-check-inline card p-3 rounded-4 w-100 border-2">
                                <input class="form-check-input" type="radio" name="tipo_entrega" id="tipo_domicilio" value="domicilio" <?= $initial_tipo !== 'recogida' ? 'checked' : '' ?>>
                                <label class="form-check-label font-heading fs-5 ms-2" for="tipo_domicilio">
                                    🏠 DOMICILIO
                                    <span class="d-block small text-muted font-body">Recibe en la comodidad de tu hogar (+<?= formato_cop($costo_envio) ?>)</span>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-check-inline card p-3 rounded-4 w-100 border-2">
                                <input class="form-check-input" type="radio" name="tipo_entrega" id="tipo_recogida" value="recogida" <?= $initial_tipo === 'recogida' ? 'checked' : '' ?>>
                                <label class="form-check-label font-heading fs-5 ms-2" for="tipo_recogida">
                                    📍 RECOGER EN PUNTO FÍSICO
                                    <span class="d-block small text-muted font-body">Sin costo adicional (Gratis)</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- DOMICILIO DETAILS -->
                    <div id="section-domicilio">
                        <div class="mb-3">
                            <label class="form-label font-heading">Dirección de Entrega</label>
                            <input type="text" name="direccion_entrega" class="form-control rounded-3" placeholder="Ej: Carrera 15 # 85-10, Apto 302" value="<?= htmlspecialchars((string)$user_data['direccion'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <!-- RECOGIDA DETAILS -->
                    <div id="section-recogida" style="display: none;">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label font-heading">Punto de Recogida</label>
                                <select name="punto_recogida_id" id="punto_recogida_id" class="form-select rounded-3">
                                    <?php foreach ($puntos as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['nombre'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($p['sucursal_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$p['direccion'], ENT_QUOTES, 'UTF-8') ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label font-heading">Fecha</label>
                                <input type="date" name="fecha_recogida" id="fecha_recogida" class="form-control rounded-3" value="<?= $fecha_defecto_recogida ?>" min="<?= $fecha_minima_recogida ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label font-heading">Hora</label>
                                <select name="hora_recogida" id="hora_recogida" class="form-select rounded-3">
                                    <?php foreach ($horarios as $h): ?>
                                        <option value="<?= htmlspecialchars((string)$h['hora'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$h['hora'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div id="hora_aviso" class="alert alert-warning py-2 px-3 rounded-3 mt-2 small" style="display: none;"></div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label font-heading">Notas o Indicaciones del Pedido (Opcional)</label>
                        <textarea name="notas" class="form-control rounded-3" rows="2" placeholder="Instrucciones especiales para el repartidor o la preparación..."></textarea>
                    </div>
                </div>

                <!-- STEP 3: PAYMENT METHOD -->
                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <h4 class="font-heading mb-3 text-danger"><i class="fas fa-credit-card me-2"></i> 3. Método de Pago</h4>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-check card p-3 rounded-3 border">
                                <input class="form-check-input" type="radio" name="metodo_pago" id="pago_efectivo" value="efectivo" checked>
                                <label class="form-check-label font-heading ms-2" for="pago_efectivo">
                                    💵 Efectivo (Al recibir / recoger)
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check card p-3 rounded-3 border">
                                <input class="form-check-input" type="radio" name="metodo_pago" id="pago_nequi" value="nequi">
                                <label class="form-check-label font-heading ms-2" for="pago_nequi">
                                    📱 Nequi / Daviplata (Transferencia)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: ORDER SUMMARY -->
            <div class="col-lg-4">
                <div class="summary-card">
                    <h3 class="summary-title">Resumen de tu Pedido</h3>

                    <div class="summary-item">
                        <span>Subtotal:</span>
                        <strong><?= formato_cop($subtotal_cart) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Costo de Entrega:</span>
                        <strong id="display-shipping-cost"><?= formato_cop($costo_envio) ?></strong>
                    </div>

                    <div class="summary-total">
                        <div class="d-flex justify-content-between align-items-center">
                            <span>Total a Pagar:</span>
                            <span id="checkout-total-val"><?= formato_cop($subtotal_cart + $costo_envio) ?></span>
                        </div>
                    </div>

                    <div class="form-check text-start mt-4 mb-3">
                        <input class="form-check-input" type="checkbox" name="acepta_legal" value="1" id="acepta_legal" required>
                        <label class="form-check-label small" for="acepta_legal">Acepto la <a href="privacidad.php" target="_blank" rel="noopener">Política de privacidad</a> y los <a href="terminos.php" target="_blank" rel="noopener">Términos y condiciones</a>.</label>
                    </div>
                    <button type="submit" class="btn btn-poststick btn-lg w-100 py-3 mt-2">
                        CONFIRMAR PEDIDO <i class="fas fa-check-circle ms-2"></i>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
const horariosTodos = <?= json_encode($horarios) ?>;
const hoyYmd = '<?= $hoy_ymd ?>';
const serverNowTs = <?= time() ?>;
const clientLoadedAt = Date.now();

function getEstimatedServerNow() {
    const elapsedSeconds = Math.floor((Date.now() - clientLoadedAt) / 1000);
    return serverNowTs + elapsedSeconds;
}

function timestampColombia(fecha, horas, minutos) {
    const partes = fecha.split('-').map(Number);
    // Los turnos se guardan en hora local de Colombia (UTC-5), no en la zona
    // horaria del dispositivo que abre el checkout.
    return Math.floor((Date.UTC(partes[0], partes[1] - 1, partes[2], horas, minutos, 0) + (5 * 60 * 60 * 1000)) / 1000);
}

function filtrarHorariosRecogida() {
    const puntoSelect = document.getElementById('punto_recogida_id');
    const fechaInput = document.getElementById('fecha_recogida');
    const horaSelect = document.getElementById('hora_recogida');
    const horaAviso = document.getElementById('hora_aviso');
    if (!puntoSelect || !fechaInput || !horaSelect) return;

    const puntoId = parseInt(puntoSelect.value) || 0;
    const fechaVal = fechaInput.value;
    const esHoy = (fechaVal === hoyYmd);
    const nowWithBuffer = getEstimatedServerNow() + (15 * 60);

    const valorPrevio = horaSelect.value;
    horaSelect.innerHTML = '';
    let opcionesValidas = 0;

    horariosTodos.forEach(h => {
        if (parseInt(h.punto_id) === puntoId) {
            let permitir = true;
            if (esHoy) {
                const partes = h.hora.match(/^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i);
                if (partes) {
                    let horas = parseInt(partes[1], 10);
                    const minutos = parseInt(partes[2], 10);
                    const meridiano = partes[3] ? partes[3].toUpperCase() : '';
                    if (meridiano === 'PM' && horas < 12) horas += 12;
                    if (meridiano === 'AM' && horas === 12) horas = 0;

                    const slotTs = timestampColombia(fechaVal, horas, minutos);
                    if (slotTs < nowWithBuffer) {
                        permitir = false;
                    }
                }
            }

            if (permitir) {
                const opt = document.createElement('option');
                opt.value = h.hora;
                opt.textContent = h.hora;
                if (h.hora === valorPrevio) {
                    opt.selected = true;
                }
                horaSelect.appendChild(opt);
                opcionesValidas++;
            }
        }
    });

    if (opcionesValidas === 0) {
        const opt = document.createElement('option');
        opt.value = '';
        const fechaLegible = fechaVal
            ? new Intl.DateTimeFormat('es-CO', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${fechaVal}T12:00:00`))
            : 'la fecha seleccionada';
        opt.textContent = `Sin turnos para ${fechaLegible}`;
        horaSelect.appendChild(opt);
        if (horaAviso) {
            horaAviso.style.display = 'block';
            horaAviso.innerHTML = `⚠️ <strong>No hay turnos disponibles para ${fechaLegible}</strong> en este punto de recogida. Por favor selecciona otra fecha.`;
        }
    } else {
        if (horaAviso) {
            horaAviso.style.display = 'none';
            horaAviso.innerHTML = '';
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const puntoSelect = document.getElementById('punto_recogida_id');
    const fechaInput = document.getElementById('fecha_recogida');
    if (puntoSelect) puntoSelect.addEventListener('change', filtrarHorariosRecogida);
    if (fechaInput) fechaInput.addEventListener('change', filtrarHorariosRecogida);
    filtrarHorariosRecogida();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
