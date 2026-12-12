<?php
// admin/salsas.php - Sauces CRUD Management
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_salsa') {
            $salsa_id = (int)($_POST['salsa_id'] ?? 0);
            $nombre = limpiar($_POST['nombre'] ?? '');
            $activo = isset($_POST['activo']) ? 1 : 0;

            if (empty($nombre)) {
                $error = 'Ingresa el nombre de la salsa.';
            } else {
                if ($salsa_id > 0) {
                    $stmt = $pdo->prepare("UPDATE salsas SET nombre = ?, activo = ? WHERE id = ?");
                    $stmt->execute([$nombre, $activo, $salsa_id]);
                    $msg = 'Salsa actualizada.';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO salsas (nombre, activo) VALUES (?, ?)");
                    $stmt->execute([$nombre, $activo]);
                    $msg = 'Salsa creada.';
                }
            }
        } elseif ($action === 'toggle_status') {
            $salsa_id = (int)$_POST['salsa_id'];
            $pdo->prepare("UPDATE salsas SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$salsa_id]);
            $msg = 'Estado cambiado.';
        }
    }
}

$salsas = $pdo->query("SELECT * FROM salsas ORDER BY nombre ASC")->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Gestión de Salsas 🍫</h1>
        <p class="text-muted">Activa o desactiva las salsas disponibles en el personalizador</p>
    </div>
    <button type="button" class="btn btn-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#salsaModal" onclick="nuevaSalsa()">
        <i class="fas fa-plus me-1"></i> Nueva Salsa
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
                    <th>Nombre de Salsa</th>
                    <th>Estado</th>
                    <th class="text-end pe-4">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($salsas as $s): ?>
                    <tr>
                        <td class="ps-4 text-muted">#<?= $s['id'] ?></td>
                        <td class="font-heading fs-5"><?= htmlspecialchars($s['nombre']) ?></td>
                        <td><span class="badge <?= $s['activo'] ? 'bg-success' : 'bg-secondary' ?> rounded-pill"><?= $s['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <td class="text-end pe-4">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary rounded-circle btn-edit-salsa" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#salsaModal"
                                    data-id="<?= $s['id'] ?>"
                                    data-nombre="<?= htmlspecialchars($s['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-activo="<?= (int)$s['activo'] ?>"
                                    title="Editar">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" action="salsas.php" class="d-inline ms-1">
                                <input type="hidden" name="action" value="toggle_status"><input type="hidden" name="salsa_id" value="<?= $s['id'] ?>"><input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <button type="submit" class="btn btn-sm <?= $s['activo'] ? 'btn-outline-danger' : 'btn-outline-secondary' ?> rounded-pill"><i class="fas <?= $s['activo'] ? 'fa-trash' : 'fa-rotate-left' ?> me-1"></i><?= $s['activo'] ? 'Eliminar' : 'Reactivar' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL CREAR / EDITAR SALSA -->
<div class="modal fade" id="salsaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title font-heading mb-0 text-white" id="salsaModalTitle">Nueva Salsa</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="salsas.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_salsa">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="salsa_id" id="modal_salsa_id" value="0">

                    <div class="mb-3">
                        <label class="form-label font-heading">Nombre de la Salsa</label>
                        <input type="text" name="nombre" id="modal_salsa_nombre" class="form-control rounded-3" required>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" id="modal_salsa_activo" checked>
                        <label class="form-check-label font-heading ms-2" for="modal_salsa_activo">Salsa Activa</label>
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
function nuevaSalsa() {
    document.getElementById('salsaModalTitle').textContent = 'Nueva Salsa';
    document.getElementById('modal_salsa_id').value = '0';
    document.getElementById('modal_salsa_nombre').value = '';
    document.getElementById('modal_salsa_activo').checked = true;
}

document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('salsaModal');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button && button.classList.contains('btn-edit-salsa')) {
                var id = button.getAttribute('data-id');
                var nombre = button.getAttribute('data-nombre');
                var activo = button.getAttribute('data-activo');

                document.getElementById('salsaModalTitle').textContent = 'Editar Salsa';
                document.getElementById('modal_salsa_id').value = id;
                document.getElementById('modal_salsa_nombre').value = nombre;
                document.getElementById('modal_salsa_activo').checked = (parseInt(activo) === 1);
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
