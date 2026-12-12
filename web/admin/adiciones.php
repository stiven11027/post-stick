<?php
// admin/adiciones.php - Extra Additions & Additional Price Configuration
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_adicion') {
            $adicion_id = (int)($_POST['adicion_id'] ?? 0);
            $nombre = limpiar($_POST['nombre'] ?? '');
            $precio = (float)($_POST['precio'] ?? 0);
            $activo = isset($_POST['activo']) ? 1 : 0;

            if (empty($nombre) || $precio < 0) {
                $error = 'Por favor ingresa nombre y precio válido.';
            } else {
                if ($adicion_id > 0) {
                    $stmt = $pdo->prepare("UPDATE adiciones SET nombre = ?, precio = ?, activo = ? WHERE id = ?");
                    $stmt->execute([$nombre, $precio, $activo, $adicion_id]);
                    $msg = 'Adición actualizada.';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO adiciones (nombre, precio, activo) VALUES (?, ?, ?)");
                    $stmt->execute([$nombre, $precio, $activo]);
                    $msg = 'Adición creada.';
                }
            }
        } elseif ($action === 'toggle_status') {
            $adicion_id = (int)$_POST['adicion_id'];
            $pdo->prepare("UPDATE adiciones SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$adicion_id]);
            $msg = 'Estado cambiado.';
        }
    }
}

$adiciones = $pdo->query("SELECT * FROM adiciones ORDER BY id ASC")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Gestión de Adiciones 💵</h1>
        <p class="text-muted">Configura precios de adiciones extra (Nutella, Helado, Queso, Perlas, Toppings extra)</p>
    </div>
    <button type="button" class="btn btn-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#adicionModal" onclick="nuevaAdicion()">
        <i class="fas fa-plus me-1"></i> Nueva Adición
    </button>
</div>

<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="ps-4">ID</th>
                    <th>Adición</th>
                    <th>Precio Adicional</th>
                    <th>Estado</th>
                    <th class="text-end pe-4">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($adiciones as $a): ?>
                    <tr>
                        <td class="ps-4 text-muted">#<?= $a['id'] ?></td>
                        <td class="font-heading fs-5 text-danger"><?= htmlspecialchars($a['nombre']) ?></td>
                        <td class="font-heading fw-bold fs-5"><?= formato_cop($a['precio']) ?></td>
                        <td>
                            <form method="POST" action="adiciones.php" class="d-inline">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="adicion_id" value="<?= $a['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <button type="submit" class="btn btn-sm <?= $a['activo'] ? 'btn-success' : 'btn-secondary' ?> rounded-pill">
                                    <?= $a['activo'] ? 'Activo' : 'Inactivo' ?>
                                </button>
                            </form>
                        </td>
                        <td class="text-end pe-4">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary rounded-circle btn-edit-adicion" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#adicionModal"
                                    data-id="<?= $a['id'] ?>"
                                    data-nombre="<?= htmlspecialchars($a['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-precio="<?= $a['precio'] ?>"
                                    data-activo="<?= (int)$a['activo'] ?>"
                                    title="Editar">
                                <i class="fas fa-edit"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL CREAR / EDITAR ADICION -->
<div class="modal fade" id="adicionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title font-heading mb-0 text-white" id="adicionModalTitle">Nueva Adición</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="adiciones.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_adicion">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="adicion_id" id="modal_adicion_id" value="0">

                    <div class="mb-3">
                        <label class="form-label font-heading">Nombre de la Adición</label>
                        <input type="text" name="nombre" id="modal_adicion_nombre" class="form-control rounded-3" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Precio Adicional (COP)</label>
                        <input type="number" step="100" name="precio" id="modal_adicion_precio" class="form-control rounded-3" required>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" id="modal_adicion_activo" checked>
                        <label class="form-check-label font-heading ms-2" for="modal_adicion_activo">Adición Activa</label>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function nuevaAdicion() {
    document.getElementById('adicionModalTitle').textContent = 'Nueva Adición';
    document.getElementById('modal_adicion_id').value = '0';
    document.getElementById('modal_adicion_nombre').value = '';
    document.getElementById('modal_adicion_precio').value = '1000';
    document.getElementById('modal_adicion_activo').checked = true;
}

document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('adicionModal');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button && button.classList.contains('btn-edit-adicion')) {
                var id = button.getAttribute('data-id');
                var nombre = button.getAttribute('data-nombre');
                var precio = button.getAttribute('data-precio');
                var activo = button.getAttribute('data-activo');

                document.getElementById('adicionModalTitle').textContent = 'Editar Adición';
                document.getElementById('modal_adicion_id').value = id;
                document.getElementById('modal_adicion_nombre').value = nombre;
                document.getElementById('modal_adicion_precio').value = precio;
                document.getElementById('modal_adicion_activo').checked = (parseInt(activo) === 1);
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
