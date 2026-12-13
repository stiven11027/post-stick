<?php
// index.php - Main Homepage
require_once __DIR__ . '/config/db.php';
include __DIR__ . '/includes/header.php';

// Fetch active products from DB
try {
    $stmt = $pdo->query("SELECT * FROM productos WHERE activo = 1 AND (es_edicion_limitada = 0 OR (CURRENT_DATE >= disponible_desde AND (disponible_hasta IS NULL OR CURRENT_DATE <= disponible_hasta))) ORDER BY id ASC");
    $productos = $stmt->fetchAll();
} catch (Exception $e) {
    $productos = [];
}
?>

<!-- HERO SECTION -->
<section class="hero-section">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6 text-center text-lg-start">
                <span class="badge bg-danger-subtle text-danger fs-6 px-3 py-2 rounded-pill mb-3 font-heading">
                    🍓 ¡El postre más irresistible de Colombia!
                </span>
                <h1 class="hero-title">Fresas hechas para enamorar ❤️</h1>
                <p class="hero-subtitle">
                    Elige tu Post Stick, personalízala con tus toppings y salsas favoritas y disfruta de una experiencia cremosa e inolvidable.
                </p>
                <div class="d-flex flex-wrap justify-content-center justify-content-lg-start gap-3">
                    <a href="productos.php" class="btn btn-poststick">COMPRAR AHORA</a>
                    <a href="personalizar.php?id=1" class="btn btn-poststick-outline">PERSONALIZAR</a>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="hero-img-container">
                    <div class="hero-img-bg-circle"></div>
                    <img src="<?= htmlspecialchars(imagen_url_publica('assets/img/hero_fresas_crema.jpg')) ?>" alt="Fresas con crema Post Stick" class="img-fluid rounded-4 hero-img" width="720" height="720" fetchpriority="high" decoding="async">
                </div>
            </div>
        </div>
    </div>
</section>

<!-- PRODUCTS CATALOG PREVIEW -->
<section class="py-5" id="productos">
    <div class="container py-4">
        <div class="text-center mb-5">
            <span class="text-danger fw-bold text-uppercase tracking-wider">Menú Oficial</span>
            <h2 class="display-5 font-heading">Nuestras Deliciosas Opçiones</h2>
            <p class="text-muted">Todas nuestras preparaciones incluyen crema artesanal suave y fresas frescas de la mejor calidad</p>
        </div>

        <div class="row g-4">
            <?php foreach ($productos as $p): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="product-card">
                        <div class="product-card-img-wrap">
                            <span class="product-badge-size"><?= htmlspecialchars($p['tamano']) ?></span>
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
                                <a href="personalizar.php?id=<?= $p['id'] ?>" class="btn btn-poststick-outline flex-grow-1 text-center py-2">
                                    <i class="fas fa-magic me-1"></i> Personalizar
                                </a>
                                <a href="personalizar.php?id=<?= $p['id'] ?>" class="btn btn-poststick px-3 py-2" title="Agregar al Carrito">
                                    <i class="fas fa-cart-plus"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- HOW IT WORKS SECTION -->
<section class="py-5 bg-white" id="como-funciona">
    <div class="container py-4">
        <div class="text-center mb-5">
            <span class="text-danger fw-bold text-uppercase">Fácil y Rápido</span>
            <h2 class="display-5 font-heading">¿Cómo Funciona?</h2>
            <p class="text-muted">Disfruta tu Post Stick en 3 sencillos pasos</p>
        </div>

        <div class="row g-4 text-center">
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border border-light">
                    <div class="display-3 mb-3">🍓</div>
                    <h4 class="font-heading">1. Elige tu copa</h4>
                    <p class="text-muted mb-0">Selecciona tu tamaño favorito: Post Mini, Medium, Super, Big Post o Mango Cream.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border border-light">
                    <div class="display-3 mb-3">🍪</div>
                    <h4 class="font-heading">2. Personalízala</h4>
                    <p class="text-muted mb-0">Escoge tus salsas, toppings clásicos y especiales incluidos, o agrega adiciones extra.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-4 rounded-4 bg-light h-100 border border-light">
                    <div class="display-3 mb-3">🏠📍</div>
                    <h4 class="font-heading">3. Recibe o Recoge</h4>
                    <p class="text-muted mb-0">Pide a domicilio directo a tu puerta o selecciona tu punto físico para recoger a tu hora.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- LOCATION / PICKUP POINTS SECTION -->
<section class="py-5" id="ubicacion">
    <div class="container py-4">
        <div class="text-center mb-5">
            <span class="text-danger fw-bold text-uppercase">Nuestras Sedes</span>
            <h2 class="display-5 font-heading">Puntos Físicos de Recogida</h2>
            <p class="text-muted">Compra online y recoge sin filas en tu horario preferido</p>
        </div>

        <?php
        try {
            $puntos = $pdo->query("SELECT * FROM puntos_recogida WHERE activo = 1")->fetchAll();
        } catch (Exception $e) {
            $puntos = [];
        }
        ?>

        <div class="row g-4 justify-content-center">
            <?php foreach ($puntos as $punto): ?>
                <div class="col-md-6 col-lg-5">
                    <div class="card h-100 border-0 shadow-sm rounded-4 p-4">
                        <div class="d-flex align-items-start gap-3">
                            <div class="bg-danger text-white rounded-circle p-3 fs-4">
                                <i class="fas fa-store"></i>
                            </div>
                            <div>
                                <h4 class="font-heading mb-2"><?= htmlspecialchars($punto['nombre']) ?></h4>
                                <p class="text-muted mb-2"><i class="fas fa-map-marker-alt text-danger me-2"></i> <?= htmlspecialchars($punto['direccion']) ?></p>
                                <p class="text-muted mb-2"><i class="fas fa-phone text-danger me-2"></i> <?= htmlspecialchars($punto['telefono']) ?></p>
                                <p class="small text-muted mb-0"><i class="far fa-clock text-danger me-2"></i> <?= htmlspecialchars($punto['horario_atencion']) ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CONTACT SECTION -->
<section class="py-5 bg-white" id="contacto">
    <div class="container py-4">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <span class="text-danger fw-bold text-uppercase">Hablemos</span>
                <h2 class="display-5 font-heading mb-3">¿Tienes alguna duda o quieres hacer un pedido especial?</h2>
                <p class="text-muted mb-4">Estamos aquí para hacer tu experiencia dulcemente inolvidable. Escríbenos directamente o visítanos.</p>
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="bg-danger-subtle text-danger p-3 rounded-circle fs-4">
                        <i class="fab fa-whatsapp"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold">WhatsApp de Pedidos</h6>
                        <span class="text-muted">000 000 0000</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow rounded-4 p-4">
                    <form action="#" method="POST" onsubmit="event.preventDefault(); showToast('¡Gracias por contactarnos! Te responderemos pronto.');">
                        <div class="mb-3">
                            <label class="form-label font-heading">Nombre completo</label>
                            <input type="text" class="form-control rounded-3" placeholder="Tu nombre" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-heading">Teléfono / WhatsApp</label>
                            <input type="tel" class="form-control rounded-3" placeholder="Tu número de contacto" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label font-heading">Mensaje</label>
                            <textarea class="form-control rounded-3" rows="4" placeholder="¿En qué te podemos ayudar?" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-poststick w-100">ENVIAR MENSAJE</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
