<?php
require_once __DIR__ . '/config/db.php';
include __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5">
        <h1 class="font-heading text-danger mb-3">Términos y condiciones</h1>
        <p class="text-muted">Última actualización: <?= date('Y-m-d') ?></p>
        <h5 class="font-heading">1. Uso del servicio</h5>
        <p>Esta web permite consultar productos, personalizarlos, registrarse y solicitar pedidos de Post Stick. El usuario debe suministrar información verdadera, conservar sus credenciales y usar la plataforma de forma lícita.</p>
        <h5 class="font-heading">2. Productos, precios y disponibilidad</h5>
        <p>Los precios se muestran en pesos colombianos e incluyen los valores informados en el pedido. La disponibilidad, ingredientes, personalizaciones y tiempos pueden cambiar. Si un producto no está disponible, podremos contactar al cliente para proponer un reemplazo o cancelar la parte afectada.</p>
        <h5 class="font-heading">3. Pedidos y entrega</h5>
        <p>El pedido se registra cuando la plataforma muestra su confirmación. El cliente debe revisar productos, personalización, dirección, punto de recogida, teléfono y total. Para domicilio se aplicará el costo mostrado; para recogida aplican el punto y horario seleccionados.</p>
        <h5 class="font-heading">4. Pago y cancelación</h5>
        <p>El método de pago se registra según las opciones disponibles. Las devoluciones, cambios o reversión de pagos se gestionarán cuando sean aplicables por la ley y por el método de pago utilizado.</p>
        <h5 class="font-heading">5. Reclamos y atención</h5>
        <p>Para reportar un error, producto faltante, inconveniente de entrega o cobro, conserva el número de pedido y escríbenos a <a href="mailto:<?= htmlspecialchars(get_config('email_contacto', 'demo@poststick.local')) ?>"><?= htmlspecialchars(get_config('email_contacto', 'demo@poststick.local')) ?></a> o al teléfono <?= htmlspecialchars(get_config('telefono_contacto', '000 000 0000')) ?>.</p>
        <h5 class="font-heading">6. Propiedad intelectual y cambios</h5>
        <p>El software, textos, marcas, imágenes y diseño pertenecen a sus respectivos titulares. Podemos actualizar estos términos para reflejar cambios del servicio o de la normativa; la versión vigente estará publicada en esta página.</p>
        <p class="small text-muted mb-0">Este texto es una base informativa para Colombia y debe ser revisado por un abogado y completado con la identificación legal del comercio.</p>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
