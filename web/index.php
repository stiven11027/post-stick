<?php
require_once __DIR__ . '/config/db.php';

$productos = $pdo->query("SELECT id, nombre, tamano, descripcion, precio_base, imagen FROM productos WHERE activo = 1 ORDER BY id")->fetchAll();
function demo_price(float|string $price): string {
    return '$' . number_format((float)$price, 0, ',', '.');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Post Stick · Tienda demo</title>
    <style>
        :root { color-scheme: light; font-family: Inter, system-ui, sans-serif; background: #fffaf7; color: #252124; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fffaf7; }
        header { display: flex; align-items: center; justify-content: space-between; padding: 24px 6vw; background: #fff; border-bottom: 1px solid #f1e4df; }
        .brand { font-size: 1.35rem; font-weight: 800; color: #bd3b50; }
        nav { display: flex; gap: 22px; color: #63585a; font-size: .95rem; }
        main { max-width: 1180px; margin: 0 auto; padding: 56px 6vw 80px; }
        .hero { display: grid; grid-template-columns: 1.05fr .95fr; gap: 48px; align-items: center; margin-bottom: 64px; }
        .eyebrow { color: #bd3b50; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; font-size: .78rem; }
        h1 { margin: 12px 0 18px; font-size: clamp(2.5rem, 6vw, 5rem); line-height: .98; letter-spacing: -.06em; }
        .hero p { color: #75696b; font-size: 1.08rem; line-height: 1.6; max-width: 500px; }
        .hero img { width: 100%; max-height: 420px; object-fit: cover; border-radius: 28px; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; margin-bottom: 22px; }
        h2 { margin: 0; font-size: 2rem; letter-spacing: -.04em; }
        .muted { color: #75696b; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .card { background: #fff; border: 1px solid #f1e4df; border-radius: 20px; overflow: hidden; box-shadow: 0 12px 30px rgba(92, 46, 47, .06); }
        .card img { width: 100%; height: 210px; object-fit: cover; background: #f8ece7; }
        .card-body { padding: 20px; }
        h3 { margin: 0 0 8px; }
        .card p { min-height: 42px; color: #75696b; font-size: .92rem; }
        .card-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 18px; }
        .price { color: #bd3b50; font-size: 1.1rem; font-weight: 800; }
        .button { display: inline-block; padding: 11px 16px; border-radius: 999px; background: #2864e6; color: #fff; text-decoration: none; font-weight: 700; font-size: .9rem; }
        footer { padding: 26px 6vw; background: #ffe4df; color: #63585a; text-align: center; }
        @media (max-width: 760px) { header { padding: 18px 5vw; } nav { display: none; } main { padding: 36px 5vw 60px; } .hero { grid-template-columns: 1fr; gap: 24px; } .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header>
        <div class="brand">Post Stick</div>
        <nav aria-label="Navegación demo"><a href="index.php">Inicio</a><a href="productos.php">Productos</a><a href="carrito.php">Carrito</a><a href="login.php">Iniciar sesión</a></nav>
    </header>
    <main>
        <section class="hero">
            <div>
                <div class="eyebrow">Tienda virtual de demostración</div>
                <h1>Una muestra lista para enseñar.</h1>
                <p>Catálogo ficticio para probar la experiencia de una tienda virtual. No representa ventas reales ni contiene datos personales.</p>
                <a class="button" href="#catalogo">Ver productos</a>
            </div>
            <img src="<?= htmlspecialchars(imagen_url_publica('assets/img/hero_fresas_crema.jpg')) ?>" alt="Producto de demostración" width="720" height="520">
        </section>
        <section id="catalogo">
            <div class="section-heading"><div><div class="eyebrow">Catálogo de prueba</div><h2>Productos demo</h2></div><span class="muted"><?= count($productos) ?> opciones ficticias</span></div>
            <div class="grid">
                <?php foreach ($productos as $producto): ?>
                    <article class="card">
                        <img src="<?= htmlspecialchars(imagen_url_publica($producto['imagen'])) ?>" alt="<?= htmlspecialchars($producto['nombre']) ?>" loading="lazy" width="640" height="420">
                        <div class="card-body">
                            <h3><?= htmlspecialchars($producto['nombre']) ?></h3>
                            <span class="muted"><?= htmlspecialchars($producto['tamano']) ?></span>
                            <p><?= htmlspecialchars($producto['descripcion']) ?></p>
                            <div class="card-footer"><span class="price"><?= demo_price($producto['precio_base']) ?></span><a class="button" href="personalizar.php?id=<?= (int)$producto['id'] ?>">Comprar</a></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
    <footer id="demo">Modo demostración · contenido ficticio para presentación.</footer>
</body>
</html>
