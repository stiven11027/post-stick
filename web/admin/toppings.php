<?php
// admin/toppings.php - Toppings Management (Clásicos & Especiales)
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_topping') {
            $topping_id = (int)($_POST['topping_id'] ?? 0);
            $nombre = limpiar($_POST['nombre'] ?? '');
            $tipo = $_POST['tipo'] ?? 'clasico';
            $activo = isset($_POST['activo']) ? 1 : 0;

            if (empty($nombre)) {
                $error = 'Ingresa el nombre del topping.';
            } else {
                if ($topping_id > 0) {
                    $stmt = $pdo->prepare("UPDATE toppings SET nombre = ?, tipo = ?, activo = ? WHERE id = ?");
                    $stmt->execute([$nombre, $tipo, $activo, $topping_id]);
                    $msg = 'Topping actualizado.';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO toppings (nombre, tipo, activo) VALUES (?, ?, ?)");
                    $stmt->execute([$nombre, $tipo, $activo]);
                    $msg = 'Topping creado.';
                }
            }
        } elseif ($action === 'toggle_status') {
            $topping_id = (int)$_POST['topping_id'];
            $pdo->prepare("UPDATE toppings SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$topping_id]);
            $msg = 'Estado cambiado.';
        }
    }
}

$tipo_filter = $_GET['tipo'] ?? 'todos';
if ($tipo_filter === 'clasico' || $tipo_filter === 'especial') {
    $stmt = $pdo->prepare("SELECT * FROM toppings WHERE tipo = ? ORDER BY nombre ASC");
    $stmt->execute([$tipo_filter]);
    $toppings = $stmt->fetchAll();
} else {
    $toppings = $pdo->query("SELECT * FROM toppings ORDER BY tipo ASC, nombre ASC")->fetchAll();
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Gestión de Toppings 🍪🍬</h1>
        <p class="text-muted">Administra toppings clásicos y especiales</p>
    </div>
    <button type="button" class="btn btn-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#toppingModal" onclick="nuevoTopping()">
        <i class="fas fa-plus me-1"></i> Nuevo Topping
    </button>
</div>

<div class="mb-4 d-flex gap-2">
    <a href="toppings.php" class="btn btn-sm <?= $tipo_filter === 'todos' ? 'btn-danger' : 'btn-outline-danger' ?> rounded-pill">Todos</a>
    <a href="toppings.php?tipo=clasico" class="btn btn-sm <?= $tipo_filter === 'clasico' ? 'btn-danger' : 'btn-outline-danger' ?> rounded-pill">🍪 Clásicos</a>
    <a href="toppings.php?tipo=especial" class="btn btn-sm <?= $tipo_filter === 'especial' ? 'btn-danger' : 'btn-outline-danger' ?> rounded-pill">🍬 Especiales</a>
</div>

<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="ps-4">ID</th>
                    <th>Topping</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th class="text-end pe-4">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($toppings as $t): ?>
                    <tr>
                        <td class="ps-4 text-muted">#<?= $t['id'] ?></td>
                        <td class="font-heading fs-5"><?= htmlspecialchars($t['nombre']) ?></td>
                        <td>
                            <?php if ($t['tipo'] === 'clasico'): ?>
                                <span class="badge bg-secondary rounded-pill">🍪 Clásico</span>
                            <?php else: ?>
                                <span class="badge bg-danger rounded-pill">🍬 Especial</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $t['activo'] ? 'bg-success' : 'bg-secondary' ?> rounded-pill"><?= $t['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <td class="text-end pe-4">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary rounded-circle btn-edit-topping" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#toppingModal"
                                    data-id="<?= $t['id'] ?>"
                                    data-nombre="<?= htmlspecialchars($t['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-tipo="<?= htmlspecialchars($t['tipo'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-activo="<?= (int)$t['activo'] ?>"
                                    title="Editar">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" action="toppings.php" class="d-inline ms-1">
                                <input type="hidden" name="action" value="toggle_status"><input type="hidden" name="topping_id" value="<?= $t['id'] ?>"><input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <button type="submit" class="btn btn-sm <?= $t['activo'] ? 'btn-outline-danger' : 'btn-outline-secondary' ?> rounded-pill"><i class="fas <?= $t['activo'] ? 'fa-trash' : 'fa-rotate-left' ?> me-1"></i><?= $t['activo'] ? 'Eliminar' : 'Reactivar' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL CREAR / EDITAR TOPPING -->
<div class="modal fade" id="toppingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title font-heading mb-0 text-white" id="toppingModalTitle">Nuevo Topping</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="toppings.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_topping">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="topping_id" id="modal_topping_id" value="0">

                    <div class="mb-3">
                        <label class="form-label font-heading">Nombre del Topping</label>
                        <input type="text" name="nombre" id="modal_topping_nombre" class="form-control rounded-3" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label font-heading">Tipo de Topping</label>
                        <select name="tipo" id="modal_topping_tipo" class="form-select rounded-3">
                            <option value="clasico">Clásico</option>
                            <option value="especial">Especial (+Costo adicional)</option>
                        </select>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" id="modal_topping_activo" checked>
                        <label class="form-check-label font-heading ms-2" for="modal_topping_activo">Topping Activo</label>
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
function nuevoTopping() {
    document.getElementById('toppingModalTitle').textContent = 'Nuevo Topping';
    document.getElementById('modal_topping_id').value = '0';
    document.getElementById('modal_topping_nombre').value = '';
    document.getElementById('modal_topping_tipo').value = 'clasico';
    document.getElementById('modal_topping_activo').checked = true;
}

document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('toppingModal');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button && button.classList.contains('btn-edit-topping')) {
                var id = button.getAttribute('data-id');
                var nombre = button.getAttribute('data-nombre');
                var tipo = button.getAttribute('data-tipo');
                var activo = button.getAttribute('data-activo');

                document.getElementById('toppingModalTitle').textContent = 'Editar Topping';
                document.getElementById('modal_topping_id').value = id;
                document.getElementById('modal_topping_nombre').value = nombre;
                document.getElementById('modal_topping_tipo').value = tipo;
                document.getElementById('modal_topping_activo').checked = (parseInt(activo) === 1);
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
