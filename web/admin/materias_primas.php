<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/../includes/inventario_materias.php';

$msg = ''; $error = '';
$master = es_master();
$branchScope = sucursal_actual_id();
$selectedBranch = $master ? (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1) : (int)$branchScope;
$actorId = (int)($_SESSION['usuario_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if (!$master && $selectedBranch !== (int)$branchScope) throw new RuntimeException('No puedes modificar otra sucursal.');
            if (in_array($action, ['entrada', 'desperdicio'], true)) {
                $matterId = (int)($_POST['materia_prima_id'] ?? 0);
                $grams = (float)($_POST['cantidad_gramos'] ?? 0);
                if ($matterId < 1 || $grams <= 0) throw new RuntimeException('Indica la materia prima y una cantidad válida en gramos.');
                $provider = (int)($_POST['proveedor_id'] ?? 0) ?: null;
                $cost = $_POST['costo'] === '' ? null : max(0, (float)$_POST['costo']);
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO inventario_materias_primas (materia_prima_id,sucursal_id) VALUES (?,?) ON CONFLICT DO NOTHING')->execute([$matterId, $selectedBranch]);
                $q = $pdo->prepare('SELECT stock_gramos FROM inventario_materias_primas WHERE materia_prima_id=? AND sucursal_id=? FOR UPDATE');
                $q->execute([$matterId, $selectedBranch]); $before = $q->fetchColumn();
                if ($before === false) throw new RuntimeException('Materia prima no encontrada.');
                $before = (float)$before;
                $after = $action === 'entrada' ? $before + $grams : $before - $grams;
                if ($after < 0) throw new RuntimeException('No hay suficiente materia prima para registrar el desperdicio.');
                $pdo->prepare('UPDATE inventario_materias_primas SET stock_gramos=? WHERE materia_prima_id=? AND sucursal_id=?')->execute([$after, $matterId, $selectedBranch]);
                $pdo->prepare('INSERT INTO inventario_materia_movimientos (materia_prima_id,sucursal_id,tipo,cantidad_gramos,stock_anterior,stock_nuevo,proveedor_id,costo,usuario_id,motivo) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$matterId,$selectedBranch,$action==='entrada'?'entrada':'desperdicio',$grams,$before,$after,$provider,$cost,$actorId,limpiar($_POST['motivo'] ?? '')]);
                $pdo->commit();
                evaluar_alerta_materia_prima($matterId, $selectedBranch, $actorId);
                $msg = $action === 'entrada' ? 'Entrada registrada.' : 'Desperdicio registrado.';
            } elseif ($action === 'editar_movimiento') {
                $movementId = (int)($_POST['movimiento_id'] ?? 0);
                $grams = (float)($_POST['cantidad_gramos'] ?? 0);
                $provider = (int)($_POST['proveedor_id'] ?? 0) ?: null;
                $cost = ($_POST['costo'] ?? '') === '' ? null : max(0, (float)$_POST['costo']);
                $pdo->beginTransaction();
                editar_movimiento_materia_prima($pdo, $movementId, $grams, $provider, $cost,
                    limpiar($_POST['motivo'] ?? ''), $actorId, $master, $branchScope);
                $pdo->commit();
                $msg = 'Movimiento corregido y auditado.';
            } elseif (in_array($action, ['cerrar_alerta', 'reabrir_alerta'], true)) {
                $alertId = (int)($_POST['alerta_id'] ?? 0);
                $check = $pdo->prepare('SELECT sucursal_id FROM inventario_alertas WHERE id=?'); $check->execute([$alertId]); $alertBranch = $check->fetchColumn();
                if (!$alertBranch || (!$master && (int)$alertBranch !== (int)$branchScope)) throw new RuntimeException('Alerta no encontrada.');
                cerrar_alerta_materia_prima($alertId, $actorId, $action === 'reabrir_alerta');
                $msg = $action === 'reabrir_alerta' ? 'Alerta reabierta y visible en el panel.' : 'Alerta cerrada.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el movimiento.';
        }
    }
}

$branches = $master ? $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll() : $pdo->prepare('SELECT id,nombre FROM sucursales WHERE id=?');
if (!$master) { $branches->execute([(int)$branchScope]); $branches = $branches->fetchAll(); }
$matters = $pdo->query('SELECT id,nombre FROM materias_primas WHERE activo=1 ORDER BY nombre')->fetchAll();
$providers = $pdo->query('SELECT id,nombre FROM proveedores WHERE activo=1 ORDER BY nombre')->fetchAll();
$stockQ = $pdo->prepare('SELECT m.id,m.nombre,COALESCE(i.stock_gramos,0) stock_gramos,COALESCE(i.minimo_gramos,0) minimo_gramos FROM materias_primas m LEFT JOIN inventario_materias_primas i ON i.materia_prima_id=m.id AND i.sucursal_id=? WHERE m.activo=1 ORDER BY m.nombre');
$stockQ->execute([$selectedBranch]); $stock = $stockQ->fetchAll();
$movementQ = $pdo->prepare("SELECT mv.id,mv.tipo,mv.cantidad_gramos,mv.costo,mv.fecha_creacion,m.nombre materia_nombre,COALESCE(u.nombre,'Sistema') usuario_nombre FROM inventario_materia_movimientos mv JOIN materias_primas m ON m.id=mv.materia_prima_id LEFT JOIN usuarios u ON u.id=mv.usuario_id WHERE mv.sucursal_id=? AND mv.tipo IN ('entrada','desperdicio') AND mv.pedido_id IS NULL ORDER BY mv.fecha_creacion DESC LIMIT 30");
$movementQ->execute([$selectedBranch]); $movements = $movementQ->fetchAll();
$alertSql = "SELECT a.*,m.nombre materia_nombre,s.nombre sucursal_nombre FROM inventario_alertas a JOIN materias_primas m ON m.id=a.materia_prima_id JOIN sucursales s ON s.id=a.sucursal_id WHERE a.estado='abierta'" . ($master ? '' : ' AND a.sucursal_id=' . (int)$branchScope) . ' ORDER BY a.abierta_en DESC';
$alerts = $pdo->query($alertSql)->fetchAll();
$closedSql = "SELECT a.*,m.nombre materia_nombre,s.nombre sucursal_nombre FROM inventario_alertas a JOIN materias_primas m ON m.id=a.materia_prima_id JOIN sucursales s ON s.id=a.sucursal_id WHERE a.estado='cerrada'" . ($master ? '' : ' AND a.sucursal_id=' . (int)$branchScope) . ' ORDER BY a.cerrada_en DESC LIMIT 25';
$closedAlerts = $pdo->query($closedSql)->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Materias primas ⚖️</h1><p class="text-muted">Controla fresa y demás insumos en gramos, con alertas por sucursal.</p></div></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($master): ?><form method="GET" class="mb-3"><label class="form-label">Sucursal</label><select name="sucursal_id" class="form-select rounded-pill" onchange="this.form.submit()"><?php foreach($branches as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $selectedBranch===(int)$b['id']?'selected':'' ?>><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
<div class="row g-4">
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4 overflow-hidden"><div class="card-header bg-white p-3"><h5 class="mb-0 font-heading">Existencias</h5></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-3">Materia prima</th><th>Stock</th><th>Mínimo</th><th>Estado</th></tr></thead><tbody><?php foreach($stock as $item): $low=(float)$item['stock_gramos'] <= (float)$item['minimo_gramos']; ?><tr><td class="ps-3 fw-semibold"><?=htmlspecialchars($item['nombre'])?></td><td><?=number_format((float)$item['stock_gramos'],0,',','.')?> g</td><td><?=number_format((float)$item['minimo_gramos'],0,',','.')?> g</td><td><span class="badge rounded-pill <?=$low?'bg-danger':'bg-success'?>"><?=$low?'Stock bajo':'Disponible'?></span></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4 p-4"><h5 class="font-heading mb-3">Registrar movimiento</h5><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="sucursal_id" value="<?=$selectedBranch?>"><select name="materia_prima_id" class="form-select mb-3" required><option value="">Materia prima...</option><?php foreach($matters as $m): ?><option value="<?=$m['id']?>"><?=htmlspecialchars($m['nombre'])?></option><?php endforeach; ?></select><select name="action" class="form-select mb-3"><option value="entrada">Registrar entrada</option><option value="desperdicio">Registrar desperdicio</option></select><input type="number" name="cantidad_gramos" min="0.001" step="0.001" class="form-control mb-3" placeholder="Cantidad en gramos" required><select name="proveedor_id" class="form-select mb-3"><option value="">Proveedor (opcional)</option><?php foreach($providers as $p): ?><option value="<?=$p['id']?>"><?=htmlspecialchars($p['nombre'])?></option><?php endforeach; ?></select><input type="number" name="costo" min="0" step="0.01" class="form-control mb-3" placeholder="Costo opcional"><input name="motivo" class="form-control mb-3" placeholder="Motivo opcional"><button class="btn btn-danger rounded-pill w-100">Guardar movimiento</button></form></div></div>
</div>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4 border-bottom"><h5 class="font-heading mb-1">Últimas entradas y desperdicios</h5><p class="text-muted mb-0">Puedes corregir cualquier movimiento de tu sucursal; la corrección exige motivo y queda auditada.</p></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Fecha</th><th>Materia</th><th>Tipo</th><th>Cantidad</th><th>Registró</th><th class="text-end pe-4">Acción</th></tr></thead><tbody><?php if(!$movements): ?><tr><td colspan="6" class="text-center text-muted p-4">No hay movimientos manuales.</td></tr><?php else: foreach($movements as $mv): ?><tr><td class="ps-4"><?=htmlspecialchars(date('d/m/Y H:i',strtotime($mv['fecha_creacion'])))?></td><td><?=htmlspecialchars($mv['materia_nombre'])?></td><td><span class="badge <?=$mv['tipo']==='entrada'?'bg-success':'bg-warning text-dark'?>"><?=htmlspecialchars(ucfirst($mv['tipo']))?></span></td><td><?=number_format((float)$mv['cantidad_gramos'],3,',','.')?> g</td><td><?=htmlspecialchars($mv['usuario_nombre'])?></td><td class="text-end pe-4"><details><summary class="btn btn-sm btn-outline-danger rounded-pill d-inline-block">Editar</summary><form method="POST" class="mt-2 text-start" style="min-width:260px"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="editar_movimiento"><input type="hidden" name="movimiento_id" value="<?=$mv['id']?>"><input type="hidden" name="sucursal_id" value="<?=$selectedBranch?>"><input type="number" name="cantidad_gramos" min="0.001" step="0.001" value="<?=htmlspecialchars((string)$mv['cantidad_gramos'])?>" class="form-control form-control-sm mb-1" required><input type="number" name="costo" min="0" step="0.01" value="<?=htmlspecialchars((string)($mv['costo'] ?? ''))?>" class="form-control form-control-sm mb-1" placeholder="Costo"><input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo obligatorio" required><button class="btn btn-sm btn-danger w-100">Guardar corrección</button></form></details></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4 border-bottom"><h5 class="font-heading mb-1">Alertas abiertas</h5><p class="text-muted mb-0">Se muestran en este panel al entrar en nivel bajo. El cierre y la reapertura son manuales.</p></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Materia prima</th><th>Sucursal</th><th>Desde</th><th class="text-end pe-4">Acción</th></tr></thead><tbody><?php if(!$alerts): ?><tr><td colspan="4" class="text-center text-muted p-4">No hay alertas abiertas.</td></tr><?php else: foreach($alerts as $a): ?><tr><td class="ps-4 fw-semibold"><?=htmlspecialchars($a['materia_nombre'])?></td><td><?=htmlspecialchars($a['sucursal_nombre'])?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($a['abierta_en'])))?></td><td class="text-end pe-4"><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="alerta_id" value="<?=$a['id']?>"><input type="hidden" name="sucursal_id" value="<?=$a['sucursal_id']?>"><input type="hidden" name="action" value="cerrar_alerta"><button class="btn btn-sm btn-outline-danger rounded-pill">Cerrar alerta</button></form></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4 border-bottom"><h5 class="font-heading mb-1">Alertas cerradas</h5><p class="text-muted mb-0">Puedes reabrirlas sin motivo; volverán a aparecer en el panel.</p></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Materia prima</th><th>Sucursal</th><th>Cerrada</th><th class="text-end pe-4">Acción</th></tr></thead><tbody><?php if(!$closedAlerts): ?><tr><td colspan="4" class="text-center text-muted p-4">No hay alertas cerradas.</td></tr><?php else: foreach($closedAlerts as $a): ?><tr><td class="ps-4 fw-semibold"><?=htmlspecialchars($a['materia_nombre'])?></td><td><?=htmlspecialchars($a['sucursal_nombre'])?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($a['cerrada_en'])))?></td><td class="text-end pe-4"><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><input type="hidden" name="alerta_id" value="<?=$a['id']?>"><input type="hidden" name="sucursal_id" value="<?=$a['sucursal_id']?>"><input type="hidden" name="action" value="reabrir_alerta"><button class="btn btn-sm btn-outline-warning rounded-pill">Reabrir alerta</button></form></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
