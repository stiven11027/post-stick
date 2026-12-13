/* ===================================================
   POST STICK - INTERACTIVE JAVASCRIPT ENGINE
   Topping Limits, Real-time Pricing, Toast Alerts, Cart AJAX
   =================================================== */

document.addEventListener('DOMContentLoaded', function () {

    // Helper: Toast notification display
    window.showToast = function (message) {
        let existingToast = document.querySelector('.poststick-toast');
        if (existingToast) existingToast.remove();

        const toast = document.createElement('div');
        toast.className = 'poststick-toast';
        toast.innerHTML = `<span style="font-size:1.3rem;">🍓</span> <span>${message}</span>`;
        document.body.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.5s ease';
            setTimeout(() => toast.remove(), 500);
        }, 3500);
    };

    // Helper: Colombian COP Currency Formatter
    window.formatCOP = function (amount) {
        return '$' + Math.round(amount).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".") + ' COP';
    };

    // ===================================================
    // PERSONALIZER INTERACTIVE LOGIC
    // ===================================================
    const personalizerForm = document.getElementById('personalizer-form');

    if (personalizerForm) {
        let basePrice = parseFloat(personalizerForm.dataset.basePrice || 0);
        const maxSalsas = parseInt(personalizerForm.dataset.maxSalsas || 1);
        const maxClasicos = parseInt(personalizerForm.dataset.maxClasicos || 0);
        const maxEspeciales = parseInt(personalizerForm.dataset.maxEspeciales || 0);

        const clasicosCheckboxes = document.querySelectorAll('.topping-clasico-cb');
        const especialesCheckboxes = document.querySelectorAll('.topping-especial-cb');
        const salsasInputs = document.querySelectorAll('.salsa-input');
        const adicionesCheckboxes = document.querySelectorAll('.adicion-cb');

        const clasicosCounter = document.getElementById('clasicos-counter');
        const especialesCounter = document.getElementById('especiales-counter');
        const salsasCounter = document.getElementById('salsas-counter');

        const displaySubtotal = document.getElementById('display-subtotal');
        const displayAdiciones = document.getElementById('display-adiciones');
        const displayTotal = document.getElementById('display-total');
        const hiddenTotalPrice = document.getElementById('hidden-total-price');

        const qtyInput = personalizerForm.querySelector('input[name="cantidad"]');
        const variantSelect = document.getElementById('product-variant');

        // Function: Recalculate price and limits
        function updatePersonalizer() {
            const cantidad = qtyInput ? Math.min(20, Math.max(1, parseInt(qtyInput.value || 1))) : 1;

            // 1. Check Classic Topping Limits
            let selectedClasicos = document.querySelectorAll('.topping-clasico-cb:checked');
            if (clasicosCounter && maxClasicos > 0) {
                clasicosCounter.textContent = `${selectedClasicos.length} / ${maxClasicos} seleccionados`;
            }

            // 2. Check Special Topping Limits
            let selectedEspeciales = document.querySelectorAll('.topping-especial-cb:checked');
            if (especialesCounter && maxEspeciales > 0) {
                especialesCounter.textContent = `${selectedEspeciales.length} / ${maxEspeciales} seleccionados`;
            }

            // 3. Check Sauces Limits
            let selectedSalsas = document.querySelectorAll('.salsa-input:checked');
            if (salsasCounter && maxSalsas > 0) {
                salsasCounter.textContent = `${selectedSalsas.length} / ${maxSalsas} seleccionados`;
            }

            // 4. Calculate Additions Total
            let additionsTotal = 0;
            adicionesCheckboxes.forEach(cb => {
                if (cb.checked) {
                    const price = parseFloat(cb.dataset.price || 0);
                    additionsTotal += price;
                }
            });

            // 5. Update display totals multiplied by quantity
            const unitPrice = basePrice + additionsTotal;
            const grandTotal = unitPrice * cantidad;

            if (displaySubtotal) displaySubtotal.textContent = formatCOP(basePrice * cantidad);
            if (displayAdiciones) displayAdiciones.textContent = formatCOP(additionsTotal * cantidad);
            if (displayTotal) displayTotal.textContent = formatCOP(grandTotal);
            if (hiddenTotalPrice) hiddenTotalPrice.value = grandTotal;
        }

        // Event listener: Quantity input
        if (qtyInput) {
            qtyInput.addEventListener('input', updatePersonalizer);
            qtyInput.addEventListener('change', updatePersonalizer);
        }

        if (variantSelect) {
            variantSelect.addEventListener('change', function () {
                basePrice = parseFloat(variantSelect.dataset.basePrice || 0) + parseFloat(variantSelect.selectedOptions[0]?.dataset.extra || 0);
                updatePersonalizer();
            });
        }

        // Event listener: Classic toppings enforcement
        clasicosCheckboxes.forEach(cb => {
            cb.addEventListener('change', function () {
                const checked = document.querySelectorAll('.topping-clasico-cb:checked');
                if (maxClasicos > 0 && checked.length > maxClasicos) {
                    this.checked = false;
                    showToast("Has alcanzado el límite de toppings para este producto.");
                }
                updatePersonalizer();
            });
        });

        // Event listener: Special toppings enforcement
        especialesCheckboxes.forEach(cb => {
            cb.addEventListener('change', function () {
                const checked = document.querySelectorAll('.topping-especial-cb:checked');
                if (maxEspeciales > 0 && checked.length > maxEspeciales) {
                    this.checked = false;
                    showToast("Has alcanzado el límite de toppings para este producto.");
                }
                updatePersonalizer();
            });
        });

        // Event listener: Sauces limit enforcement
        salsasInputs.forEach(input => {
            input.addEventListener('change', function () {
                const checked = document.querySelectorAll('.salsa-input:checked');
                if (maxSalsas > 0 && checked.length > maxSalsas) {
                    this.checked = false;
                    showToast(`Este producto incluye máximo ${maxSalsas} salsa(s).`);
                }
                updatePersonalizer();
            });
        });

        // Event listener: Additions
        adicionesCheckboxes.forEach(cb => {
            cb.addEventListener('change', updatePersonalizer);
        });

        // Initialize display state
        updatePersonalizer();
    }

    // ===================================================
    // CART PAGE DELIVERY TOGGLE (DOMICILIO VS RECOGIDA)
    // ===================================================
    const cartDeliveryOptions = document.querySelectorAll('.cart-delivery-option');
    const cartDisplayShipping = document.getElementById('cart-display-shipping');
    const cartDisplayTotal = document.getElementById('cart-display-total');
    const btnProceedCheckout = document.getElementById('btn-proceed-checkout');

    if (cartDeliveryOptions.length > 0) {
        const subtotalVal = parseFloat(document.getElementById('cart-subtotal-val')?.value || 0);
        const shippingFee = parseFloat(document.getElementById('cart-shipping-val')?.value || 5000);

        function updateCartDeliveryMode() {
            const selectedOpt = document.querySelector('.cart-delivery-option:checked')?.value || 'domicilio';
            if (selectedOpt === 'recogida') {
                if (cartDisplayShipping) cartDisplayShipping.textContent = '$0 COP (Gratis)';
                if (cartDisplayTotal) cartDisplayTotal.textContent = formatCOP(subtotalVal);
                if (btnProceedCheckout) btnProceedCheckout.href = 'checkout.php?tipo=recogida';
            } else {
                if (cartDisplayShipping) cartDisplayShipping.textContent = formatCOP(shippingFee);
                if (cartDisplayTotal) cartDisplayTotal.textContent = formatCOP(subtotalVal + shippingFee);
                if (btnProceedCheckout) btnProceedCheckout.href = 'checkout.php?tipo=domicilio';
            }
        }

        cartDeliveryOptions.forEach(opt => opt.addEventListener('change', updateCartDeliveryMode));
        updateCartDeliveryMode();
    }

    // ===================================================
    // CHECKOUT DELIVERY TOGGLE (DOMICILIO VS RECOGIDA)
    // ===================================================
    const tipoDomicilio = document.getElementById('tipo_domicilio');
    const tipoRecogida = document.getElementById('tipo_recogida');
    const sectionDomicilio = document.getElementById('section-domicilio');
    const sectionRecogida = document.getElementById('section-recogida');
    const displayShippingCost = document.getElementById('display-shipping-cost');
    const checkoutTotal = document.getElementById('checkout-total-val');

    if (tipoDomicilio && tipoRecogida) {
        const baseSubtotal = parseFloat(document.getElementById('checkout-subtotal-val')?.value || 0);
        const shippingFee = parseFloat(document.getElementById('checkout-shipping-val')?.value || 5000);

        function toggleDeliveryMode() {
            if (tipoDomicilio.checked) {
                if (sectionDomicilio) sectionDomicilio.style.display = 'block';
                if (sectionRecogida) sectionRecogida.style.display = 'none';
                if (displayShippingCost) displayShippingCost.textContent = formatCOP(shippingFee);
                if (checkoutTotal) checkoutTotal.textContent = formatCOP(baseSubtotal + shippingFee);
            } else if (tipoRecogida.checked) {
                if (sectionDomicilio) sectionDomicilio.style.display = 'none';
                if (sectionRecogida) sectionRecogida.style.display = 'block';
                if (displayShippingCost) displayShippingCost.textContent = '$0 COP (Gratis)';
                if (checkoutTotal) checkoutTotal.textContent = formatCOP(baseSubtotal);
            }
        }

        tipoDomicilio.addEventListener('change', toggleDeliveryMode);
        tipoRecogida.addEventListener('change', toggleDeliveryMode);
        toggleDeliveryMode();
    }

    // Checkout double-click prevention (Item 6)
    const checkoutForm = document.getElementById('checkout-form');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function () {
            const submitBtn = checkoutForm.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Procesando pedido...';
            }
        });
    }

});

