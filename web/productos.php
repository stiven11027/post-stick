<?php
// productos.php - Product Catalog Page
require_once __DIR__ . '/config/db.php';
include __DIR__ . '/includes/header.php';

$search = isset($_GET['q']) ? trim($_GET['q']) : '';

try {
    if ($search !== '') {
        $stmt = $pdo->prepare("SELECT * FROM productos WHERE activo = 1 AND (es_edicion_limitada = 0 OR (CURRENT_DATE >= disponible_desde AND (disponible_hasta IS NULL OR CURRENT_DATE <= disponible_hasta))) AND (nombre LIKE ? OR descripcion LIKE ?) ORDER BY id ASC");
        $stmt->execute(['%' . $search . '%', '%' . $search . '%']);
    } else {
        $stmt = $pdo->query("SELECT * FROM productos WHERE activo = 1 AND (es_edicion_limitada = 0 OR (CURRENT_DATE >= disponible_desde AND (disponible_hasta IS NULL OR CURRENT_DATE <= disponible_hasta))) ORDER BY id ASC");
    }
    $productos = $stmt->fetchAll();
} catch (Exception $e) {
    $productos = [];
}
?>

<div class="container py-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mb-5">
        <div>
            <h1 class="display-5 font-heading">Menú de fresas</h1>
            <p class="text-muted mb-0">Elige una copa y personalízala a tu gusto</p>
        </div>
        <?php if ($search !== ''): ?>
            <div class="mt-3 mt-md-0">
                <span class="badge bg-secondary p-2">Búsqueda: "<?= htmlspecialchars($search) ?>"</span>
                <a href="productos.php" class="btn btn-sm btn-outline-danger ms-2">Ver todos</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($productos)): ?>
        <div class="text-center py-5">
            <h3 class="font-heading">No se encontraron productos</h3>
            <p class="text-muted">Intenta buscar con otros términos o explora nuestro menú completo.</p>
            <a href="productos.php" class="btn btn-poststick mt-3">VER MENÚ COMPLETO</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($productos as $p): ?>
                <?php $agotado = (int)($p['stock_actual'] ?? 0) <= 0; ?>
                <div class="col-md-6 col-lg-4">
                    <div class="product-card">
                        <div class="product-card-img-wrap">
                            <span class="product-badge-size"><?= htmlspecialchars($p['tamano']) ?></span>
                            <?php if ($agotado): ?><span class="badge bg-secondary position-absolute top-0 end-0 m-3">Agotado</span><?php endif; ?>
                            <img src="<?= htmlspecialchars(imagen_url_publica($p['imagen'])) ?>" alt="<?= htmlspecialchars($p['nombre']) ?>" class="product-card-img" loading="lazy" decoding="async" width="640" height="480">
                        </div>
                        <div class="product-card-body">
                            <h3 class="product-card-title"><?= htmlspecialchars($p['nombre']) ?></h3>
                            <div class="product-card-specs">
                                <?= htmlspecialchars($p['descripcion']) ?>
                            </div>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="product-card-price">
                                    <?= formato_cop($p['precio_base']) ?>
                                </div>
                            </div>
                            <div class="product-card-actions mt-3">
                                <a href="<?= $agotado ? '#' : 'personalizar.php?id=' . (int)$p['id'] ?>" class="btn btn-poststick-outline flex-grow-1 text-center py-2 <?= $agotado ? 'disabled' : '' ?>" aria-disabled="<?= $agotado ? 'true' : 'false' ?>">
                                    <i class="fas fa-magic me-1"></i> Personalizar
                                </a>
                                <a href="<?= $agotado ? '#' : 'personalizar.php?id=' . (int)$p['id'] ?>" class="btn btn-poststick px-3 py-2 <?= $agotado ? 'disabled' : '' ?>" aria-disabled="<?= $agotado ? 'true' : 'false' ?>" title="<?= $agotado ? 'Producto agotado' : 'Agregar al Carrito' ?>">
                                    <i class="fas fa-cart-plus"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
