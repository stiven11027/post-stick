<?php
// carrito.php - Shopping Cart Management Page
require_once __DIR__ . '/config/db.php';

$session_id = $_SESSION['cart_session_id'];
$user_id = $_SESSION['usuario_id'] ?? null;

$error = '';

// Handle Actions (Remove Item, Clear Cart)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Tu sesión de formulario expiró. Por favor intenta de nuevo.';
    } else {
        if ($_POST['action'] === 'remove_item') {
            $detalle_id = (int)$_POST['detalle_id'];
            if ($user_id) {
                $stmt_del = $pdo->prepare("
                    DELETE FROM carrito_detalle
                    WHERE id = ? AND carrito_id IN (SELECT id FROM carrito WHERE usuario_id = ?)
                ");
                $stmt_del->execute([$detalle_id, $user_id]);
            } else {
                $stmt_del = $pdo->prepare("
                    DELETE FROM carrito_detalle
                    WHERE id = ? AND carrito_id IN (SELECT id FROM carrito WHERE session_id = ? AND usuario_id IS NULL)
                ");
                $stmt_del->execute([$detalle_id, $session_id]);
            }
        } elseif ($_POST['action'] === 'update_quantity') {
            $detalle_id = (int)$_POST['detalle_id'];
            $nueva_cantidad = min(20, max(1, (int)$_POST['nueva_cantidad']));

            // Get unit price first to recalculate subtotal
            if ($user_id) {
                $stmt_get = $pdo->prepare("
                    SELECT cd.precio_unitario FROM carrito_detalle cd
                    JOIN carrito c ON cd.carrito_id = c.id
                    WHERE cd.id = ? AND c.usuario_id = ?
                ");
                $stmt_get->execute([$detalle_id, $user_id]);
            } else {
                $stmt_get = $pdo->prepare("
                    SELECT cd.precio_unitario FROM carrito_detalle cd
                    JOIN carrito c ON cd.carrito_id = c.id
                    WHERE cd.id = ? AND c.session_id = ? AND c.usuario_id IS NULL
                ");
                $stmt_get->execute([$detalle_id, $session_id]);
            }
            $row = $stmt_get->fetch();

            if ($row) {
                $nuevo_subtotal = (float)$row['precio_unitario'] * $nueva_cantidad;
                if ($user_id) {
                    $stmt_upd = $pdo->prepare("
                        UPDATE carrito_detalle
                        SET cantidad = ?, subtotal = ?
                        WHERE id = ? AND carrito_id IN (SELECT id FROM carrito WHERE usuario_id = ?)
                    ");
                    $stmt_upd->execute([$nueva_cantidad, $nuevo_subtotal, $detalle_id, $user_id]);
                } else {
                    $stmt_upd = $pdo->prepare("
                        UPDATE carrito_detalle
                        SET cantidad = ?, subtotal = ?
                        WHERE id = ? AND carrito_id IN (SELECT id FROM carrito WHERE session_id = ? AND usuario_id IS NULL)
                    ");
                    $stmt_upd->execute([$nueva_cantidad, $nuevo_subtotal, $detalle_id, $session_id]);
                }
            }
        } elseif ($_POST['action'] === 'clear_cart') {
            if ($user_id) {
                $stmt_clr = $pdo->prepare("DELETE FROM carrito WHERE usuario_id = ?");
                $stmt_clr->execute([$user_id]);
            } else {
                $stmt_clr = $pdo->prepare("DELETE FROM carrito WHERE session_id = ?");
                $stmt_clr->execute([$session_id]);
            }
        }
        header("Location: carrito.php");
        exit;
    }
}

// Fetch Cart Details
try {
    if ($user_id) {
        $stmt = $pdo->prepare("SELECT c.id as carrito_id, cd.*, p.nombre as producto_nombre, p.tamano, p.imagen FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id JOIN productos p ON cd.producto_id = p.id WHERE c.usuario_id = ? ORDER BY cd.id DESC");
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->prepare("SELECT c.id as carrito_id, cd.*, p.nombre as producto_nombre, p.tamano, p.imagen FROM carrito c JOIN carrito_detalle cd ON c.id = cd.carrito_id JOIN productos p ON cd.producto_id = p.id WHERE c.session_id = ? ORDER BY cd.id DESC");
        $stmt->execute([$session_id]);
    }
    $cart_items = $stmt->fetchAll();
} catch (Exception $e) {
    $cart_items = [];
}

// Calculate Cart Totals
$subtotal_cart = 0;
foreach ($cart_items as &$item) {
    // Fetch Salsas
    $stmt_s = $pdo->prepare("SELECT s.nombre FROM carrito_salsas cs JOIN salsas s ON cs.salsa_id = s.id WHERE cs.detalle_id = ?");
    $stmt_s->execute([$item['id']]);
    $item['salsas'] = $stmt_s->fetchAll(PDO::FETCH_COLUMN);

    // Fetch Toppings
    $stmt_t = $pdo->prepare("SELECT t.nombre, t.tipo FROM carrito_toppings ct JOIN toppings t ON ct.topping_id = t.id WHERE ct.detalle_id = ?");
    $stmt_t->execute([$item['id']]);
    $item['toppings'] = $stmt_t->fetchAll();

    // Fetch Adiciones
    $stmt_a = $pdo->prepare("SELECT a.nombre, ca.cantidad, ca.precio_unitario FROM carrito_adiciones ca JOIN adiciones a ON ca.adicion_id = a.id WHERE ca.detalle_id = ?");
    $stmt_a->execute([$item['id']]);
    $item['adiciones'] = $stmt_a->fetchAll();

    $subtotal_cart += (float)$item['subtotal'];
}
unset($item);

$costo_envio_default = (float)get_config('costo_envio', 5000);
$total_cart = $subtotal_cart + $costo_envio_default;

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger rounded-3 py-2 mb-4">
            <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="display-5 font-heading">Tu Carrito de Compras 🛒</h1>
        <?php if (!empty($cart_items)): ?>
            <form method="POST" action="carrito.php" onsubmit="return confirm('¿Deseas vaciar tu carrito?');">
                <input type="hidden" name="action" value="clear_cart">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <button type="submit" class="btn btn-outline-danger rounded-pill btn-sm">
                    <i class="fas fa-trash-alt me-1"></i> Vaciar Carrito
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (empty($cart_items)): ?>
        <div class="card border-0 shadow-sm rounded-4 text-center py-5">
            <div class="card-body">
                <div class="display-1 text-muted mb-3">🍓</div>
                <h3 class="font-heading mb-2">Tu carrito está vacío</h3>
                <p class="text-muted mb-4">¡Aún no has agregado ninguna copa deliciosa a tu pedido!</p>
                <a href="productos.php" class="btn btn-poststick px-4 py-2">IR AL MENÚ</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <!-- ITEMS LIST -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="ps-4">Producto</th>
                                        <th>Personalización</th>
                                        <th class="text-center">Cant.</th>
                                        <th class="text-end">Subtotal</th>
                                        <th class="text-center pe-4">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cart_items as $item): ?>
                                        <tr>
                                            <td class="ps-4" style="min-width: 180px;">
                                                <div class="d-flex align-items-center gap-3">
                                                    <img src="<?= htmlspecialchars(imagen_url_publica($item['imagen'])) ?>" class="rounded-3" style="width: 60px; height: 60px; object-fit: cover;">
                                                    <div>
                                                        <strong class="font-heading d-block fs-5"><?= htmlspecialchars($item['producto_nombre']) ?></strong>
                                                        <span class="badge bg-danger rounded-pill"><?= htmlspecialchars($item['tamano']) ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="small" style="min-width: 220px;">
                                                <?php if (!empty($item['salsas'])): ?>
                                                    <div><strong>🍫 Salsas:</strong> <?= implode(', ', array_map('htmlspecialchars', $item['salsas'])) ?></div>
                                                <?php endif; ?>

                                                <?php if (!empty($item['toppings'])): ?>
                                                    <div class="mt-1"><strong>🍪 Toppings:</strong> 
                                                        <?php 
                                                        $top_names = array_map(function($t) { return htmlspecialchars($t['nombre']); }, $item['toppings']);
                                                        echo implode(', ', $top_names);
                                                        ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if (!empty($item['adiciones'])): ?>
                                                    <div class="mt-1 text-danger fw-bold"><strong>⭐ Adiciones:</strong>
                                                        <?php
                                                        $adic_names = array_map(function($a) { return htmlspecialchars($a['nombre']) . ' (+' . formato_cop($a['precio_unitario']) . ')'; }, $item['adiciones']);
                                                        echo implode(', ', $adic_names);
                                                        ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center font-heading">
                                                <form method="POST" action="carrito.php" class="d-flex align-items-center justify-content-center gap-1">
                                                    <input type="hidden" name="action" value="update_quantity">
                                                    <input type="hidden" name="detalle_id" value="<?= $item['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                    <input type="number" name="nueva_cantidad" value="<?= $item['cantidad'] ?>" min="1" max="20" class="form-control form-control-sm rounded-3 text-center fw-bold" style="width: 65px;" onchange="this.form.submit()">
                                                </form>
                                            </td>
                                            <td class="text-end font-heading text-danger fs-5 fw-bold">
                                                <?= formato_cop($item['subtotal']) ?>
                                            </td>
                                            <td class="text-center pe-4">
                                                <form method="POST" action="carrito.php">
                                                    <input type="hidden" name="action" value="remove_item">
                                                    <input type="hidden" name="detalle_id" value="<?= $item['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-light text-danger border rounded-circle" title="Eliminar del carrito">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="mt-4 text-start">
                    <a href="productos.php" class="btn btn-poststick-outline">
                        <i class="fas fa-arrow-left me-2"></i> Seguir Comprando
                    </a>
                </div>
            </div>

            <!-- CART SUMMARY -->
            <div class="col-lg-4">
                <div class="summary-card">
                    <h3 class="summary-title">Resumen de Compra</h3>

                    <!-- TIPO DE ENTREGA SELECTOR -->
                    <div class="mb-3 p-3 bg-light rounded-3 border">
                        <label class="form-label font-heading text-danger mb-2 d-block">
                            <i class="fas fa-truck me-1"></i> Opción de Entrega:
                        </label>
                        <div class="form-check mb-2">
                            <input class="form-check-input cart-delivery-option" type="radio" name="cart_tipo_entrega" id="cart_domicilio" value="domicilio" checked>
                            <label class="form-check-label font-heading small ms-1" for="cart_domicilio">
                                🏠 Domicilio a Fusagasugá (+<?= formato_cop($costo_envio_default) ?>)
                            </label>
                        </div>
                        <div class="form-check mb-0">
                            <input class="form-check-input cart-delivery-option" type="radio" name="cart_tipo_entrega" id="cart_recogida" value="recogida">
                            <label class="form-check-label font-heading small ms-1" for="cart_recogida">
                                📍 Recoger en Punto de Venta (Gratis)
                            </label>
                        </div>
                    </div>

                    <input type="hidden" id="cart-subtotal-val" value="<?= $subtotal_cart ?>">
                    <input type="hidden" id="cart-shipping-val" value="<?= $costo_envio_default ?>">

                    <div class="summary-item">
                        <span>Subtotal Productos:</span>
                        <strong><?= formato_cop($subtotal_cart) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Costo de Entrega:</span>
                        <strong id="cart-display-shipping"><?= formato_cop($costo_envio_default) ?></strong>
                    </div>

                    <div class="summary-total">
                        <div class="d-flex justify-content-between align-items-center">
                            <span>Total Estimado:</span>
                            <span id="cart-display-total"><?= formato_cop($total_cart) ?></span>
                        </div>
                    </div>

                    <a id="btn-proceed-checkout" href="checkout.php?tipo=domicilio" class="btn btn-poststick btn-lg w-100 py-3 mt-4">
                        PROCEDER AL CHECKOUT <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
