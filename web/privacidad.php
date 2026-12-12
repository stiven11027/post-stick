<?php
require_once __DIR__ . '/config/db.php';
include __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5">
        <h1 class="font-heading text-danger mb-3">Política de privacidad y tratamiento de datos</h1>
        <p class="text-muted">Última actualización: <?= date('Y-m-d') ?></p>
        <h5 class="font-heading">1. Responsable</h5>
        <p>El responsable del tratamiento es <strong><?= htmlspecialchars(get_config('nombre_tienda', 'Post Stick')) ?></strong>, con operación en Fusagasugá, Cundinamarca. Para solicitudes sobre datos personales puedes escribir a <a href="mailto:<?= htmlspecialchars(get_config('email_contacto', 'demo@poststick.local')) ?>"><?= htmlspecialchars(get_config('email_contacto', 'demo@poststick.local')) ?></a>.</p>
        <h5 class="font-heading">2. Datos y finalidades</h5>
        <p>Tratamos nombre, correo, teléfono, dirección, información de pedidos, cuenta y fidelización para administrar cuentas, recibir y entregar pedidos, atender solicitudes, emitir comprobantes, prevenir fraude y cumplir obligaciones legales.</p>
        <h5 class="font-heading">3. Autorización y conservación</h5>
        <p>Solicitamos autorización para las finalidades que la requieren. Conservamos la información durante el tiempo necesario para la relación comercial, la atención de reclamos y las obligaciones legales.</p>
        <h5 class="font-heading">4. Derechos y solicitudes</h5>
        <p>Como titular puedes conocer, actualizar, rectificar y solicitar la supresión de tus datos, revocar autorizaciones cuando proceda y presentar consultas o reclamos al correo indicado.</p>
        <h5 class="font-heading">5. Encargados y seguridad</h5>
        <p>Podemos usar proveedores tecnológicos para alojamiento, autenticación, comunicaciones y procesamiento de pedidos. Compartimos solo la información necesaria y aplicamos controles técnicos y organizativos razonables.</p>
        <h5 class="font-heading">6. Cookies</h5>
        <p>Usamos cookies y almacenamiento local esenciales para sesión, carrito, consentimiento y seguridad. Las cookies opcionales solo se activan según la elección del usuario.</p>
        <p class="small text-muted mb-0">Este documento es una base informativa para Colombia y debe ser revisado por un abogado y completado con la identificación legal y canales oficiales del comercio.</p>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
