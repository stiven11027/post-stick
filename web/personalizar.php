<?php
// personalizar.php - Interactive Product Customizer Engine
require_once __DIR__ . '/config/db.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 1;

// Fetch product details
try {
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id = ? AND activo = 1 AND (es_edicion_limitada = 0 OR (CURRENT_DATE >= disponible_desde AND (disponible_hasta IS NULL OR CURRENT_DATE <= disponible_hasta)))");
    $stmt->execute([$id]);
    $producto = $stmt->fetch();

    if (!$producto) {
        header("Location: productos.php");
        exit;
    }
} catch (Exception $e) {
    header("Location: productos.php");
    exit;
}
$agotado = (int)($producto['stock_actual'] ?? 0) <= 0;

// Fetch active Sauces, Classic Toppings, Special Toppings, and Additions
try {
    $variant_stmt = $pdo->prepare("SELECT * FROM producto_variantes WHERE producto_id = ? AND activo = 1 ORDER BY id");
    $variant_stmt->execute([$id]);
    $variantes = $variant_stmt->fetchAll();
    $salsas = $pdo->query("SELECT * FROM salsas WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();
    $toppings_clasicos = $pdo->query("SELECT * FROM toppings WHERE tipo = 'clasico' AND activo = 1 ORDER BY nombre ASC")->fetchAll();
    $toppings_especiales = $pdo->query("SELECT * FROM toppings WHERE tipo = 'especial' AND activo = 1 ORDER BY nombre ASC")->fetchAll();
    $adiciones = $pdo->query("SELECT * FROM adiciones WHERE activo = 1 ORDER BY id ASC")->fetchAll();
} catch (Exception $e) {
    $salsas = [];
    $toppings_clasicos = [];
    $toppings_especiales = [];
    $adiciones = [];
}

// Handle Form Submission (Add to Cart)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_to_cart') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Tu sesión de formulario ha expirado. Por favor intenta agregar el producto de nuevo.';
    } else {
        $cantidad = isset($_POST['cantidad']) ? min(20, max(1, (int)$_POST['cantidad'])) : 1;
    $selected_salsas = array_map('intval', is_array($_POST['salsas'] ?? null) ? $_POST['salsas'] : []);
    $selected_clasicos = array_map('intval', is_array($_POST['toppings_clasicos'] ?? null) ? $_POST['toppings_clasicos'] : []);
    $selected_especiales = array_map('intval', is_array($_POST['toppings_especiales'] ?? null) ? $_POST['toppings_especiales'] : []);
    $selected_adiciones = array_map('intval', is_array($_POST['adiciones'] ?? null) ? $_POST['adiciones'] : []);
    $variante_id = (int)($_POST['variante_id'] ?? 0);
    $variante = null;
    if ($variante_id > 0) {
        $variant_stmt = $pdo->prepare("SELECT * FROM producto_variantes WHERE id = ? AND producto_id = ? AND activo = 1");
        $variant_stmt->execute([$variante_id, $producto['id']]);
        $variante = $variant_stmt->fetch();
        if (!$variante) $variante_id = 0;
    }

    // Backend Enforcement of Limits
    if (count($selected_clasicos) > $producto['max_toppings_clasicos']) {
        $selected_clasicos = array_slice($selected_clasicos, 0, $producto['max_toppings_clasicos']);
    }
    if (count($selected_especiales) > $producto['max_toppings_especiales']) {
        $selected_especiales = array_slice($selected_especiales, 0, $producto['max_toppings_especiales']);
    }
    if (count($selected_salsas) > $producto['max_salsas']) {
        $selected_salsas = array_slice($selected_salsas, 0, $producto['max_salsas']);
    }

    try {
        $pdo->beginTransaction();

        // Calculate additions cost
        $costo_adiciones = 0;
        $adiciones_procesadas = [];

        foreach ($selected_adiciones as $adic_id) {
            $stmt_ad = $pdo->prepare("SELECT * FROM adiciones WHERE id = ?");
            $stmt_ad->execute([$adic_id]);
            $ad_row = $stmt_ad->fetch();
            if ($ad_row) {
                $costo_adiciones += (float)$ad_row['precio'];
                $adiciones_procesadas[] = [
                    'id' => $ad_row['id'],
                    'precio' => $ad_row['precio']
                ];
            }
        }

        $precio_unitario = (float)$producto['precio_base'] + (float)($variante['precio_adicional'] ?? 0) + $costo_adiciones;
        $subtotal = $precio_unitario * $cantidad;

        // Get or Create Cart Session (PostgreSQL and concurrency safe)
        $session_id = $_SESSION['cart_session_id'];
        $user_id = $_SESSION['usuario_id'] ?? null;

        if ($user_id) {
            $stmt_c = $pdo->prepare("SELECT id FROM carrito WHERE usuario_id = ? FOR UPDATE");
            $stmt_c->execute([$user_id]);
            $carrito = $stmt_c->fetch();
            if ($carrito) {
                $carrito_id = (int)$carrito['id'];
                $pdo->prepare("UPDATE carrito SET fecha_actualizacion = NOW(), session_id = ? WHERE id = ?")->execute([$session_id, $carrito_id]);
            } else {
                $stmt_s = $pdo->prepare("SELECT id FROM carrito WHERE session_id = ? FOR UPDATE");
                $stmt_s->execute([$session_id]);
                $guest_cart = $stmt_s->fetch();
                if ($guest_cart) {
                    $carrito_id = (int)$guest_cart['id'];
                    $pdo->prepare("UPDATE carrito SET usuario_id = ?, fecha_actualizacion = NOW() WHERE id = ?")->execute([$user_id, $carrito_id]);
                } else {
                    $stmt_ins = $pdo->prepare("INSERT INTO carrito (usuario_id, session_id, fecha_actualizacion) VALUES (?, ?, NOW()) RETURNING id");
                    $stmt_ins->execute([$user_id, $session_id]);
                    $carrito_id = (int)$stmt_ins->fetchColumn();
                }
            }
        } else {
            $stmt_c = $pdo->prepare("SELECT id FROM carrito WHERE session_id = ? FOR UPDATE");
            $stmt_c->execute([$session_id]);
            $carrito = $stmt_c->fetch();
            if ($carrito) {
                $carrito_id = (int)$carrito['id'];
                $pdo->prepare("UPDATE carrito SET fecha_actualizacion = NOW() WHERE id = ?")->execute([$carrito_id]);
            } else {
                $stmt_ins = $pdo->prepare("INSERT INTO carrito (usuario_id, session_id, fecha_actualizacion) VALUES (NULL, ?, NOW()) RETURNING id");
                $stmt_ins->execute([$session_id]);
                $carrito_id = (int)$stmt_ins->fetchColumn();
            }
        }

        // Insert into carrito_detalle
        $stmt_cd = $pdo->prepare("INSERT INTO carrito_detalle (carrito_id, producto_id, variante_id, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
        $stmt_cd->execute([$carrito_id, $producto['id'], $variante_id ?: null, $cantidad, $precio_unitario, $subtotal]);
        $detalle_id = (int)$stmt_cd->fetchColumn();

        // Insert selected salsas
        foreach ($selected_salsas as $salsa_id) {
            $stmt_cs = $pdo->prepare("INSERT INTO carrito_salsas (detalle_id, salsa_id) VALUES (?, ?)");
            $stmt_cs->execute([$detalle_id, $salsa_id]);
        }

        // Insert selected toppings
        foreach (array_merge($selected_clasicos, $selected_especiales) as $top_id) {
            $stmt_ct = $pdo->prepare("INSERT INTO carrito_toppings (detalle_id, topping_id) VALUES (?, ?)");
            $stmt_ct->execute([$detalle_id, $top_id]);
        }

        // Insert selected adiciones
        foreach ($adiciones_procesadas as $ad_item) {
            $stmt_ca = $pdo->prepare("INSERT INTO carrito_adiciones (detalle_id, adicion_id, cantidad, precio_unitario) VALUES (?, ?, 1, ?)");
            $stmt_ca->execute([$detalle_id, $ad_item['id'], $ad_item['precio']]);
        }

        $pdo->commit();

        header("Location: carrito.php");
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error add_to_cart: " . $e->getMessage());
        $error = "No se pudo agregar el producto al carrito. Por favor intenta de nuevo.";
    }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row g-4">
        <!-- LEFT COLUMN: PERSONALIZER FORM -->
        <div class="col-lg-8">
            <div class="personalizer-card">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <img src="<?= htmlspecialchars(imagen_url_publica($producto['imagen'])) ?>" alt="<?= htmlspecialchars($producto['nombre']) ?>" class="rounded-4" style="width: 90px; height: 90px; object-fit: cover;">
                    <div>
                        <h1 class="display-6 font-heading mb-1">Personaliza tu Post Stick ❤️</h1>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-danger rounded-pill fs-6"><?= htmlspecialchars($producto['tamano']) ?></span>
                            <h4 class="mb-0 text-danger font-heading"><?= htmlspecialchars($producto['nombre']) ?></h4>
                        </div>
                    </div>
                </div>

                <form id="personalizer-form" method="POST" action="personalizar.php?id=<?= $producto['id'] ?>"
                      data-base-price="<?= $producto['precio_base'] ?>"
                      data-max-salsas="<?= $producto['max_salsas'] ?>"
                      data-max-clasicos="<?= $producto['max_toppings_clasicos'] ?>"
                      data-max-especiales="<?= $producto['max_toppings_especiales'] ?>">
                    
                    <input type="hidden" name="action" value="add_to_cart">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" id="hidden-total-price" name="total_price" value="<?= $producto['precio_base'] ?>">
                    <?php if (!empty($variantes)): ?>
                        <div class="mb-4">
                            <label class="form-label font-heading">Presentación</label>
                            <select name="variante_id" id="product-variant" class="form-select rounded-3" data-base-price="<?= $producto['precio_base'] ?>">
                                <option value="0" data-extra="0"><?= htmlspecialchars($producto['tamano']) ?> (base)</option>
                                <?php foreach ($variantes as $variante): ?><option value="<?= $variante['id'] ?>" data-extra="<?= $variante['precio_adicional'] ?>"><?= htmlspecialchars($variante['nombre']) ?> (+<?= formato_cop($variante['precio_adicional']) ?>)</option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <!-- SECCIÓN 1: SALSAS -->
                    <?php if ($producto['max_salsas'] > 0): ?>
                        <div class="mb-5">
                            <div class="section-step-title">
                                <span><i class="fas fa-wine-bottle me-2 text-danger"></i> SECCIÓN 1: Selecciona tus salsas</span>
                                <span class="counter-pill" id="salsas-counter">0 / <?= $producto['max_salsas'] ?> seleccionados</span>
                            </div>
                            <div class="topping-grid">
                                <?php foreach ($salsas as $salsa): ?>
                                    <div class="topping-checkbox-card">
                                        <input type="checkbox" name="salsas[]" value="<?= $salsa['id'] ?>" id="salsa-<?= $salsa['id'] ?>" class="salsa-input">
                                        <label for="salsa-<?= $salsa['id'] ?>" class="topping-label">
                                            <div class="topping-icon-wrap">
                                                <span class="fs-3">🍫</span>
                                            </div>
                                            <span class="topping-name"><?= htmlspecialchars($salsa['nombre']) ?></span>
                                            <span class="topping-price-tag">Incluida</span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- SECCIÓN 2: TOPPINGS CLÁSICOS -->
                    <?php if ($producto['max_toppings_clasicos'] > 0): ?>
                        <div class="mb-5">
                            <div class="section-step-title">
                                <span><i class="fas fa-cookie me-2 text-danger"></i> SECCIÓN 2: Selecciona toppings clásicos</span>
                                <span class="counter-pill" id="clasicos-counter">0 / <?= $producto['max_toppings_clasicos'] ?> seleccionados</span>
                            </div>
                            <div class="topping-grid">
                                <?php foreach ($toppings_clasicos as $top): ?>
                                    <div class="topping-checkbox-card">
                                        <input type="checkbox" name="toppings_clasicos[]" value="<?= $top['id'] ?>" id="top-c-<?= $top['id'] ?>" class="topping-clasico-cb">
                                        <label for="top-c-<?= $top['id'] ?>" class="topping-label">
                                            <div class="topping-icon-wrap">
                                                <span class="fs-3">🍪</span>
                                            </div>
                                            <span class="topping-name"><?= htmlspecialchars($top['nombre']) ?></span>
                                            <span class="topping-price-tag">Incluido</span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- SECCIÓN 3: TOPPINGS ESPECIALES -->
                    <?php if ($producto['max_toppings_especiales'] > 0): ?>
                        <div class="mb-5">
                            <div class="section-step-title">
                                <span><i class="fas fa-candy-cane me-2 text-danger"></i> SECCIÓN 3: Selecciona toppings especiales</span>
                                <span class="counter-pill" id="especiales-counter">0 / <?= $producto['max_toppings_especiales'] ?> seleccionados</span>
                            </div>
                            <div class="topping-grid">
                                <?php foreach ($toppings_especiales as $top): ?>
                                    <div class="topping-checkbox-card">
                                        <input type="checkbox" name="toppings_especiales[]" value="<?= $top['id'] ?>" id="top-e-<?= $top['id'] ?>" class="topping-especial-cb">
                                        <label for="top-e-<?= $top['id'] ?>" class="topping-label">
                                            <div class="topping-icon-wrap">
                                                <span class="fs-3">🍬</span>
                                            </div>
                                            <span class="topping-name"><?= htmlspecialchars($top['nombre']) ?></span>
                                            <span class="topping-price-tag">Incluido</span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- SECCIÓN 4: ADICIONES EXTRA -->
                    <div class="mb-4">
                        <div class="section-step-title">
                            <span><i class="fas fa-plus-circle me-2 text-danger"></i> SECCIÓN 4: Adiciones (Opcionales)</span>
                            <span class="badge bg-secondary text-white rounded-pill">Aumenta el precio</span>
                        </div>
                        <div class="topping-grid">
                            <?php foreach ($adiciones as $ad): ?>
                                <div class="topping-checkbox-card">
                                    <input type="checkbox" name="adiciones[]" value="<?= $ad['id'] ?>" id="adic-<?= $ad['id'] ?>" class="adicion-cb" data-price="<?= $ad['precio'] ?>">
                                    <label for="adic-<?= $ad['id'] ?>" class="topping-label">
                                        <div class="topping-icon-wrap">
                                            <span class="fs-3">⭐</span>
                                        </div>
                                        <span class="topping-name"><?= htmlspecialchars($ad['nombre']) ?></span>
                                        <span class="topping-price-tag">+<?= formato_cop($ad['precio']) ?></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3 my-4">
                        <label class="font-heading fs-5 mb-0">Cantidad:</label>
                        <input type="number" name="cantidad" value="1" min="1" max="20" class="form-control rounded-pill text-center font-heading fs-5" style="width: 100px;">
                    </div>

                    <?php if ($agotado): ?><div class="alert alert-secondary rounded-3 mt-3">Este producto está agotado.</div><?php endif; ?>
                    <button type="submit" class="btn btn-poststick btn-lg w-100 py-3 mt-3" <?= $agotado ? 'disabled aria-disabled="true"' : '' ?>>
                        <i class="fas fa-shopping-cart me-2"></i> <?= $agotado ? 'AGOTADO' : 'AGREGAR AL CARRITO' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- RIGHT COLUMN: LIVE SUMMARY SIDEBAR -->
        <div class="col-lg-4">
            <div class="summary-card">
                <h3 class="summary-title">Resumen de tu producto</h3>
                
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-bold"><?= htmlspecialchars($producto['nombre']) ?> (<?= htmlspecialchars($producto['tamano']) ?>)</span>
                    <span class="fw-bold text-danger"><?= formato_cop($producto['precio_base']) ?></span>
                </div>

                <div class="small text-muted bg-light p-3 rounded-3 mb-3">
                    <i class="fas fa-info-circle text-danger me-1"></i>
                    Los toppings y salsas incluidos no generan cobro adicional. Las adiciones sí suman al valor final.
                </div>

                <hr class="my-3">

                <div class="summary-item">
                    <span>Subtotal Base:</span>
                    <strong id="display-subtotal"><?= formato_cop($producto['precio_base']) ?></strong>
                </div>
                <div class="summary-item">
                    <span>Adiciones:</span>
                    <strong id="display-adiciones">$0 COP</strong>
                </div>

                <div class="summary-total">
                    <div class="d-flex justify-content-between align-items-center">
                        <span>Total:</span>
                        <span id="display-total"><?= formato_cop($producto['precio_base']) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
