<?php
http_response_code(404);
?>
?><!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#D90429">
    <title>Post Stick | Página no encontrada</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #fff0f3; color: #3d2314; }
        main { width: min(92vw, 620px); padding: 48px 24px; text-align: center; background: #fff; border: 1px solid #f2d5dc; border-radius: 20px; box-shadow: 0 8px 24px rgba(61,35,20,.08); }
        .brand { color: #d90429; font-size: 1.25rem; font-weight: 700; }
        .brand img { vertical-align: middle; margin-right: 8px; }
        .code { margin: 32px 0 8px; color: #d90429; font-size: clamp(4rem, 16vw, 7rem); font-weight: 800; line-height: 1; }
        h1 { margin: 0 0 12px; font-size: clamp(1.6rem, 5vw, 2.4rem); }
        p { margin: 0 auto 28px; color: #6b5a52; line-height: 1.6; }
        a { display: inline-block; margin: 4px; padding: 12px 18px; border-radius: 10px; text-decoration: none; font-weight: 700; }
        .primary { background: #d90429; color: #fff; }
        .secondary { border: 1px solid #d90429; color: #d90429; }
    </style>
</head>
<body>
<main>
    <div class="brand"><img src="assets/img/favicon.svg" width="24" height="24" alt="">Post Stick</div>
    <div class="code">404</div>
    <h1>No encontramos esta página</h1>
    <p>La dirección puede haber cambiado o ya no estar disponible.</p>
    <a class="primary" href="index.php">Volver al inicio</a>
    <a class="secondary" href="productos.php">Ver productos</a>
</main>
</body>
</html>
