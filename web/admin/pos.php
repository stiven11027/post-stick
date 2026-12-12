<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/../includes/venta_pos.php';
require_once __DIR__ . '/../includes/resend_mailer.php';
$msg = '';
$error = '';
$selected_branch = (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1);
$selected_mesa = (int)($_POST['mesa_id'] ?? $_GET['mesa_id'] ?? 0);
if (!es_master()) $selected_branch = sucursal_actual_id();
$branchCheck = $pdo->prepare('SELECT id FROM sucursales WHERE id=? AND activo=1');
$branchCheck->execute([$selected_branch]);
if (!$branchCheck->fetchColumn()) $selected_branch = (int)(sucursal_actual_id() ?: 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró. Intenta de nuevo.';
    } else {
        $lines = json_decode($_POST['pos_lines_json'] ?? '[]', true);
        $nombre = limpiar($_POST['nombre_cliente'] ?? '');
        $telefono = limpiar($_POST['telefono_cliente'] ?? '');
        $metodo = limpiar($_POST['metodo_pago'] ?? 'efectivo');
          $modo_local = limpiar($_POST['modo_local'] ?? 'venta_rapida');
        $mesa_id = (int)($_POST['mesa_id'] ?? 0);
        $tarjeta_busqueda = limpiar($_POST['tarjeta_busqueda'] ?? '');

        try {
            $venta = registrar_venta_pos($pdo, $lines, $selected_branch, $mesa_id, $nombre, $telefono, $metodo, $tarjeta_busqueda, (int)$_SESSION['usuario_id'], $modo_local);
            notificar_pedido_por_email([
                'email_cliente' => '',
                'nombre_cliente' => $nombre ?: 'Venta local',
                'numero_pedido' => $venta['numero_pedido'],
            ], (string)($venta['estado'] ?? 'Confirmado'), 'invoice');
            $number = $venta['numero_pedido'];
            header('Location: pos.php?success=' . urlencode($number) . '&mesa_id=' . $mesa_id);
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}
if (isset($_GET['success'])) $msg = 'Pedido registrado: ' . $_GET['success'];
$sucursales = es_master()
    ? $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll()
    : (function () use ($pdo, $selected_branch) {
        $q = $pdo->prepare('SELECT id,nombre FROM sucursales WHERE activo=1 AND id=?');
        $q->execute([$selected_branch]);
        return $q->fetchAll();
    })();
$mesaStmt = $pdo->prepare("SELECT m.id,m.numero,CASE WHEN EXISTS (SELECT 1 FROM pedidos p WHERE p.mesa_id=m.id AND p.estado NOT IN ('Entregado','Cancelado')) THEN 'ocupada' ELSE 'libre' END AS estado FROM mesas m WHERE m.activo=1 AND m.sucursal_id=? ORDER BY m.numero");
$mesaStmt->execute([$selected_branch]);
$mesas = $mesaStmt->fetchAll();
$product_stmt = $pdo->prepare('SELECT p.*,COALESCE(i.stock_actual,p.stock_actual) AS stock_disponible FROM productos p LEFT JOIN inventario_sucursal i ON i.producto_id=p.id AND i.sucursal_id=? WHERE p.activo=1 AND (p.es_edicion_limitada=0 OR (CURRENT_DATE>=p.disponible_desde AND (p.disponible_hasta IS NULL OR CURRENT_DATE<=p.disponible_hasta))) ORDER BY p.nombre');
$product_stmt->execute([$selected_branch]);
$productos = $product_stmt->fetchAll();
$salsas = $pdo->query('SELECT id,nombre FROM salsas WHERE activo=1 ORDER BY nombre')->fetchAll();
$toppings_clasicos = $pdo->query("SELECT id,nombre FROM toppings WHERE activo=1 AND tipo='clasico' ORDER BY nombre")->fetchAll();
$toppings_especiales = $pdo->query("SELECT id,nombre FROM toppings WHERE activo=1 AND tipo='especial' ORDER BY nombre")->fetchAll();
$adiciones = $pdo->query('SELECT id,nombre,precio FROM adiciones WHERE activo=1 ORDER BY nombre')->fetchAll();
$catalogo = array_map(static function ($p) { return ['id'=>(int)$p['id'], 'nombre'=>$p['nombre'], 'tamano'=>$p['tamano'], 'precio'=>(float)$p['precio_base'], 'stock'=>(int)$p['stock_disponible'], 'max_salsas'=>(int)$p['max_salsas'], 'max_clasicos'=>(int)$p['max_toppings_clasicos'], 'max_especiales'=>(int)$p['max_toppings_especiales']]; }, $productos);
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Punto de venta 🧾</h1><p class="text-muted">Paso 1: elige productos. Paso 2: personaliza salsas, toppings y adiciones.</p></div></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="POST" id="pos-form"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="pos_lines_json" id="pos_lines_json"><input type="hidden" name="modo_local" id="modo_local" value="venta_rapida">
<div class="card border-0 shadow-sm rounded-4 p-3 mb-4"><div class="small text-muted mb-2">¿Qué vas a registrar?</div><div class="row g-3"><div class="col-md-6"><button type="button" class="btn btn-danger w-100 py-3 rounded-3 mode-choice active" data-mode="venta_rapida"><i class="fas fa-bolt me-2"></i><strong>Venta local directa</strong><span class="d-block small mt-1">Mesa o mostrador · entrega inmediata</span></button></div><div class="col-md-6"><button type="button" class="btn btn-outline-danger w-100 py-3 rounded-3 mode-choice" data-mode="para_llevar"><i class="fas fa-bag-shopping me-2"></i><strong>Pedido para llevar</strong><span class="d-block small mt-1">Preparar y entregar después</span></button></div></div></div>
<div class="row g-4"><div class="col-lg-8"><div class="mb-3"><label class="form-label font-heading">Sucursal</label><select name="sucursal_id" class="form-select rounded-pill"><?php foreach ($sucursales as $s): ?><option value="<?= $s['id'] ?>" <?= $selected_branch === (int)$s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nombre']) ?></option><?php endforeach; ?></select></div>
<div class="row g-3"><?php foreach ($productos as $p): ?><div class="col-md-6 col-xl-4"><div class="card h-100 border-0 shadow-sm rounded-4"><img src="<?= htmlspecialchars(imagen_url_publica($p['imagen'])) ?>" class="card-img-top" style="height:130px;object-fit:cover" alt=""><div class="card-body"><h6 class="font-heading mb-1"><?= htmlspecialchars($p['nombre']) ?></h6><small class="text-muted d-block mb-2"><?= htmlspecialchars($p['tamano']) ?> · Stock: <?= (int)$p['stock_disponible'] ?></small><strong class="text-danger d-block mb-3"><?= formato_cop($p['precio_base']) ?></strong><button type="button" class="btn btn-outline-danger w-100 rounded-pill btn-config-product" data-product-id="<?= $p['id'] ?>">Elegir y personalizar</button></div></div></div><?php endforeach; ?></div>
<div class="card border-0 shadow-sm rounded-4 mt-4 p-4"><h5 class="font-heading text-danger">Pedido actual</h5><div id="order-lines-empty" class="text-muted">Todavía no has agregado productos.</div><div id="order-lines"></div></div></div>
<div class="col-lg-4"><div class="card border-0 shadow-sm rounded-4 p-4 sticky-top" style="top:1rem"><h5 class="font-heading text-danger">Datos de venta</h5><select name="mesa_id" class="form-select rounded-3 mb-3"><?php foreach ($mesas as $mesa): ?><option value="<?= $mesa['id'] ?>" <?= $selected_mesa === (int)$mesa['id'] ? 'selected' : '' ?>>Mesa <?= $mesa['numero'] ?> (<?= htmlspecialchars($mesa['estado']) ?>)</option><?php endforeach; ?><option value="0" <?= $selected_mesa === 0 ? 'selected' : '' ?>>Sin mesa / mostrador</option></select><input name="nombre_cliente" class="form-control rounded-3 mb-3" placeholder="Cliente (opcional)"><input name="telefono_cliente" class="form-control rounded-3 mb-3" placeholder="Teléfono (opcional)"><input name="tarjeta_busqueda" class="form-control rounded-3 mb-3" placeholder="Buscar tarjeta por nombre o código"><select name="metodo_pago" id="metodo_pago" class="form-select rounded-3 mb-4"><option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="nequi">Nequi / Daviplata</option></select><button class="btn btn-danger w-100 py-3 rounded-pill" type="submit" id="submit-pos"><i class="fas fa-cash-register me-2"></i>Registrar venta rápida</button></div></div></div></form>

<div class="modal fade" id="customizerModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content rounded-4 border-0"><div class="modal-header bg-danger text-white"><h5 class="modal-title" id="customizerTitle">Personalizar producto</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body"><div id="customizerHelp" class="small text-muted mb-3"></div><div class="mb-3"><label class="form-label">Cantidad</label><input type="number" id="customizerQty" class="form-control" min="1" max="20" value="1"></div><div class="mb-3"><label class="form-label">Salsas <span id="maxSalsasLabel"></span></label><div id="salsasOptions" class="row g-2"></div></div><div class="mb-3"><label class="form-label">Toppings clásicos <span id="maxClasicosLabel"></span></label><div id="clasicosOptions" class="row g-2"></div></div><div class="mb-3"><label class="form-label">Toppings especiales <span id="maxEspecialesLabel"></span></label><div id="especialesOptions" class="row g-2"></div></div><div class="mb-2"><label class="form-label">Adiciones opcionales</label><div id="adicionesOptions" class="row g-2"></div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-danger rounded-pill" id="addConfiguredProduct">Agregar al pedido</button></div></div></div></div>
<script>
const posCatalog = <?= json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const posSalsas = <?= json_encode($salsas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const posClasicos = <?= json_encode($toppings_clasicos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const posEspeciales = <?= json_encode($toppings_especiales, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const posAdiciones = <?= json_encode($adiciones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let orderLines = [], currentProduct = null, modal;
function optionsHtml(items, name, price = false) { return items.map(x => '<div class="col-md-6"><label class="border rounded-3 p-2 w-100"><input type="checkbox" class="me-2 pos-option-' + name + '" name="' + name + '[]" value="' + x.id + '" data-label="' + x.nombre.replace(/"/g, '&quot;') + '"> ' + x.nombre + (price ? ' <span class="text-danger">+' + Number(x.precio).toLocaleString('es-CO') + '</span>' : '') + '</label></div>').join(''); }
function refreshLimit(selector, max) { const boxes = [...document.querySelectorAll(selector)]; const selected = boxes.filter(cb => cb.checked).length; boxes.forEach(cb => { cb.disabled = !cb.checked && selected >= max; }); }
function bindLimit(selector, max) { document.querySelectorAll(selector).forEach(cb => cb.addEventListener('change', () => { const selected = document.querySelectorAll(selector + ':checked').length; if (selected > max) { cb.checked = false; alert('Este producto permite máximo ' + max + ' opciones de este tipo.'); } refreshLimit(selector, max); })); refreshLimit(selector, max); }
function openCustomizer(id) { currentProduct = posCatalog.find(p => p.id === id); document.getElementById('customizerTitle').textContent = currentProduct.nombre + ' · ' + currentProduct.tamano; document.getElementById('customizerHelp').textContent = 'Elige salsas y toppings según los límites del producto.'; document.getElementById('maxSalsasLabel').textContent = '(máx. ' + currentProduct.max_salsas + ')'; document.getElementById('maxClasicosLabel').textContent = '(máx. ' + currentProduct.max_clasicos + ')'; document.getElementById('maxEspecialesLabel').textContent = '(máx. ' + currentProduct.max_especiales + ')'; document.getElementById('salsasOptions').innerHTML = optionsHtml(posSalsas, 'salsas'); document.getElementById('clasicosOptions').innerHTML = optionsHtml(posClasicos, 'clasicos'); document.getElementById('especialesOptions').innerHTML = optionsHtml(posEspeciales, 'especiales'); document.getElementById('adicionesOptions').innerHTML = optionsHtml(posAdiciones, 'adiciones', true); bindLimit('.pos-option-salsas', currentProduct.max_salsas); bindLimit('.pos-option-clasicos', currentProduct.max_clasicos); bindLimit('.pos-option-especiales', currentProduct.max_especiales); document.getElementById('customizerQty').value = 1; modal.show(); }
document.addEventListener('DOMContentLoaded', () => {
    modal = new bootstrap.Modal(document.getElementById('customizerModal'));
    document.querySelectorAll('.btn-config-product').forEach(b => b.addEventListener('click', () => openCustomizer(Number(b.dataset.productId))));
    document.getElementById('addConfiguredProduct').addEventListener('click', () => { const get = n => [...document.querySelectorAll('input[name="' + n + '"]:checked')].map(x => Number(x.value)); const s = get('salsas[]'), c = get('clasicos[]'), e = get('especiales[]'), a = get('adiciones[]'); if (s.length > currentProduct.max_salsas || c.length > currentProduct.max_clasicos || e.length > currentProduct.max_especiales) { alert('Superaste el límite permitido para este producto.'); return; } orderLines.push({producto_id: currentProduct.id, nombre: currentProduct.nombre, tamano: currentProduct.tamano, cantidad: Math.max(1, Math.min(20, Number(document.getElementById('customizerQty').value))), salsas: s, toppings_clasicos: c, toppings_especiales: e, adiciones: a}); renderLines(); modal.hide(); });
    const mesa = document.querySelector('[name="mesa_id"]');
    const updateSubmitLabel = () => {
        const takeaway = document.getElementById('modo_local').value === 'para_llevar';
        const hasTable = !takeaway && mesa.value !== '0';
        const payment = document.getElementById('metodo_pago');
        payment.disabled = hasTable;
        payment.style.display = hasTable ? 'none' : '';
        document.getElementById('submit-pos').innerHTML = takeaway
            ? '<i class="fas fa-bag-shopping me-2"></i>Registrar pedido para llevar'
            : hasTable
                ? '<i class="fas fa-utensils me-2"></i>Registrar pedido de mesa'
                : '<i class="fas fa-cash-register me-2"></i>Registrar venta de mostrador';
    };
    mesa.addEventListener('change', updateSubmitLabel);
    document.querySelectorAll('.mode-choice').forEach(button => button.addEventListener('click', () => {
        const takeaway = button.dataset.mode === 'para_llevar';
        document.querySelectorAll('.mode-choice').forEach(x => x.classList.remove('active', 'btn-danger'));
        document.querySelectorAll('.mode-choice').forEach(x => x.classList.add('btn-outline-danger'));
        button.classList.add('active', 'btn-danger');
        button.classList.remove('btn-outline-danger');
        document.getElementById('modo_local').value = button.dataset.mode;
        mesa.disabled = takeaway;
        if (takeaway) mesa.value = '0';
        updateSubmitLabel();
    }));
    updateSubmitLabel();
    document.getElementById('pos-form').addEventListener('submit', e => { if (!orderLines.length) { e.preventDefault(); alert('Agrega al menos un producto al pedido.'); } });
});
function renderLines() { const box = document.getElementById('order-lines'), empty = document.getElementById('order-lines-empty'); empty.style.display = orderLines.length ? 'none' : 'block'; box.innerHTML = orderLines.map((l, i) => '<div class="d-flex justify-content-between align-items-center border-bottom py-2"><div><strong>' + l.cantidad + ' × ' + l.nombre + '</strong><div class="small text-muted">Salsas: ' + l.salsas.length + ' · Toppings: ' + (l.toppings_clasicos.length + l.toppings_especiales.length) + ' · Adiciones: ' + l.adiciones.length + '</div></div><button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="removeLine(' + i + ')">Quitar</button></div>').join(''); document.getElementById('pos_lines_json').value = JSON.stringify(orderLines); }
function removeLine(i) { orderLines.splice(i, 1); renderLines(); }
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
