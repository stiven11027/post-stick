<?php
require_once __DIR__ . '/includes/header.php';
$msg = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) $error = 'La sesión del formulario expiró.';
    else try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'eliminar') {
            $table = ($_POST['tipo_receta'] ?? '') === 'producto' ? 'recetas_materias_primas' : 'recetas_componentes';
            $pdo->prepare("DELETE FROM {$table} WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
            $msg = 'Receta eliminada.';
        } elseif ($action === 'producto') {
            $product=(int)($_POST['producto_id']??0); $matter=(int)($_POST['materia_prima_id']??0); $grams=(float)($_POST['gramos_por_unidad']??0);
            if (!$product||!$matter||$grams<=0) throw new RuntimeException('Completa producto, materia prima y gramos.');
            $pdo->prepare('INSERT INTO recetas_materias_primas(producto_id,materia_prima_id,gramos_por_unidad) VALUES(?,?,?) ON CONFLICT(producto_id,materia_prima_id) DO UPDATE SET gramos_por_unidad=EXCLUDED.gramos_por_unidad')->execute([$product,$matter,$grams]);
            $msg='Receta del producto guardada.';
        } elseif ($action === 'componente') {
            $type=(string)($_POST['componente_tipo']??''); $component=(int)($_POST['componente_id']??0); $matter=(int)($_POST['materia_prima_id']??0); $grams=(float)($_POST['gramos_por_unidad']??0);
            if (!in_array($type,['salsa','topping','adicion'],true)||!$component||!$matter||$grams<=0) throw new RuntimeException('Completa componente, materia prima y gramos.');
            $pdo->prepare('INSERT INTO recetas_componentes(componente_tipo,componente_id,materia_prima_id,gramos_por_unidad) VALUES(?,?,?,?) ON CONFLICT(componente_tipo,componente_id,materia_prima_id) DO UPDATE SET gramos_por_unidad=EXCLUDED.gramos_por_unidad')->execute([$type,$component,$matter,$grams]);
            $msg='Receta del componente guardada.';
        }
    } catch (Throwable $e) { $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la receta.'; }
}
$csrf=htmlspecialchars($_SESSION['csrf_token']);
$products=$pdo->query('SELECT id,nombre,tamano FROM productos WHERE activo=1 ORDER BY nombre')->fetchAll();
$matters=$pdo->query('SELECT id,nombre,unidad FROM materias_primas WHERE activo=1 ORDER BY nombre')->fetchAll();
$salsas=$pdo->query('SELECT id,nombre FROM salsas WHERE activo=1 ORDER BY nombre')->fetchAll();
$toppings=$pdo->query('SELECT id,nombre FROM toppings WHERE activo=1 ORDER BY nombre')->fetchAll();
$adiciones=$pdo->query('SELECT id,nombre FROM adiciones WHERE activo=1 ORDER BY nombre')->fetchAll();
$productRecipes=$pdo->query('SELECT r.id,p.nombre producto,m.nombre materia_prima,r.gramos_por_unidad FROM recetas_materias_primas r JOIN productos p ON p.id=r.producto_id JOIN materias_primas m ON m.id=r.materia_prima_id ORDER BY p.nombre,m.nombre')->fetchAll();
$componentRecipes=$pdo->query("SELECT r.id,r.componente_tipo,COALESCE(s.nombre,t.nombre,a.nombre) componente,m.nombre materia_prima,r.gramos_por_unidad FROM recetas_componentes r JOIN materias_primas m ON m.id=r.materia_prima_id LEFT JOIN salsas s ON r.componente_tipo='salsa' AND s.id=r.componente_id LEFT JOIN toppings t ON r.componente_tipo='topping' AND t.id=r.componente_id LEFT JOIN adiciones a ON r.componente_tipo='adicion' AND a.id=r.componente_id ORDER BY r.componente_tipo,componente,m.nombre")->fetchAll();
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Recetas de inventario 🧪</h1><p class="text-muted">Define los gramos que se descuentan al entregar cada pedido.</p></div></div>
<?php if($msg):?><div class="alert alert-success rounded-3"><?=htmlspecialchars($msg)?></div><?php endif;?><?php if($error):?><div class="alert alert-danger rounded-3"><?=htmlspecialchars($error)?></div><?php endif;?>
<div class="row g-4"><div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 p-4"><h5 class="font-heading">Producto base</h5><form method="POST"><input type="hidden" name="csrf_token" value="<?=$csrf?>"><input type="hidden" name="action" value="producto"><select name="producto_id" class="form-select mb-3" required><option value="">Producto...</option><?php foreach($products as $p):?><option value="<?=$p['id']?>"><?=htmlspecialchars($p['nombre'].' · '.$p['tamano'])?></option><?php endforeach;?></select><select name="materia_prima_id" class="form-select mb-3" required><option value="">Materia prima...</option><?php foreach($matters as $m):?><option value="<?=$m['id']?>"><?=htmlspecialchars($m['nombre'])?></option><?php endforeach;?></select><div class="input-group mb-3"><input name="gramos_por_unidad" type="number" min="0.001" step="0.001" class="form-control" placeholder="Gramos por unidad" required><span class="input-group-text">g</span></div><button class="btn btn-danger rounded-pill">Guardar receta</button></form></div></div>
<div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 p-4"><h5 class="font-heading">Salsa, topping o adición</h5><form method="POST"><input type="hidden" name="csrf_token" value="<?=$csrf?>"><input type="hidden" name="action" value="componente"><select name="componente_tipo" id="componentType" class="form-select mb-3" onchange="loadComponents()"><option value="salsa">Salsa</option><option value="topping">Topping</option><option value="adicion">Adición</option></select><select name="componente_id" id="componentId" class="form-select mb-3" required></select><select name="materia_prima_id" class="form-select mb-3" required><option value="">Materia prima...</option><?php foreach($matters as $m):?><option value="<?=$m['id']?>"><?=htmlspecialchars($m['nombre'])?></option><?php endforeach;?></select><div class="input-group mb-3"><input name="gramos_por_unidad" type="number" min="0.001" step="0.001" class="form-control" placeholder="Gramos por unidad" required><span class="input-group-text">g</span></div><button class="btn btn-danger rounded-pill">Guardar receta</button></form></div></div></div>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4"><h5 class="font-heading">Recetas de productos</h5><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Producto</th><th>Materia prima</th><th>Consumo</th><th></th></tr></thead><tbody><?php foreach($productRecipes as $r):?><tr><td><?=htmlspecialchars($r['producto'])?></td><td><?=htmlspecialchars($r['materia_prima'])?></td><td><?=number_format((float)$r['gramos_por_unidad'],3,',','.')?> g</td><td class="text-end"><form method="POST"><input type="hidden" name="csrf_token" value="<?=$csrf?>"><input type="hidden" name="action" value="eliminar"><input type="hidden" name="tipo_receta" value="producto"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn btn-sm btn-outline-danger">Eliminar</button></form></td></tr><?php endforeach;?></tbody></table></div></div></div>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4"><h5 class="font-heading">Recetas de componentes</h5><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Tipo</th><th>Componente</th><th>Materia prima</th><th>Consumo</th><th></th></tr></thead><tbody><?php foreach($componentRecipes as $r):?><tr><td><?=htmlspecialchars(ucfirst($r['componente_tipo']))?></td><td><?=htmlspecialchars($r['componente']??'—')?></td><td><?=htmlspecialchars($r['materia_prima'])?></td><td><?=number_format((float)$r['gramos_por_unidad'],3,',','.')?> g</td><td class="text-end"><form method="POST"><input type="hidden" name="csrf_token" value="<?=$csrf?>"><input type="hidden" name="action" value="eliminar"><input type="hidden" name="tipo_receta" value="componente"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn btn-sm btn-outline-danger">Eliminar</button></form></td></tr><?php endforeach;?></tbody></table></div></div></div>
<script>
const components={salsa:<?=json_encode($salsas,JSON_UNESCAPED_UNICODE)?>,topping:<?=json_encode($toppings,JSON_UNESCAPED_UNICODE)?>,adicion:<?=json_encode($adiciones,JSON_UNESCAPED_UNICODE)?>};
function loadComponents(){const type=document.getElementById('componentType').value;const select=document.getElementById('componentId');select.innerHTML='<option value="">Componente...</option>'+(components[type]||[]).map(x=>`<option value="${x.id}">${x.nombre}</option>`).join('');}loadComponents();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
