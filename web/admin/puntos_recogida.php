<?php
// admin/puntos_recogida.php - Physical Pickup Locations Management
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';
$master = es_master();
$default_branch = $master ? (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1) : (int)(sucursal_actual_id() ?: 1);
$branches = $master
    ? $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll()
    : (function () use ($pdo, $default_branch) { $stmt = $pdo->prepare('SELECT id,nombre FROM sucursales WHERE id=? AND activo=1'); $stmt->execute([$default_branch]); return $stmt->fetchAll(); })();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'La sesión del formulario expiró. Por favor intenta de nuevo.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_punto') {
            $punto_id = (int)($_POST['punto_id'] ?? 0);
            $nombre = limpiar($_POST['nombre'] ?? '');
            $direccion = limpiar($_POST['direccion'] ?? '');
            $telefono = limpiar($_POST['telefono'] ?? '');
            $horario_atencion = limpiar($_POST['horario_atencion'] ?? '');
            $activo = isset($_POST['activo']) ? 1 : 0;
            $sucursal_id = $master ? (int)($_POST['sucursal_id'] ?? $default_branch) : (int)(sucursal_actual_id() ?: 1);

            if (empty($nombre) || empty($direccion) || empty($telefono) || $sucursal_id < 1) {
                $error = 'Por favor completa todos los datos obligatorios del punto de recogida.';
            } else {
                if ($punto_id > 0) {
                    $sql = "UPDATE puntos_recogida SET sucursal_id = ?, nombre = ?, direccion = ?, telefono = ?, horario_atencion = ?, activo = ? WHERE id = ?";
                    $params = [$sucursal_id, $nombre, $direccion, $telefono, $horario_atencion, $activo, $punto_id];
                    if (!$master) { $sql .= ' AND sucursal_id = ?'; $params[] = $default_branch; }
                    $stmt = $pdo->prepare($sql); $stmt->execute($params);
                    if (!$stmt->rowCount()) { $error = 'El punto no existe o no pertenece a tu sucursal.'; } else {
                    $msg = 'Punto de recogida actualizado.';
                    }
                } else {
                    $stmt = $pdo->prepare("INSERT INTO puntos_recogida (sucursal_id, nombre, direccion, telefono, horario_atencion, activo) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$sucursal_id, $nombre, $direccion, $telefono, $horario_atencion, $activo]);
                    $msg = 'Punto de recogida creado.';
                }
            }
        } elseif ($action === 'toggle_status') {
            $punto_id = (int)$_POST['punto_id'];
            $sql = "UPDATE puntos_recogida SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?";
            $params = [$punto_id];
            if (!$master) { $sql .= ' AND sucursal_id = ?'; $params[] = $default_branch; }
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $msg = $stmt->rowCount() ? 'Estado modificado.' : 'El punto no existe o no pertenece a tu sucursal.';
        }
    }
}

$pointsSql = "SELECT p.*, s.nombre AS sucursal_nombre FROM puntos_recogida p JOIN sucursales s ON s.id=p.sucursal_id";
$pointsParams = [];
if (!$master) { $pointsSql .= ' WHERE p.sucursal_id = ?'; $pointsParams[] = $default_branch; }
$pointsSql .= ' ORDER BY p.id ASC';
$pointsStmt = $pdo->prepare($pointsSql); $pointsStmt->execute($pointsParams); $puntos = $pointsStmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Puntos de Recogida Físicos 📍</h1>
        <p class="text-muted">Administra las sedes físicas para la modalidad de recogida de pedidos</p>
    </div>
    <button type="button" class="btn btn-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#puntoModal" onclick="nuevoPunto()">
        <i class="fas fa-plus me-1"></i> Nuevo Punto de Recogida
    </button>
</div>

<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
                <tr>
                    <th class="ps-4">Sede / Punto</th>
                    <th>Sucursal</th>
                    <th>Dirección</th>
                    <th>Teléfono</th>
                    <th>Horario de Atención</th>
                    <th>Estado</th>
                    <th class="text-end pe-4">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($puntos as $p): ?>
                    <tr>
                        <td class="ps-4 font-heading fs-5 text-danger"><?= htmlspecialchars($p['nombre']) ?></td>
                        <td><?= htmlspecialchars($p['sucursal_nombre'] ?? 'Principal') ?></td>
                        <td><?= htmlspecialchars($p['direccion']) ?></td>
                        <td><?= htmlspecialchars($p['telefono']) ?></td>
                        <td class="small"><?= htmlspecialchars($p['horario_atencion']) ?></td>
                        <td><span class="badge <?= $p['activo'] ? 'bg-success' : 'bg-secondary' ?> rounded-pill"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                        <td class="text-end pe-4">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary rounded-circle btn-edit-punto" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#puntoModal"
                                    data-id="<?= $p['id'] ?>"
                                    data-sucursal="<?= (int)$p['sucursal_id'] ?>"
                                    data-nombre="<?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-direccion="<?= htmlspecialchars($p['direccion'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-telefono="<?= htmlspecialchars($p['telefono'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-horario="<?= htmlspecialchars($p['horario_atencion'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-activo="<?= (int)$p['activo'] ?>"
                                    title="Editar">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" action="puntos_recogida.php" class="d-inline ms-1">
                                <input type="hidden" name="action" value="toggle_status"><input type="hidden" name="punto_id" value="<?= $p['id'] ?>"><input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <button type="submit" class="btn btn-sm <?= $p['activo'] ? 'btn-outline-danger' : 'btn-outline-secondary' ?> rounded-pill"><i class="fas <?= $p['activo'] ? 'fa-trash' : 'fa-rotate-left' ?> me-1"></i><?= $p['activo'] ? 'Eliminar' : 'Reactivar' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL CREAR / EDITAR PUNTO -->
<div class="modal fade" id="puntoModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title font-heading mb-0 text-white" id="puntoModalTitle">Nuevo Punto de Recogida</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="puntos_recogida.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_punto">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="punto_id" id="modal_punto_id" value="0">

                    <?php if ($master): ?><div class="mb-3"><label class="form-label font-heading">Sucursal</label><select name="sucursal_id" id="modal_punto_sucursal" class="form-select rounded-3" required><?php foreach ($branches as $branch): ?><option value="<?= (int)$branch['id'] ?>" <?= (int)$branch['id'] === $default_branch ? 'selected' : '' ?>><?= htmlspecialchars($branch['nombre']) ?></option><?php endforeach; ?></select></div><?php else: ?><input type="hidden" name="sucursal_id" value="<?= $default_branch ?>"><?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label font-heading">Nombre de la Sede / Punto</label>
                        <input type="text" name="nombre" id="modal_punto_nombre" class="form-control rounded-3" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-heading">Dirección Física</label>
                        <input type="text" name="direccion" id="modal_punto_direccion" class="form-control rounded-3" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-heading">Teléfono / WhatsApp</label>
                        <input type="text" name="telefono" id="modal_punto_telefono" class="form-control rounded-3" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-heading">Horario de Atención</label>
                        <input type="text" name="horario_atencion" id="modal_punto_horario" class="form-control rounded-3" placeholder="Ej: Lunes a Domingo: 11:00 AM - 9:00 PM">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" id="modal_punto_activo" checked>
                        <label class="form-check-label font-heading ms-2" for="modal_punto_activo">Punto Activo</label>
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
function nuevoPunto() {
    document.getElementById('puntoModalTitle').textContent = 'Nuevo Punto de Recogida';
    document.getElementById('modal_punto_id').value = '0';
    var branch = document.getElementById('modal_punto_sucursal');
    if (branch) branch.value = '<?= $default_branch ?>';
    document.getElementById('modal_punto_nombre').value = '';
    document.getElementById('modal_punto_direccion').value = '';
    document.getElementById('modal_punto_telefono').value = '';
    document.getElementById('modal_punto_horario').value = 'Lunes a Domingo: 11:00 AM - 9:00 PM';
    document.getElementById('modal_punto_activo').checked = true;
}

document.addEventListener('DOMContentLoaded', function() {
    var modalEl = document.getElementById('puntoModal');
    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button && button.classList.contains('btn-edit-punto')) {
                var id = button.getAttribute('data-id');
                var branch = document.getElementById('modal_punto_sucursal');
                if (branch) branch.value = button.getAttribute('data-sucursal') || '<?= $default_branch ?>';
                var nombre = button.getAttribute('data-nombre');
                var direccion = button.getAttribute('data-direccion');
                var telefono = button.getAttribute('data-telefono');
                var horario = button.getAttribute('data-horario');
                var activo = button.getAttribute('data-activo');

                document.getElementById('puntoModalTitle').textContent = 'Editar Punto de Recogida';
                document.getElementById('modal_punto_id').value = id;
                document.getElementById('modal_punto_nombre').value = nombre;
                document.getElementById('modal_punto_direccion').value = direccion;
                document.getElementById('modal_punto_telefono').value = telefono;
                document.getElementById('modal_punto_horario').value = horario;
                document.getElementById('modal_punto_activo').checked = (parseInt(activo) === 1);
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
