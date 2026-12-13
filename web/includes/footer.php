<!-- includes/footer.php - Global Footer -->
<footer class="footer-poststick">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <h3 class="footer-title"><img src="assets/img/favicon.svg" width="24" height="24" alt="" aria-hidden="true"> <?= htmlspecialchars(get_config('nombre_tienda', 'Post Stick')) ?></h3>
                <p class="text-light opacity-75">"<?= htmlspecialchars(get_config('eslogan', 'Fresas hechas para enamorar ❤️')) ?>"</p>
                <p class="small text-light opacity-75">Disfruta de la mejor combinación de fresas frescas, crema artesanal suave, salsas deliciosas y los mejores toppings del país.</p>
                <div class="d-flex gap-3 fs-5 mt-3 text-pink">
                    <a href="#" class="text-light opacity-75"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="text-light opacity-75"><i class="fab fa-facebook"></i></a>
                    <a href="#" class="text-light opacity-75"><i class="fab fa-tiktok"></i></a>
                    <a href="#" class="text-light opacity-75"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>

            <div class="col-lg-2 col-6">
                <h5 class="text-white mb-3 font-heading">Navegación</h5>
                <a href="index.php" class="footer-link">Inicio</a>
                <a href="productos.php" class="footer-link">Productos</a>
                <a href="personalizar.php?id=1" class="footer-link">Personaliza</a>
                <a href="index.php#como-funciona" class="footer-link">¿Cómo funciona?</a>
                <a href="index.php#ubicacion" class="footer-link">Puntos Físicos</a>
            </div>

            <div class="col-lg-3 col-6">
                <h5 class="text-white mb-3 font-heading">Atención al Cliente</h5>
                <p class="footer-link mb-1"><i class="fas fa-phone-alt me-2 text-danger"></i> <?= htmlspecialchars(get_config('telefono_contacto', '000 000 0000')) ?></p>
                <p class="footer-link mb-1"><i class="fas fa-envelope me-2 text-danger"></i> <?= htmlspecialchars(get_config('email_contacto', 'demo@poststick.local')) ?></p>
                <p class="footer-link"><i class="fas fa-map-marker-alt me-2 text-danger"></i> <?= htmlspecialchars(get_config('direccion_principal', 'Fusagasugá, Cundinamarca, Colombia')) ?></p>
            </div>

            <div class="col-lg-3">
                <h5 class="text-white mb-3 font-heading">Horarios de Atención</h5>
                <p class="small text-light opacity-75 mb-2"><i class="far fa-clock me-2"></i> Lunes a Domingo: 11:00 AM - 9:00 PM</p>
                <div class="mt-3 p-3 rounded-3" style="background: rgba(255,255,255,0.08);">
                    <small class="text-white fw-bold d-block mb-1">🍓 ¿Tienes un evento especial?</small>
                    <small class="text-light opacity-75">Contáctanos para pedidos al por mayor o mesas de postres.</small>
                </div>
            </div>
        </div>

        <hr class="my-4 border-secondary opacity-50">

        <div class="row align-items-center">
            <div class="col-md-6 text-center text-md-start">
                <small class="text-light opacity-75">&copy; <?= date('Y') ?> <strong>POST STICK</strong> · Software de <strong>Stiven Cifuentes</strong>. Todos los derechos reservados.</small>
            </div>
            <div class="col-md-6 text-center text-md-end mt-2 mt-md-0">
                <small class="text-light opacity-75">Software para tiendas · <a href="privacidad.php" class="text-light">Privacidad</a> · <a href="terminos.php" class="text-light">Términos y condiciones</a> · <a href="#" id="openCookiePreferences" class="text-light">Preferencias de cookies</a></small>
            </div>
        </div>
    </div>
</footer>

<!-- Aviso de cookies y privacidad -->
<div class="modal fade" id="cookieConsentModal" tabindex="-1" aria-labelledby="cookieConsentTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title" id="cookieConsentTitle"><i class="fas fa-cookie-bite me-2"></i>Cookies y privacidad</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Usamos cookies técnicas para mantener tu sesión, el carrito y la seguridad de la tienda.</p>
                <p class="small text-muted mb-0">No usamos cookies publicitarias sin tu autorización. Consulta la <a href="privacidad.php">Política de privacidad</a> y los <a href="terminos.php">Términos y condiciones</a>.</p>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary rounded-pill" id="rejectCookies">Rechazar opcionales</button>
                <button type="button" class="btn btn-danger rounded-pill" id="acceptCookies">Aceptar</button>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap 5 Bundle JS -->
<script defer src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Main Post Stick Engine JS -->
<script defer src="assets/js/main.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const consentKey = 'pos_stic_cookie_consent';
    const modalElement = document.getElementById('cookieConsentModal');
    if (!modalElement) return;
    const cookieModal = new bootstrap.Modal(modalElement, {backdrop: 'static', keyboard: false});
    const saveConsent = (value) => {
        localStorage.setItem(consentKey, value);
        cookieModal.hide();
    };
    document.getElementById('acceptCookies')?.addEventListener('click', () => saveConsent('accepted'));
    document.getElementById('rejectCookies')?.addEventListener('click', () => saveConsent('essential_only'));
    document.getElementById('openCookiePreferences')?.addEventListener('click', (event) => {
        event.preventDefault();
        cookieModal.show();
    });
    if (!localStorage.getItem(consentKey)) cookieModal.show();
});
</script>
</body>
</html>
