<?php
require_once __DIR__ . '/includes/header.php';
$msg = ''; $error = '';
$selected_branch = es_master() ? (int)($_POST['sucursal_id'] ?? $_GET['sucursal_id'] ?? 1) : (int)(sucursal_actual_id() ?: 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) { $error = 'La sesión del formulario expiró.'; }
    else {
        $producto_id = (int)($_POST['producto_id'] ?? 0);
        $selected_branch = es_master() ? (int)($_POST['sucursal_id'] ?? 1) : (int)(sucursal_actual_id() ?: 0);
        $cantidad = (int)($_POST['cantidad'] ?? 0);
        $tipo = $_POST['tipo'] ?? 'entrada';
        $motivo = limpiar($_POST['motivo'] ?? '');
        if ($producto_id < 1 || $cantidad < 1 || !in_array($tipo, ['entrada','salida','ajuste'], true)) $error = 'Completa un movimiento válido.';
        elseif ($selected_branch < 1) $error = 'Tu usuario no tiene una sucursal asignada.';
        else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO inventario_sucursal (producto_id,sucursal_id,stock_actual,stock_minimo) SELECT id,?,stock_actual,stock_minimo FROM productos WHERE id = ? ON CONFLICT (producto_id, sucursal_id) DO NOTHING')->execute([$selected_branch,$producto_id]);
                $row = $pdo->prepare('SELECT stock_actual FROM inventario_sucursal WHERE producto_id = ? AND sucursal_id = ? FOR UPDATE'); $row->execute([$producto_id,$selected_branch]); $stock = $row->fetchColumn();
                if ($stock === false) throw new RuntimeException('Producto inexistente');
                $nuevo = $tipo === 'entrada' ? (int)$stock + $cantidad : ($tipo === 'salida' ? (int)$stock - $cantidad : $cantidad);
                if ($nuevo < 0) throw new RuntimeException('Stock insuficiente');
                $pdo->prepare('UPDATE inventario_sucursal SET stock_actual = ? WHERE producto_id = ? AND sucursal_id = ?')->execute([$nuevo,$producto_id,$selected_branch]);
                $pdo->prepare('INSERT INTO inventario_movimientos (producto_id,sucursal_id,tipo,cantidad,motivo,usuario_id) VALUES (?,?,?,?,?,?)')->execute([$producto_id,$selected_branch,$tipo,$cantidad,$motivo,$_SESSION['usuario_id'] ?? null]);
                $pdo->commit(); $msg = 'Movimiento registrado correctamente.';
            } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error = $e->getMessage() === 'Stock insuficiente' ? $e->getMessage() : 'No se pudo registrar el movimiento.'; }
        }
    }
}
$sucursales = es_master()
    ? $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll()
    : (function () use ($pdo) {
        $q = $pdo->prepare('SELECT id,nombre FROM sucursales WHERE activo=1 AND id=?');
        $q->execute([(int)sucursal_actual_id()]);
        return $q->fetchAll();
    })();
$product_stmt = $pdo->prepare('SELECT p.id,p.nombre,p.tamano,COALESCE(i.stock_actual,p.stock_actual) AS stock_actual,COALESCE(i.stock_minimo,p.stock_minimo) AS stock_minimo,COALESCE(i.revisar_disponibilidad,0) AS revisar_disponibilidad,p.imagen FROM productos p LEFT JOIN inventario_sucursal i ON i.producto_id=p.id AND i.sucursal_id=? ORDER BY p.nombre');
$product_stmt->execute([$selected_branch]); $productos = $product_stmt->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Inventario 📦</h1><p class="text-muted">Controla existencias y recibe alertas de bajo stock por sucursal.</p></div></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?><?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="GET" class="mb-3"><label class="form-label font-heading">Sucursal</label><select name="sucursal_id" class="form-select rounded-pill" onchange="this.form.submit()"><?php foreach($sucursales as $s):?><option value="<?=$s['id']?>" <?=$selected_branch===(int)$s['id']?'selected':''?>><?=htmlspecialchars($s['nombre'])?></option><?php endforeach;?></select></form>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Producto</th><th>Stock actual</th><th>Mínimo</th><th>Estado</th><th class="text-end pe-4">Movimiento</th></tr></thead><tbody>
<?php foreach ($productos as $p): $low = (int)$p['stock_actual'] <= (int)$p['stock_minimo']; ?><tr><td class="ps-4"><strong><?= htmlspecialchars($p['nombre']) ?></strong><div class="small text-muted"><?= htmlspecialchars($p['tamano']) ?></div></td><td class="fw-bold"><?= (int)$p['stock_actual'] ?></td><td><?= (int)$p['stock_minimo'] ?></td><td><?php if ((int)$p['revisar_disponibilidad'] === 1): ?><span class="badge rounded-pill bg-warning text-dark">Revisar disponibilidad</span><?php else: ?><span class="badge rounded-pill <?= $low ? 'bg-danger' : 'bg-success' ?>"><?= $low ? 'Stock bajo' : 'Disponible' ?></span><?php endif; ?></td><td class="text-end pe-4"><button class="btn btn-sm btn-outline-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#stockModal" data-product-id="<?= $p['id'] ?>" data-product-name="<?= htmlspecialchars($p['nombre'], ENT_QUOTES) ?>">Actualizar</button></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="modal fade" id="stockModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0"><div class="modal-header bg-danger text-white"><h5 class="modal-title">Movimiento de inventario</h5><button class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><form method="POST"><div class="modal-body"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="sucursal_id" value="<?=$selected_branch?>"><input type="hidden" name="producto_id" id="stockProducto"><label class="form-label">Producto</label><input class="form-control mb-3" id="stockNombre" readonly><label class="form-label">Tipo</label><select name="tipo" class="form-select mb-3"><option value="entrada">Entrada</option><option value="salida">Salida</option><option value="ajuste">Ajuste (cantidad final)</option></select><label class="form-label">Cantidad</label><input type="number" name="cantidad" min="1" class="form-control mb-3" required><label class="form-label">Motivo</label><input type="text" name="motivo" class="form-control"></div><div class="modal-footer"><button class="btn btn-danger rounded-pill">Guardar movimiento</button></div></form></div></div></div>
<script>document.getElementById('stockModal')?.addEventListener('show.bs.modal',e=>{const b=e.relatedTarget;document.getElementById('stockProducto').value=b.dataset.productId;document.getElementById('stockNombre').value=b.dataset.productName;});</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
