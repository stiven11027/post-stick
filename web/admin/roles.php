<?php
require_once __DIR__ . '/includes/header.php';
$msg = ''; $error = ''; $current_role = rol_actual(); $master = es_master(); $edit_id = (int)($_GET['editar'] ?? 0); $editing = null;
$branch_id = $master ? (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1) : (int)($current_role['sucursal_id'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró.';
    } else {
        $action = $_POST['action'] ?? 'crear';
        $role_id = (int)($_POST['role_id'] ?? 0);
        $nombre = limpiar($_POST['nombre'] ?? '');
        $selected = array_map('intval', $_POST['permisos'] ?? []);
        if (!$nombre) $error = 'El nombre del rol es obligatorio.';
        else {
            try {
                if ($action === 'editar') {
                    $target = $pdo->prepare("SELECT id FROM roles WHERE id=? AND tipo='tienda' AND sucursal_id=? AND puede_gestionar_roles=0");
                    $target->execute([$role_id, $branch_id]);
                    if (!$target->fetchColumn()) throw new RuntimeException('El rol no existe o está protegido.');
                    $pdo->prepare("UPDATE roles SET nombre=? WHERE id=? AND tipo='tienda' AND sucursal_id=?")->execute([$nombre, $role_id, $branch_id]);
                    $msg = 'Rol actualizado correctamente.'; $edit_id = 0;
                } else {
                    $pdo->beginTransaction();
                    $insert = $pdo->prepare("INSERT INTO roles (nombre,tipo,sucursal_id,puede_gestionar_roles) VALUES (?, 'tienda', ?, 0) RETURNING id");
                    $insert->execute([$nombre, $branch_id]);
                    $role_id = (int)$insert->fetchColumn();
                    // Un rol creado dentro de una tienda nunca puede recibir permisos de configuración global.
                    $allowed = $pdo->query("SELECT id FROM permisos WHERE clave NOT IN ('configuracion.gestionar','roles.gestionar')")->fetchAll(PDO::FETCH_COLUMN);
                    $allowed = array_map('intval', $allowed);
                    $grant = $pdo->prepare('INSERT INTO rol_permisos (rol_id,permiso_id) VALUES (?,?)');
                    foreach ($selected as $permission_id) if (in_array($permission_id, $allowed, true)) $grant->execute([$role_id, $permission_id]);
                    $pdo->commit(); $msg = 'Rol de tienda creado correctamente.';
                }
            } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el rol.'; }
        }
    }
}
$branches = $master ? $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll() : [];
$editQuery = $pdo->prepare("SELECT id,nombre FROM roles WHERE id=? AND tipo='tienda' AND sucursal_id=? AND puede_gestionar_roles=0");
$editQuery->execute([$edit_id, $branch_id]); $editing = $editQuery->fetch() ?: null;
$roles_stmt = $pdo->prepare("SELECT id,nombre,tipo,sucursal_id,puede_gestionar_roles FROM roles WHERE tipo='tienda' AND sucursal_id=? ORDER BY nombre");
$roles_stmt->execute([$branch_id]); $roles = $roles_stmt->fetchAll();
$permissions = $pdo->query("SELECT id,clave,nombre FROM permisos WHERE clave NOT IN ('configuracion.gestionar','roles.gestionar') ORDER BY id")->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Roles de tienda 👥</h1><p class="text-muted">Crea perfiles limitados para el personal de cada sucursal.</p></div></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?><?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($master): ?><form method="GET" class="mb-3"><label class="form-label font-heading">Sucursal</label><select name="sucursal_id" class="form-select rounded-pill" onchange="this.form.submit()"><?php foreach($branches as $branch): ?><option value="<?=$branch['id']?>" <?=$branch_id===(int)$branch['id']?'selected':''?>><?=htmlspecialchars($branch['nombre'])?></option><?php endforeach; ?></select></form><?php endif; ?>
<div class="card border-0 shadow-sm rounded-4 p-4"><h5 class="font-heading text-danger"><?=$editing?'Editar rol':'Nuevo rol para la tienda'?></h5><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="<?=$editing?'editar':'crear'?>"><input type="hidden" name="role_id" value="<?=($editing['id']??0)?>"><input type="hidden" name="sucursal_id" value="<?=$branch_id?>"><input name="nombre" class="form-control rounded-3 mb-3" placeholder="Ej. Cajero, Vendedor, Bodega" value="<?=htmlspecialchars($editing['nombre']??'')?>" required><?php if(!$editing): ?><div class="row g-2 mb-3"><?php foreach($permissions as $permission): ?><div class="col-md-6"><label class="form-check form-switch border rounded-3 p-2 ps-5"><input class="form-check-input" type="checkbox" name="permisos[]" value="<?=$permission['id']?>"><span class="form-check-label small"><?=htmlspecialchars($permission['nombre'])?></span></label></div><?php endforeach; ?></div><?php endif; ?><button class="btn btn-danger rounded-pill px-4"><?=$editing?'Guardar cambios':'Crear rol'?></button><?php if($editing): ?><a href="roles.php?sucursal_id=<?=$branch_id?>" class="btn btn-outline-secondary rounded-pill px-4 ms-2">Cancelar</a><?php endif; ?></form></div>
<div class="card border-0 shadow-sm rounded-4 mt-4 overflow-hidden"><div class="card-header bg-white"><h5 class="font-heading mb-0">Roles existentes</h5></div><div class="table-responsive"><table class="table mb-0"><thead class="bg-light"><tr><th class="ps-4">Rol</th><th>Tipo</th><th>Permisos asignados</th><th></th></tr></thead><tbody><?php foreach($roles as $role): $count=$pdo->prepare('SELECT COUNT(*) FROM rol_permisos WHERE rol_id=?');$count->execute([$role['id']]); ?><tr><td class="ps-4 fw-bold"><?=htmlspecialchars($role['nombre'])?></td><td>Tiendas</td><td><?=$count->fetchColumn()?></td><td class="text-end pe-3"><?php if(!(int)$role['puede_gestionar_roles']): ?><a class="btn btn-sm btn-outline-danger rounded-pill" href="roles.php?editar=<?=$role['id']?>&sucursal_id=<?=$branch_id?>">Editar</a><?php else: ?><span class="text-muted small">Protegido</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
