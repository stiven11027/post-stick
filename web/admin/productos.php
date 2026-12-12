<?php
// admin/productos.php - Products CRUD Management
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';

// Handle Actions (Create / Edit / Toggle Active)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_product') {
            $product_id = (int)($_POST['product_id'] ?? 0);
            $categoria_id = 1;
            $nombre = limpiar($_POST['nombre'] ?? '');
            $tamano = limpiar($_POST['tamano'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $precio_base = (float)($_POST['precio_base'] ?? 0);
            $costo = max(0, (float)($_POST['costo'] ?? 0));
            $max_salsas = (int)($_POST['max_salsas'] ?? 1);
            $max_toppings_clasicos = (int)($_POST['max_toppings_clasicos'] ?? 0);
            $max_toppings_especiales = (int)($_POST['max_toppings_especiales'] ?? 0);
            $stock_minimo = max(0, (int)($_POST['stock_minimo'] ?? 5));
            $activo = isset($_POST['activo']) ? 1 : 0;
            $es_edicion_limitada = isset($_POST['es_edicion_limitada']) ? 1 : 0;
            $disponible_desde = trim($_POST['disponible_desde'] ?? '') ?: null;
            $disponible_hasta = trim($_POST['disponible_hasta'] ?? '') ?: null;
            if ($es_edicion_limitada && $disponible_desde && $disponible_hasta && $disponible_hasta < $disponible_desde) {
                $error = 'La fecha final no puede ser anterior a la fecha inicial.';
            }
            $imagen = 'assets/img/hero_fresas_crema.jpg';
            $notice_img = '';

            // En edición conservamos la imagen actual si no se selecciona una nueva.
            if ($product_id > 0) {
                $current_stmt = $pdo->prepare('SELECT imagen FROM productos WHERE id = ?');
                $current_stmt->execute([$product_id]);
                $current = $current_stmt->fetchColumn();
                if ($current) {
                    $imagen = $current;
                }
            }

            // Las imágenes se guardan con nombre aleatorio para evitar colisiones y nombres ejecutables.
            if (isset($_FILES['imagen_archivo']) && $_FILES['imagen_archivo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = $_FILES['imagen_archivo'];
                $allowed_mimes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif'
                ];

                if ($upload['error'] !== UPLOAD_ERR_OK) {
                    $error = 'No se pudo cargar la imagen. Intenta de nuevo.';
                } elseif (!is_uploaded_file($upload['tmp_name'])) {
                    $error = 'La imagen no es una carga válida.';
                } elseif ($upload['size'] > 5 * 1024 * 1024) {
                    $error = 'La imagen no puede superar los 5 MB.';
                } else {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $finfo ? finfo_file($finfo, $upload['tmp_name']) : mime_content_type($upload['tmp_name']);
                    if ($finfo) {
                        finfo_close($finfo);
                    }

                    $dimensions = @getimagesize($upload['tmp_name']);
                    if (!isset($allowed_mimes[$mime]) || $dimensions === false || (int)$dimensions[0] < 1 || (int)$dimensions[1] < 1 || (int)$dimensions[0] > 4096 || (int)$dimensions[1] > 4096) {
                        $error = 'Formato no permitido. Usa una imagen JPG, PNG, WEBP o GIF.';
                    } else {
                        $filename = 'producto_' . bin2hex(random_bytes(12)) . '.' . $allowed_mimes[$mime];
                        $datos = file_get_contents($upload['tmp_name']);
                        if ($datos === false) {
                            $error = 'No se pudo leer la imagen cargada.';
                        } else {
                            try {
                                $image_stmt = $pdo->prepare('INSERT INTO imagenes_productos (archivo, mime, datos) VALUES (?, ?, ?)');
                                $image_stmt->bindValue(1, $filename, PDO::PARAM_STR);
                                $image_stmt->bindValue(2, $mime, PDO::PARAM_STR);
                                $image_stmt->bindValue(3, $datos, PDO::PARAM_LOB);
                                $image_stmt->execute();
                                $imagen = 'api/imagen_producto.php?archivo=' . rawurlencode($filename);
                                $notice_img = ' Imagen cargada correctamente.';
                            } catch (Throwable $e) {
                                error_log('Error guardando imagen de producto: ' . $e->getMessage());
                                $error = 'No se pudo guardar la imagen cargada.';
                            }
                        }
                    }
                }
            }

            if (!$error && (empty($nombre) || empty($tamano) || $precio_base <= 0)) {
                $error = 'Por favor completa los datos obligatorios del producto.';
            } elseif (!$error) {
                try {
                    if ($product_id > 0) {
                        $stmt = $pdo->prepare("UPDATE productos SET nombre = ?, tamano = ?, descripcion = ?, precio_base = ?, costo = ?, max_salsas = ?, max_toppings_clasicos = ?, max_toppings_especiales = ?, imagen = ?, stock_minimo = ?, activo = ?, es_edicion_limitada = ?, disponible_desde = ?, disponible_hasta = ? WHERE id = ?");
                        $stmt->execute([$nombre, $tamano, $descripcion, $precio_base, $costo, $max_salsas, $max_toppings_clasicos, $max_toppings_especiales, $imagen, $stock_minimo, $activo, $es_edicion_limitada, $disponible_desde, $disponible_hasta, $product_id]);
                        $msg = 'Producto actualizado correctamente.' . $notice_img;
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO productos (categoria_id, nombre, tamano, descripcion, precio_base, costo, max_salsas, max_toppings_clasicos, max_toppings_especiales, imagen, stock_minimo, activo, es_edicion_limitada, disponible_desde, disponible_hasta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$categoria_id, $nombre, $tamano, $descripcion, $precio_base, $costo, $max_salsas, $max_toppings_clasicos, $max_toppings_especiales, $imagen, $stock_minimo, $activo, $es_edicion_limitada, $disponible_desde, $disponible_hasta]);
                        $msg = 'Producto creado correctamente.' . $notice_img;
                    }
                } catch (Exception $e) {
                    error_log("Error guardar producto: " . $e->getMessage());
                    $error = 'Ocurrió un error al guardar el producto. Por favor intenta de nuevo.';
                }
            }
        } elseif ($action === 'toggle_status') {
            $product_id = (int)$_POST['product_id'];
            $stmt = $pdo->prepare("UPDATE productos SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?");
            $stmt->execute([$product_id]);
            $msg = 'Estado del producto modificado.';
        }
    }
}

// Fetch All Products
try {
    $productos = $pdo->query("SELECT * FROM productos ORDER BY id ASC")->fetchAll();
} catch (Exception $e) {
    $productos = [];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Gestión de Productos 🍓</h1>
        <p class="text-muted">Administra el menú oficial, precios y límites de toppings</p>
    </div>
    <button type="button" class="btn btn-danger rounded-pill" onclick="nuevoProducto()" data-bs-toggle="modal" data-bs-target="#productModal">
        <i class="fas fa-plus me-1"></i> Crear Producto
    </button>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4">Imagen</th>
                        <th>Producto</th>
                        <th>Precio Base</th>
                        <th>Límites Incluidos</th>
                        <th>Estado</th>
                        <th class="text-end pe-4">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($productos as $p): ?>
                        <tr>
                            <td class="ps-4" style="width: 70px;">
                                <img src="<?= htmlspecialchars(imagen_url_publica($p['imagen'])) ?>" class="rounded-3 shadow-sm" style="width: 50px; height: 50px; object-fit: cover;" alt="Producto">
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($p['nombre']) ?></strong> (<?= htmlspecialchars($p['tamano']) ?>)
                                <div class="small text-muted text-truncate" style="max-width: 250px;"><?= htmlspecialchars($p['descripcion']) ?></div>
                            </td>
                            <td class="font-heading fw-bold text-danger"><?= formato_cop($p['precio_base']) ?></td>
                            <td class="small">
                                <div>🍫 Salsas: <strong><?= $p['max_salsas'] ?></strong></div>
                                <div>🍪 Clásicos: <strong><?= $p['max_toppings_clasicos'] ?></strong></div>
                                <div>🍬 Especiales: <strong><?= $p['max_toppings_especiales'] ?></strong></div>
                            </td>
                            <td><span class="badge <?= $p['activo'] ? 'bg-success' : 'bg-secondary' ?> rounded-pill"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                            <td class="text-end pe-4">
                                <button type="button" 
                                        class="btn btn-sm btn-outline-primary rounded-circle btn-edit-product" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#productModal"
                                        data-id="<?= $p['id'] ?>"
                                        data-nombre="<?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-tamano="<?= htmlspecialchars($p['tamano'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-precio_base="<?= $p['precio_base'] ?>"
                                        data-costo="<?= $p['costo'] ?? 0 ?>"
                                        data-descripcion="<?= htmlspecialchars($p['descripcion'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-max_salsas="<?= $p['max_salsas'] ?>"
                                        data-max_toppings_clasicos="<?= $p['max_toppings_clasicos'] ?>"
                                        data-max_toppings_especiales="<?= $p['max_toppings_especiales'] ?>"
                                        data-stock_minimo="<?= $p['stock_minimo'] ?? 5 ?>"
                                        data-imagen="<?= htmlspecialchars(imagen_url_publica($p['imagen']), ENT_QUOTES, 'UTF-8') ?>"
                                        data-activo="<?= (int)$p['activo'] ?>"
                                         data-edicion-limitada="<?= (int)($p['es_edicion_limitada'] ?? 0) ?>"
                                         data-disponible-desde="<?= htmlspecialchars($p['disponible_desde'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                         data-disponible-hasta="<?= htmlspecialchars($p['disponible_hasta'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        title="Editar">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" action="productos.php" class="d-inline ms-1">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $p['activo'] ? 'btn-outline-danger' : 'btn-outline-secondary' ?> rounded-pill" title="<?= $p['activo'] ? 'Eliminar' : 'Reactivar' ?>">
                                        <i class="fas <?= $p['activo'] ? 'fa-trash' : 'fa-rotate-left' ?> me-1"></i><?= $p['activo'] ? 'Eliminar' : 'Reactivar' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- PRODUCT EDIT / CREATE MODAL -->
<div class="modal fade" id="productModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-header-title font-heading mb-0 text-white" id="modalProductTitle">Nuevo Producto</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="productos.php" enctype="multipart/form-data">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="product_id" id="product_id" value="0">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label font-heading">Nombre del Producto *</label>
                            <input type="text" name="nombre" id="product_nombre" class="form-control rounded-3" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label font-heading">Tamaño (Oz) *</label>
                            <input type="text" name="tamano" id="product_tamano" class="form-control rounded-3" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label font-heading">Precio Base (COP) *</label>
                            <input type="number" step="500" name="precio_base" id="product_precio_base" class="form-control rounded-3" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label font-heading">Costo unitario (COP)</label>
                            <input type="number" step="500" name="costo" id="product_costo" class="form-control rounded-3" value="0" min="0">
                        </div>
                        <div class="col-12">
                            <label class="form-label font-heading">Descripción / Especificaciones</label>
                            <textarea name="descripcion" id="product_descripcion" class="form-control rounded-3" rows="2"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Max Salsas Incluidas</label>
                            <input type="number" name="max_salsas" id="product_max_salsas" class="form-control rounded-3" value="1" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Max Toppings Clásicos</label>
                            <input type="number" name="max_toppings_clasicos" id="product_max_toppings_clasicos" class="form-control rounded-3" value="2" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Max Toppings Especiales</label>
                            <input type="number" name="max_toppings_especiales" id="product_max_toppings_especiales" class="form-control rounded-3" value="1" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Stock mínimo</label>
                            <input type="number" name="stock_minimo" id="product_stock_minimo" class="form-control rounded-3" value="5" min="0">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label font-heading">Foto del producto</label>
                            <input type="hidden" name="imagen" id="product_imagen" value="assets/img/hero_fresas_crema.jpg">
                            <input type="file" name="imagen_archivo" id="product_imagen_archivo" class="form-control rounded-3" accept="image/jpeg,image/png,image/webp,image/gif">
                            <div class="form-text">JPG, PNG, WEBP o GIF. Máximo 5 MB. Déjalo vacío para conservar la foto actual.</div>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="activo" id="product_activo" checked>
                                <label class="form-check-label font-heading ms-2" for="product_activo">Producto Activo</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch mt-4">
                                <input class="form-check-input" type="checkbox" name="es_edicion_limitada" id="product_edicion_limitada">
                                <label class="form-check-label font-heading" for="product_edicion_limitada">Edición limitada</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Disponible desde</label>
                            <input type="date" name="disponible_desde" id="product_disponible_desde" class="form-control rounded-3">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-heading">Disponible hasta</label>
                            <input type="date" name="disponible_hasta" id="product_disponible_hasta" class="form-control rounded-3">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">Guardar Producto</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function nuevoProducto() {
    document.getElementById('modalProductTitle').textContent = 'Nuevo Producto';
    document.getElementById('product_id').value = '0';
    document.getElementById('product_nombre').value = '';
    document.getElementById('product_tamano').value = '';
    document.getElementById('product_precio_base').value = '10000';
    document.getElementById('product_costo').value = '0';
    document.getElementById('product_descripcion').value = '';
    document.getElementById('product_max_salsas').value = '1';
    document.getElementById('product_max_toppings_clasicos').value = '2';
    document.getElementById('product_max_toppings_especiales').value = '1';
    document.getElementById('product_stock_minimo').value = '5';
    document.getElementById('product_imagen').value = 'assets/img/hero_fresas_crema.jpg';
    document.getElementById('product_imagen_archivo').value = '';
    document.getElementById('product_activo').checked = true;
    document.getElementById('product_edicion_limitada').checked = false;
    document.getElementById('product_disponible_desde').value = '';
    document.getElementById('product_disponible_hasta').value = '';
}

document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('productModal');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button && button.classList.contains('btn-edit-product')) {
                document.getElementById('modalProductTitle').textContent = 'Editar Producto';
                document.getElementById('product_id').value = button.getAttribute('data-id') || '0';
                document.getElementById('product_nombre').value = button.getAttribute('data-nombre') || '';
                document.getElementById('product_tamano').value = button.getAttribute('data-tamano') || '';
                document.getElementById('product_precio_base').value = button.getAttribute('data-precio_base') || '0';
                document.getElementById('product_costo').value = button.getAttribute('data-costo') || '0';
                document.getElementById('product_descripcion').value = button.getAttribute('data-descripcion') || '';
                document.getElementById('product_max_salsas').value = button.getAttribute('data-max_salsas') || '0';
                document.getElementById('product_max_toppings_clasicos').value = button.getAttribute('data-max_toppings_clasicos') || '0';
                document.getElementById('product_max_toppings_especiales').value = button.getAttribute('data-max_toppings_especiales') || '0';
                document.getElementById('product_stock_minimo').value = button.getAttribute('data-stock_minimo') || '5';
                document.getElementById('product_imagen').value = button.getAttribute('data-imagen') || 'assets/img/hero_fresas_crema.jpg';
                document.getElementById('product_imagen_archivo').value = '';
                document.getElementById('product_activo').checked = (parseInt(button.getAttribute('data-activo')) === 1);
                document.getElementById('product_edicion_limitada').checked = (parseInt(button.getAttribute('data-edicion-limitada')) === 1);
                document.getElementById('product_disponible_desde').value = button.getAttribute('data-disponible-desde') || '';
                document.getElementById('product_disponible_hasta').value = button.getAttribute('data-disponible-hasta') || '';
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
