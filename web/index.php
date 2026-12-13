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
        :root { color-scheme: light; font-family: Inter, system-ui, sans-serif; background: #fffaf7; color: #252124; --page: #fffaf7; --surface: #fff; --line: #f1e4df; --muted: #75696b; --accent: #bd3b50; --footer: #ffe4df; }
        body[data-theme="dark"] { color-scheme: dark; --page: #10141f; --surface: #1b2230; --line: #344158; --muted: #b6bfd0; --accent: #9db9ff; --footer: #1b2230; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); transition: background .2s ease, color .2s ease; }
        header { display: flex; align-items: center; justify-content: space-between; padding: 24px 6vw; background: var(--surface); border-bottom: 1px solid var(--line); }
        .brand { font-size: 1.35rem; font-weight: 800; color: var(--accent); }
        nav { display: flex; align-items: center; gap: 22px; color: var(--muted); font-size: .95rem; }
        nav a { color: inherit; text-decoration: none; }
        nav a:hover { color: var(--accent); }
        .theme-toggle { border: 1px solid var(--line); border-radius: 999px; padding: 9px 12px; background: transparent; color: inherit; cursor: pointer; }
        main { max-width: 1180px; margin: 0 auto; padding: 56px 6vw 80px; }
        .hero { display: grid; grid-template-columns: 1.05fr .95fr; gap: 48px; align-items: center; margin-bottom: 64px; }
        .eyebrow { color: var(--accent); font-weight: 700; letter-spacing: .08em; text-transform: uppercase; font-size: .78rem; }
        h1 { margin: 12px 0 18px; font-size: clamp(2.5rem, 6vw, 5rem); line-height: .98; letter-spacing: -.06em; }
        .hero p { color: var(--muted); font-size: 1.08rem; line-height: 1.6; max-width: 500px; }
        .hero-art { min-height: 330px; border-radius: 28px; background: linear-gradient(135deg, #2864e6, #82a7ff); color: #fff; display: grid; place-items: center; align-content: center; gap: 10px; box-shadow: 0 20px 40px rgba(40, 100, 230, .22); }
        .hero-art strong { font-size: 4rem; line-height: .8; font-weight: 300; }
        .hero-art span { border: 1px solid rgba(255,255,255,.55); border-radius: 999px; padding: 8px 18px; letter-spacing: .16em; font-size: .8rem; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; margin-bottom: 22px; }
        h2 { margin: 0; font-size: 2rem; letter-spacing: -.04em; }
        .muted { color: var(--muted); }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .card { background: var(--surface); border: 1px solid var(--line); border-radius: 20px; overflow: hidden; box-shadow: 0 12px 30px rgba(0, 0, 0, .08); }
        .card-art { height: 150px; display: grid; place-items: center; background: linear-gradient(135deg, #dbe7ff, #eef3ff); color: #2864e6; }
        body[data-theme="dark"] .card-art { background: linear-gradient(135deg, #253453, #1b2230); color: #a9c0ff; }
        .card-art span { border: 2px solid currentColor; border-radius: 16px; padding: 18px 20px; font-weight: 800; letter-spacing: .12em; }
        .card-body { padding: 20px; }
        h3 { margin: 0 0 8px; }
        .card p { min-height: 42px; color: var(--muted); font-size: .92rem; }
        .card-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 18px; }
        .price { color: var(--accent); font-size: 1.1rem; font-weight: 800; }
        .button { display: inline-block; padding: 11px 16px; border-radius: 999px; background: #2864e6; color: #fff; text-decoration: none; font-weight: 700; font-size: .9rem; }
        footer { padding: 26px 6vw; background: var(--footer); color: var(--muted); text-align: center; }
        @media (max-width: 760px) { header { padding: 18px 5vw; } nav { display: none; } main { padding: 36px 5vw 60px; } .hero { grid-template-columns: 1fr; gap: 24px; } .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header>
        <div class="brand">Post Stick</div>
        <nav aria-label="Navegación demo"><a href="index.php">Inicio</a><a href="productos.php">Productos</a><a href="carrito.php">Carrito</a><a href="login.php">Iniciar sesión</a><button class="theme-toggle" id="themeToggle" type="button" aria-label="Activar modo oscuro" aria-pressed="false">☾</button></nav>
    </header>
    <main>
        <section class="hero">
            <div>
                <div class="eyebrow">Tienda virtual de demostración</div>
                <h1>Una muestra lista para enseñar.</h1>
                <p>Catálogo ficticio para probar la experiencia de una tienda virtual. No representa ventas reales ni contiene datos personales.</p>
                <a class="button" href="#catalogo">Ver productos</a>
            </div>
            <div class="hero-art" aria-label="Presentación visual de la tienda demo"><span>POST STICK</span><strong>+</strong><span>DEMO STORE</span></div>
        </section>
        <section id="catalogo">
            <div class="section-heading"><div><div class="eyebrow">Catálogo de prueba</div><h2>Productos demo</h2></div><span class="muted"><?= count($productos) ?> opciones ficticias</span></div>
            <div class="grid">
                <?php foreach ($productos as $producto): ?>
                    <article class="card">
                        <div class="card-art" aria-hidden="true"><span>DEMO</span></div>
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
    <script>
        const themeKey = 'poststick-theme';
        const button = document.getElementById('themeToggle');
        const applyTheme = (dark) => {
            document.body.dataset.theme = dark ? 'dark' : 'light';
            button.textContent = dark ? '☀' : '☾';
            button.setAttribute('aria-label', dark ? 'Activar modo claro' : 'Activar modo oscuro');
            button.setAttribute('aria-pressed', dark ? 'true' : 'false');
        };
        applyTheme(localStorage.getItem(themeKey) === 'dark');
        button.addEventListener('click', () => {
            const dark = document.body.dataset.theme !== 'dark';
            localStorage.setItem(themeKey, dark ? 'dark' : 'light');
            applyTheme(dark);
        });
    </script>
</body>
</html>
