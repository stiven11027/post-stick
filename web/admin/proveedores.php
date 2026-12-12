<?php
require_once __DIR__ . '/includes/header.php';
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró.';
    } else {
        $action = $_POST['action'] ?? 'guardar';
        $id = (int)($_POST['id'] ?? 0);
        try {
            if ($action === 'estado' && $id > 0) {
                $stmt = $pdo->prepare('UPDATE proveedores SET activo = CASE WHEN activo = 1 THEN 0 ELSE 1 END WHERE id = ?');
                $stmt->execute([$id]);
                $msg = 'Estado del proveedor actualizado.';
            } elseif ($action === 'guardar') {
                $nombre = limpiar($_POST['nombre'] ?? '');
                $contacto = limpiar($_POST['contacto'] ?? '');
                $telefono = limpiar($_POST['telefono'] ?? '');
                $email = limpiar($_POST['email'] ?? '');
                if ($nombre === '') throw new RuntimeException('El nombre es obligatorio.');
                if ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE proveedores SET nombre = ?, contacto = ?, telefono = ?, email = ? WHERE id = ?');
                    $stmt->execute([$nombre, $contacto, $telefono, $email, $id]);
                    $msg = 'Proveedor actualizado correctamente.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO proveedores (nombre, contacto, telefono, email) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$nombre, $contacto, $telefono, $email]);
                    $msg = 'Proveedor creado correctamente.';
                }
            }
        } catch (Throwable $e) {
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el proveedor.';
        }
    }
}

$proveedores = $pdo->query('SELECT * FROM proveedores ORDER BY activo DESC, nombre')->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Proveedores 🚚</h1><p class="text-muted">Administra tus proveedores de productos e insumos.</p></div><button class="btn btn-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#providerModal" onclick="providerForm(null)"><i class="fas fa-plus me-1"></i> Nuevo proveedor</button></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden"><div class="table-responsive"><table class="table mb-0 align-middle"><thead class="bg-light"><tr><th class="ps-4">Proveedor</th><th>Contacto</th><th>Teléfono</th><th>Correo</th><th>Estado</th><th class="text-end pe-4">Acciones</th></tr></thead><tbody>
<?php foreach ($proveedores as $p): ?>
<tr><td class="ps-4 fw-bold"><?= htmlspecialchars($p['nombre']) ?></td><td><?= htmlspecialchars($p['contacto'] ?? '—') ?></td><td><?= htmlspecialchars($p['telefono'] ?? '—') ?></td><td><?= htmlspecialchars($p['email'] ?? '—') ?></td><td><span class="badge bg-<?= (int)$p['activo'] === 1 ? 'success' : 'secondary' ?> rounded-pill"><?= (int)$p['activo'] === 1 ? 'Activo' : 'Inactivo' ?></span></td><td class="text-end pe-4"><button class="btn btn-sm btn-outline-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#providerModal" data-provider='<?= htmlspecialchars(json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>' onclick="providerForm(this)">Editar</button><form method="POST" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="estado"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-<?= (int)$p['activo'] === 1 ? 'danger' : 'success' ?> rounded-pill"><?= (int)$p['activo'] === 1 ? 'Desactivar' : 'Activar' ?></button></form></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<div class="modal fade" id="providerModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0"><div class="modal-header bg-danger text-white"><h5 class="modal-title" id="providerModalTitle">Nuevo proveedor</h5><button class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><form method="POST"><div class="modal-body"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="guardar"><input type="hidden" name="id" id="providerId"><input name="nombre" id="providerNombre" class="form-control mb-3" placeholder="Nombre *" required><input name="contacto" id="providerContacto" class="form-control mb-3" placeholder="Persona de contacto"><input name="telefono" id="providerTelefono" class="form-control mb-3" placeholder="Teléfono"><input name="email" id="providerEmail" type="email" class="form-control" placeholder="Correo"></div><div class="modal-footer"><button class="btn btn-danger rounded-pill">Guardar proveedor</button></div></form></div></div></div>
<script>
function providerForm(button) {
    const data = button ? JSON.parse(button.dataset.provider) : null;
    document.getElementById('providerModalTitle').textContent = data ? 'Editar proveedor' : 'Nuevo proveedor';
    document.getElementById('providerId').value = data?.id ?? '';
    document.getElementById('providerNombre').value = data?.nombre ?? '';
    document.getElementById('providerContacto').value = data?.contacto ?? '';
    document.getElementById('providerTelefono').value = data?.telefono ?? '';
    document.getElementById('providerEmail').value = data?.email ?? '';
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
