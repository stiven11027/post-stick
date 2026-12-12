<?php
require_once __DIR__ . '/includes/header.php';

$msg = '';
$error = '';
$current_role = rol_actual();
$selected_role = (int)($_POST['rol_id'] ?? $_GET['rol_id'] ?? 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró. Intenta de nuevo.';
    } else {
        try {
            $role_check = $pdo->prepare('SELECT id,sucursal_id,tipo,puede_gestionar_roles FROM roles WHERE id = ?');
            $role_check->execute([$selected_role]);
            $role_row = $role_check->fetch();
            if (!$role_row || (!$current_role || (!es_master() && ((int)$role_row['sucursal_id'] !== (int)$current_role['sucursal_id'] || $role_row['tipo'] !== 'tienda' || (int)$role_row['puede_gestionar_roles'] === 1)))) {
                throw new RuntimeException('Rol inválido.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM rol_permisos WHERE rol_id = ?')->execute([$selected_role]);
            $selected_permissions = array_map('intval', $_POST['permisos'] ?? []);
            if (!es_master()) {
                $safe = $pdo->query("SELECT id FROM permisos WHERE clave IN ('dashboard.ver','pedidos.gestionar','productos.gestionar','catalogo.gestionar','clientes.ver','ventas.ver')")->fetchAll(PDO::FETCH_COLUMN);
                $selected_permissions = array_values(array_intersect($selected_permissions, array_map('intval', $safe)));
            }
            $insert = $pdo->prepare('INSERT INTO rol_permisos (rol_id, permiso_id) VALUES (?, ?)');
            foreach ($selected_permissions as $permission_id) {
                $insert->execute([$selected_role, $permission_id]);
            }
            if (es_master()) {
                $can_master = isset($_POST['puede_ver_panel_master']) ? 1 : 0;
                $pdo->prepare('UPDATE roles SET puede_ver_panel_master = ? WHERE id = ?')->execute([$can_master, $selected_role]);
            }
            $pdo->commit();
            $msg = 'Permisos guardados correctamente.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'No se pudieron guardar los permisos.';
        }
    }
}

$roles = es_master()
    ? $pdo->query('SELECT id, nombre, puede_ver_panel_master FROM roles ORDER BY id')->fetchAll()
    : (function () use ($pdo, $current_role) { $s = $pdo->prepare("SELECT id,nombre,puede_ver_panel_master FROM roles WHERE tipo='tienda' AND sucursal_id=? AND puede_gestionar_roles=0 ORDER BY nombre"); $s->execute([(int)$current_role['sucursal_id']]); return $s->fetchAll(); })();
$permissions = $pdo->query('SELECT id, clave, nombre FROM permisos ORDER BY id')->fetchAll();
$assigned_stmt = $pdo->prepare('SELECT permiso_id FROM rol_permisos WHERE rol_id = ?');
$assigned_stmt->execute([$selected_role]);
$assigned = array_map('intval', $assigned_stmt->fetchAll(PDO::FETCH_COLUMN));
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div><h1 class="display-6 font-heading mb-0">Panel de permisos 🛡️</h1><p class="text-muted">Define qué módulos puede utilizar cada rol.</p></div>
</div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card border-0 shadow-sm rounded-4 p-4">
    <form method="GET" class="mb-4">
        <label class="form-label font-heading">Rol</label>
        <div class="d-flex gap-2">
            <select name="rol_id" class="form-select rounded-3" onchange="this.form.submit()">
                <?php foreach ($roles as $role): ?><option value="<?= $role['id'] ?>" <?= $selected_role === (int)$role['id'] ? 'selected' : '' ?>><?= htmlspecialchars($role['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
    </form>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="rol_id" value="<?= $selected_role ?>">
        <?php if (es_master()): ?><div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="puede_ver_panel_master" id="canMaster" <?= !empty($roles[array_search($selected_role, array_column($roles, 'id'))]['puede_ver_panel_master']) ? 'checked' : '' ?>><label class="form-check-label" for="canMaster">Permitir acceso al Panel Master para este rol</label></div><?php endif; ?>
        <div class="row g-3">
            <?php foreach ($permissions as $permission): ?>
                <div class="col-md-6"><label class="form-check form-switch border rounded-3 p-3 ps-5"><input class="form-check-input" type="checkbox" name="permisos[]" value="<?= $permission['id'] ?>" <?= in_array((int)$permission['id'], $assigned, true) ? 'checked' : '' ?>><span class="form-check-label"><strong><?= htmlspecialchars($permission['nombre']) ?></strong><small class="d-block text-muted"><?= htmlspecialchars($permission['clave']) ?></small></span></label></div>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-danger rounded-pill px-5 mt-4" type="submit"><i class="fas fa-save me-2"></i>Guardar permisos</button>
    </form>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
