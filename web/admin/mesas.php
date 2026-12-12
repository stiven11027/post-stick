<?php
require_once __DIR__ . '/includes/header.php';
$msg = '';
$error = '';
$selected_branch = es_master() ? (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1) : (int)(sucursal_actual_id() ?: 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró.';
    } else {
        $mesa_id = (int)($_POST['mesa_id'] ?? 0);
        if ($mesa_id > 0) {
            try {
                $pdo->beginTransaction();
                $mesa = $pdo->prepare('SELECT id FROM mesas WHERE id = ? AND sucursal_id = ? AND activo = 1 FOR UPDATE');
                $mesa->execute([$mesa_id, $selected_branch]);
                if (!$mesa->fetchColumn()) throw new RuntimeException('La mesa no existe o está inactiva.');
                $open = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE mesa_id = ? AND sucursal_id = ? AND estado NOT IN ('Entregado', 'Cancelado')");
                $open->execute([$mesa_id, $selected_branch]);
                if ((int)$open->fetchColumn() > 0) throw new RuntimeException('No se puede cerrar la mesa. Primero marca sus pedidos como entregados o cancelados.');
                $pdo->prepare("UPDATE mesas SET estado = 'libre' WHERE id = ?")->execute([$mesa_id]);
                $pdo->commit();
                $msg = 'Mesa cerrada correctamente.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo cerrar la mesa.';
            }
        }
    }
}
$mesaStmt = $pdo->prepare("SELECT m.*,CASE WHEN EXISTS (SELECT 1 FROM pedidos p WHERE p.mesa_id=m.id AND p.sucursal_id=m.sucursal_id AND p.estado NOT IN ('Entregado','Cancelado')) THEN 'ocupada' ELSE 'libre' END AS estado_calculado FROM mesas m WHERE m.activo=1 AND m.sucursal_id=? ORDER BY m.numero");
$mesaStmt->execute([$selected_branch]);
$mesas = $mesaStmt->fetchAll();
foreach ($mesas as &$mesa) $mesa['estado'] = $mesa['estado_calculado'];
unset($mesa);
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Mesas 🍽️</h1><p class="text-muted">Consulta y cierra mesas después de completar la cuenta.</p></div></div>
<?php if (es_master()): ?><form method="GET" class="mb-3"><label class="form-label font-heading">Sucursal</label><select name="sucursal_id" class="form-select rounded-pill" onchange="this.form.submit()"><?php $branches=$pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll(); foreach($branches as $branch): ?><option value="<?= (int)$branch['id'] ?>" <?= $selected_branch===(int)$branch['id']?'selected':'' ?>><?= htmlspecialchars($branch['nombre']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="row g-4"><?php foreach ($mesas as $mesa): ?><div class="col-6 col-md-3"><div class="card border-0 shadow-sm rounded-4 text-center p-4"><div class="display-6">🪑</div><h5 class="font-heading">Mesa <?= (int)$mesa['numero'] ?></h5><span class="badge <?= $mesa['estado'] === 'ocupada' ? 'bg-danger' : 'bg-success' ?> rounded-pill mb-3"><?= htmlspecialchars(ucfirst($mesa['estado'])) ?></span><a href="pos.php?mesa_id=<?= (int)$mesa['id'] ?>" class="btn btn-danger btn-sm rounded-pill mb-2">Tomar pedido</a><?php if ($mesa['estado'] === 'ocupada'): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="mesa_id" value="<?= (int)$mesa['id'] ?>"><button class="btn btn-outline-danger btn-sm rounded-pill">Cerrar mesa</button></form><?php endif; ?></div></div><?php endforeach; ?></div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
