<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../includes/inventario_materias.php';
require_once __DIR__ . '/../includes/pedido_inventario.php';
require_once __DIR__ . '/../includes/pedido_flujo.php';
require_once __DIR__ . '/../includes/resend_mailer.php';
$actor = api_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_json(['error' => 'Usa POST.'], 405);
$body = api_body();
$module = strtolower(trim((string)($body['modulo'] ?? '')));
$action = strtolower(trim((string)($body['accion'] ?? 'guardar')));
$permission = [
    'productos'=>'productos.gestionar','proveedores'=>'catalogo.gestionar','salsas'=>'catalogo.gestionar',
    'toppings'=>'catalogo.gestionar','adiciones'=>'catalogo.gestionar','variantes'=>'productos.gestionar',
    'inventario'=>'productos.gestionar','usuarios'=>'usuarios.gestionar','roles'=>'roles.gestionar',
    'sucursales'=>'configuracion.gestionar','puntos_recogida'=>'catalogo.gestionar','pedidos'=>'pedidos.gestionar',
    'materias_primas'=>'inventario.materias.gestionar',
    'recetas'=>'recetas.gestionar',
];
if (!isset($permission[$module])) api_json(['error' => 'Módulo no válido.'], 404);
api_require_permission($actor, $permission[$module]);
$id = (int)($body['id'] ?? 0);
$text = static fn(string $key, string $default=''): string => trim((string)($body[$key] ?? $default));
$positive = static fn(string $key, int $default=0): int => max(0, (int)($body[$key] ?? $default));
$roleStmt=$pdo->prepare('SELECT tipo,sucursal_id FROM roles WHERE id=?'); $roleStmt->execute([$actor['rol_id']]); $actorRole=$roleStmt->fetch() ?: [];
$master = ($actorRole['tipo'] ?? '') === 'master' || (int)$actor['rol_id'] === 1;
$branchScope = $master ? null : (int)($actorRole['sucursal_id'] ?? 0);
try {
    if ($module === 'productos' && in_array($action, ['guardar', 'editar'], true)) {
        $name=$text('nombre'); $size=$text('tamano'); $price=(float)($body['precio_base']??0); $cost=max(0,(float)($body['costo']??0));
        $description=$text('descripcion'); $image=$text('imagen','assets/img/hero_fresas_crema.jpg');
        $maxSauces=$positive('max_salsas',1); $maxClassic=$positive('max_toppings_clasicos'); $maxSpecial=$positive('max_toppings_especiales'); $stockMin=$positive('stock_minimo',5);
        $limited=$positive('es_edicion_limitada')?1:0; $active=isset($body['activo'])?(int)(bool)$body['activo']:1;
        $from=$text('disponible_desde')?:null; $until=$text('disponible_hasta')?:null;
        if($name===''||$size===''||$price<=0) throw new RuntimeException('Completa nombre, tamaño y precio válido.');
        if($limited&&$from&&$until&&$until<$from) throw new RuntimeException('La fecha final no puede ser anterior a la inicial.');
        if($id){$s=$pdo->prepare('UPDATE productos SET nombre=?,tamano=?,descripcion=?,precio_base=?,costo=?,max_salsas=?,max_toppings_clasicos=?,max_toppings_especiales=?,imagen=?,stock_minimo=?,activo=?,es_edicion_limitada=?,disponible_desde=?,disponible_hasta=? WHERE id=?');$s->execute([$name,$size,$description,$price,$cost,$maxSauces,$maxClassic,$maxSpecial,$image,$stockMin,$active,$limited,$from,$until,$id]);}
        else{$s=$pdo->prepare('INSERT INTO productos(categoria_id,nombre,tamano,descripcion,precio_base,costo,max_salsas,max_toppings_clasicos,max_toppings_especiales,imagen,stock_minimo,activo,es_edicion_limitada,disponible_desde,disponible_hasta) VALUES(1,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$s->execute([$name,$size,$description,$price,$cost,$maxSauces,$maxClassic,$maxSpecial,$image,$stockMin,$active,$limited,$from,$until]);}
    } elseif ($module === 'productos' && $action === 'estado') {
        $pdo->prepare('UPDATE productos SET activo=CASE WHEN activo=1 THEN 0 ELSE 1 END WHERE id=?')->execute([$id]);
    } elseif ($module === 'productos' && $action === 'eliminar') {
        $pdo->prepare('UPDATE productos SET activo=0 WHERE id=?')->execute([$id]);
    } elseif ($module === 'proveedores') {
        if($action==='estado') $pdo->prepare('UPDATE proveedores SET activo=1-activo WHERE id=?')->execute([$id]);
        elseif(in_array($action, ['guardar', 'editar'], true)) { $name=$text('nombre'); if($name==='') throw new RuntimeException('El nombre es obligatorio.'); if($id)$pdo->prepare('UPDATE proveedores SET nombre=?,contacto=?,telefono=?,email=? WHERE id=?')->execute([$name,$text('contacto'),$text('telefono'),$text('email'),$id]); else $pdo->prepare('INSERT INTO proveedores(nombre,contacto,telefono,email) VALUES(?,?,?,?)')->execute([$name,$text('contacto'),$text('telefono'),$text('email')]); }
    } elseif ($module === 'salsas') {
        if($action==='estado') $pdo->prepare('UPDATE salsas SET activo=1-activo WHERE id=?')->execute([$id]);
        elseif($action==='eliminar') $pdo->prepare('UPDATE salsas SET activo=0 WHERE id=?')->execute([$id]);
        elseif(in_array($action, ['guardar', 'editar'], true)) { $name=$text('nombre'); if($name==='') throw new RuntimeException('Ingresa el nombre de la salsa.'); if($id)$pdo->prepare('UPDATE salsas SET nombre=?,activo=? WHERE id=?')->execute([$name,isset($body['activo'])?(int)(bool)$body['activo']:1,$id]); else $pdo->prepare('INSERT INTO salsas(nombre,activo) VALUES(?,?)')->execute([$name,isset($body['activo'])?(int)(bool)$body['activo']:1]); }
    } elseif ($module === 'toppings') {
        if($action==='estado') $pdo->prepare('UPDATE toppings SET activo=1-activo WHERE id=?')->execute([$id]);
        elseif($action==='eliminar') $pdo->prepare('UPDATE toppings SET activo=0 WHERE id=?')->execute([$id]);
        elseif(in_array($action, ['guardar', 'editar'], true)) { $name=$text('nombre'); $type=$text('tipo','clasico'); if($name===''||!in_array($type,['clasico','especial'],true)) throw new RuntimeException('Indica nombre y tipo válido.'); if($id)$pdo->prepare('UPDATE toppings SET nombre=?,tipo=?,activo=? WHERE id=?')->execute([$name,$type,isset($body['activo'])?(int)(bool)$body['activo']:1,$id]); else $pdo->prepare('INSERT INTO toppings(nombre,tipo,activo) VALUES(?,?,?)')->execute([$name,$type,isset($body['activo'])?(int)(bool)$body['activo']:1]); }
    } elseif ($module === 'puntos_recogida') {
        $pointId = $id;
        $pointBranch = $master ? max(1, $positive('sucursal_id', 1)) : $branchScope;
        if (!$pointBranch) throw new RuntimeException('No se pudo determinar la sucursal.');
        if ($action === 'estado' || $action === 'eliminar') {
            $sql = $action === 'eliminar' ? 'UPDATE puntos_recogida SET activo=0 WHERE id=?' : 'UPDATE puntos_recogida SET activo=1-activo WHERE id=?';
            $params = [$pointId];
            if (!$master) { $sql .= ' AND sucursal_id=?'; $params[] = $branchScope; }
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            if (!$stmt->rowCount()) throw new RuntimeException('El punto no existe o no pertenece a tu sucursal.');
        } elseif (in_array($action, ['guardar', 'editar'], true)) {
            $name=$text('nombre'); $address=$text('direccion'); $phone=$text('telefono'); $hours=$text('horario_atencion');
            if ($name==='' || $address==='' || $phone==='') throw new RuntimeException('Completa nombre, dirección y teléfono.');
            $active=isset($body['activo'])?(int)(bool)$body['activo']:1;
            if ($pointId) {
                $sql='UPDATE puntos_recogida SET sucursal_id=?,nombre=?,direccion=?,telefono=?,horario_atencion=?,activo=? WHERE id=?'; $params=[$pointBranch,$name,$address,$phone,$hours,$active,$pointId];
                if (!$master) { $sql.=' AND sucursal_id=?'; $params[]=$branchScope; }
                $stmt=$pdo->prepare($sql); $stmt->execute($params);
                if (!$stmt->rowCount()) throw new RuntimeException('El punto no existe o no pertenece a tu sucursal.');
            } else $pdo->prepare('INSERT INTO puntos_recogida(sucursal_id,nombre,direccion,telefono,horario_atencion,activo) VALUES(?,?,?,?,?,?)')->execute([$pointBranch,$name,$address,$phone,$hours,$active]);
        }
    } elseif ($module === 'adiciones') {
        if($action==='estado') $pdo->prepare('UPDATE adiciones SET activo=1-activo WHERE id=?')->execute([$id]);
        elseif($action==='eliminar') $pdo->prepare('UPDATE adiciones SET activo=0 WHERE id=?')->execute([$id]);
        elseif(in_array($action, ['guardar', 'editar'], true)) { $name=$text('nombre'); $price=(float)($body['precio']??-1); if($name===''||$price<0) throw new RuntimeException('Indica nombre y precio válido.'); if($id)$pdo->prepare('UPDATE adiciones SET nombre=?,precio=?,activo=? WHERE id=?')->execute([$name,$price,isset($body['activo'])?(int)(bool)$body['activo']:1,$id]); else $pdo->prepare('INSERT INTO adiciones(nombre,precio,activo) VALUES(?,?,?)')->execute([$name,$price,isset($body['activo'])?(int)(bool)$body['activo']:1]); }
    } elseif ($module === 'variantes') {
        if($action==='estado') $pdo->prepare('UPDATE producto_variantes SET activo=1-activo WHERE id=?')->execute([$id]);
        elseif($action==='eliminar') $pdo->prepare('UPDATE producto_variantes SET activo=0 WHERE id=?')->execute([$id]);
        elseif(in_array($action, ['guardar', 'editar'], true)) { $product=$positive('producto_id'); $name=$text('nombre'); $price=max(0,(float)($body['precio_adicional']??0)); if(!$product||$name==='') throw new RuntimeException('Selecciona producto y nombre.'); if($id)$pdo->prepare('UPDATE producto_variantes SET producto_id=?,nombre=?,precio_adicional=? WHERE id=?')->execute([$product,$name,$price,$id]); else $pdo->prepare('INSERT INTO producto_variantes(producto_id,nombre,precio_adicional) VALUES(?,?,?)')->execute([$product,$name,$price]); }
    } elseif ($module === 'inventario' && $action === 'ajustar') {
        $product=$positive('producto_id'); $branch=$master?$positive('sucursal_id',1):$branchScope; $qty=$positive('cantidad'); $type=$text('tipo','entrada');
        if(!$product||!$branch||!$qty||!in_array($type,['entrada','salida','ajuste'],true)) throw new RuntimeException('Completa un movimiento válido.');
        if(!$master && $branch!==$branchScope) api_json(['error'=>'No puedes modificar inventario fuera de tu sucursal.'],403);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO inventario_sucursal(producto_id,sucursal_id,stock_actual,stock_minimo) SELECT id,?,stock_actual,stock_minimo FROM productos WHERE id=? ON CONFLICT(producto_id,sucursal_id) DO NOTHING')->execute([$branch,$product]);
        $s=$pdo->prepare('SELECT stock_actual FROM inventario_sucursal WHERE producto_id=? AND sucursal_id=? FOR UPDATE'); $s->execute([$product,$branch]); $stock=$s->fetchColumn(); if($stock===false) throw new RuntimeException('Producto inexistente.');
        $new=$type==='entrada'?(int)$stock+$qty:($type==='salida'?(int)$stock-$qty:$qty); if($new<0) throw new RuntimeException('Stock insuficiente.');
        $pdo->prepare('UPDATE inventario_sucursal SET stock_actual=? WHERE producto_id=? AND sucursal_id=?')->execute([$new,$product,$branch]);
        $pdo->prepare('INSERT INTO inventario_movimientos(producto_id,sucursal_id,tipo,cantidad,motivo,usuario_id) VALUES(?,?,?,?,?,?)')->execute([$product,$branch,$type,$qty,$text('motivo'),$actor['id']]);
        $pdo->commit();
    } elseif ($module === 'materias_primas' && in_array($action, ['entrada', 'desperdicio'], true)) {
        $matterId = $positive('materia_prima_id');
        $branch = $master ? $positive('sucursal_id', 1) : $branchScope;
        $grams = (float)($body['cantidad_gramos'] ?? 0);
        $providerId = $positive('proveedor_id') ?: null;
        $cost = isset($body['costo']) && $body['costo'] !== '' ? max(0, (float)$body['costo']) : null;
        if (!$matterId || !$branch || $grams <= 0) throw new RuntimeException('Completa materia prima, sucursal y cantidad en gramos.');
        if (!$master && $branch !== $branchScope) api_json(['error' => 'No puedes modificar otra sucursal.'], 403);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO inventario_materias_primas (materia_prima_id,sucursal_id) VALUES (?,?) ON CONFLICT (materia_prima_id,sucursal_id) DO NOTHING')->execute([$matterId, $branch]);
        $stockStmt = $pdo->prepare('SELECT stock_gramos FROM inventario_materias_primas WHERE materia_prima_id=? AND sucursal_id=? FOR UPDATE');
        $stockStmt->execute([$matterId, $branch]);
        $before = $stockStmt->fetchColumn();
        if ($before === false) throw new RuntimeException('Materia prima no encontrada.');
        $before = (float)$before;
        $after = $action === 'entrada' ? $before + $grams : $before - $grams;
        if ($after < 0) throw new RuntimeException('No hay suficiente materia prima.');
        $pdo->prepare('UPDATE inventario_materias_primas SET stock_gramos=? WHERE materia_prima_id=? AND sucursal_id=?')->execute([$after, $matterId, $branch]);
        $pdo->prepare('INSERT INTO inventario_materia_movimientos (materia_prima_id,sucursal_id,tipo,cantidad_gramos,stock_anterior,stock_nuevo,proveedor_id,costo,usuario_id,motivo) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$matterId, $branch, $action === 'entrada' ? 'entrada' : 'desperdicio', $grams, $before, $after, $providerId, $cost, $actor['id'], $text('motivo')]);
        $pdo->commit();
        evaluar_alerta_materia_prima($matterId, $branch, (int)$actor['id']);
    } elseif ($module === 'materias_primas' && $action === 'editar_movimiento') {
        $movementId = $positive('movimiento_id');
        $grams = (float)($body['cantidad_gramos'] ?? 0);
        $providerId = $positive('proveedor_id') ?: null;
        $cost = isset($body['costo']) && $body['costo'] !== '' ? max(0, (float)$body['costo']) : null;
        $pdo->beginTransaction();
        $result = editar_movimiento_materia_prima($pdo, $movementId, $grams, $providerId, $cost,
            $text('motivo'), (int)$actor['id'], $master, $branchScope);
        $pdo->commit();
        api_json(['ok' => true, 'movimiento' => $result]);
    } elseif ($module === 'materias_primas' && in_array($action, ['alerta_cerrar', 'alerta_reabrir'], true)) {
        $alertId = $positive('alerta_id');
        if (!$alertId) throw new RuntimeException('Alerta no válida.');
        $check = $pdo->prepare('SELECT a.sucursal_id, r.tipo FROM inventario_alertas a JOIN roles r ON r.id=? WHERE a.id=?');
        $check->execute([$actor['rol_id'], $alertId]);
        $alert = $check->fetch();
        if (!$alert) throw new RuntimeException('Alerta no encontrada.');
        if ($alert['tipo'] !== 'master' && (int)$alert['sucursal_id'] !== $branchScope) api_json(['error' => 'No puedes modificar alertas de otra sucursal.'], 403);
        cerrar_alerta_materia_prima($alertId, (int)$actor['id'], $action === 'alerta_reabrir');
    } elseif ($module === 'recetas' && in_array($action, ['guardar_producto', 'guardar_componente', 'eliminar_producto', 'eliminar_componente'], true)) {
        if (in_array($action, ['eliminar_producto', 'eliminar_componente'], true)) {
            if (!$id) throw new RuntimeException('Receta no válida.');
            $table = $action === 'eliminar_producto' ? 'recetas_materias_primas' : 'recetas_componentes';
            $pdo->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
        } elseif ($action === 'guardar_producto') {
            $product = $positive('producto_id'); $matter = $positive('materia_prima_id'); $grams = (float)($body['gramos_por_unidad'] ?? 0);
            if (!$product || !$matter || $grams <= 0) throw new RuntimeException('Completa producto, materia prima y gramos por unidad.');
            $pdo->prepare('INSERT INTO recetas_materias_primas(producto_id,materia_prima_id,gramos_por_unidad) VALUES(?,?,?) ON CONFLICT(producto_id,materia_prima_id) DO UPDATE SET gramos_por_unidad=EXCLUDED.gramos_por_unidad')->execute([$product,$matter,$grams]);
        } else {
            $type = $text('componente_tipo'); $component = $positive('componente_id'); $matter = $positive('materia_prima_id'); $grams = (float)($body['gramos_por_unidad'] ?? 0);
            if (!in_array($type, ['salsa','topping','adicion'], true) || !$component || !$matter || $grams <= 0) throw new RuntimeException('Completa componente, materia prima y gramos por unidad.');
            $pdo->prepare('INSERT INTO recetas_componentes(componente_tipo,componente_id,materia_prima_id,gramos_por_unidad) VALUES(?,?,?,?) ON CONFLICT(componente_tipo,componente_id,materia_prima_id) DO UPDATE SET gramos_por_unidad=EXCLUDED.gramos_por_unidad')->execute([$type,$component,$matter,$grams]);
        }
    } elseif ($module === 'usuarios' && $action === 'guardar') {
        $name=$text('nombre'); $email=strtolower($text('email')); $phone=$text('telefono'); $password=(string)($body['password']??''); $roleId=$positive('rol_id');
        $roleQ=$pdo->prepare('SELECT tipo,sucursal_id,puede_gestionar_roles FROM roles WHERE id=?'); $roleQ->execute([$roleId]); $targetRole=$roleQ->fetch();
        if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($phone)>40||strlen($password)<8||!$targetRole) throw new RuntimeException('Completa los datos y usa una contraseña de mínimo 8 caracteres.');
        if(!$master&&($targetRole['tipo']!=='tienda'||(int)$targetRole['sucursal_id']!==$branchScope||!empty($targetRole['puede_gestionar_roles']))) throw new RuntimeException('Solo puedes crear empleados de tu propia sucursal.');
        $emailCheck=$pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email)=LOWER(?) LIMIT 1'); $emailCheck->execute([$email]); if($emailCheck->fetchColumn()) throw new RuntimeException('Ese correo ya está registrado.');
        if($phone!==''){ $phoneCheck=$pdo->prepare("SELECT 1 FROM usuarios WHERE telefono=? AND BTRIM(telefono)<>'' LIMIT 1"); $phoneCheck->execute([$phone]); if($phoneCheck->fetchColumn()) throw new RuntimeException('Ese teléfono ya está registrado.'); }
        $pdo->prepare('INSERT INTO usuarios(rol_id,nombre,email,telefono,password,debe_cambiar_password) VALUES(?,?,?,?,?,1)')->execute([$roleId,$name,$email,$phone!==''?$phone:null,password_hash($password,PASSWORD_BCRYPT)]);
    } elseif ($module === 'usuarios' && $action === 'editar') {
        $name=$text('nombre'); $email=strtolower($text('email')); $phone=$text('telefono'); $roleId=$positive('rol_id'); $password=(string)($body['password']??'');
        $roleQ=$pdo->prepare('SELECT tipo,sucursal_id,puede_gestionar_roles FROM roles WHERE id=?'); $roleQ->execute([$roleId]); $targetRole=$roleQ->fetch();
        $existingQ=$pdo->prepare('SELECT u.id,r.tipo,r.sucursal_id,r.puede_gestionar_roles FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=?'); $existingQ->execute([$id]); $existing=$existingQ->fetch();
        if(!$id||!$existing||$name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($phone)>40||!$targetRole||($password!==''&&strlen($password)<8)) throw new RuntimeException('Revisa nombre, correo, teléfono, rol y contraseña.');
        if(!$master&&($existing['tipo']!=='tienda'||(int)$existing['sucursal_id']!==$branchScope||!empty($existing['puede_gestionar_roles']))) throw new RuntimeException('No puedes editar usuarios de otra sucursal.');
        if(!$master&&($targetRole['tipo']!=='tienda'||(int)$targetRole['sucursal_id']!==$branchScope||!empty($targetRole['puede_gestionar_roles']))) throw new RuntimeException('Solo puedes asignar empleados de tu propia sucursal.');
        $emailCheck=$pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email)=LOWER(?) AND id<>? LIMIT 1'); $emailCheck->execute([$email,$id]); if($emailCheck->fetchColumn()) throw new RuntimeException('Ese correo ya está registrado.');
        if($phone!==''){ $phoneCheck=$pdo->prepare("SELECT 1 FROM usuarios WHERE telefono=? AND BTRIM(telefono)<>'' AND id<>? LIMIT 1"); $phoneCheck->execute([$phone,$id]); if($phoneCheck->fetchColumn()) throw new RuntimeException('Ese teléfono ya está registrado.'); }
        $sql='UPDATE usuarios SET rol_id=?,nombre=?,email=?,telefono=?'; $params=[$roleId,$name,$email,$phone!==''?$phone:null];
        if($password!==''){ $sql.=',password=?,debe_cambiar_password=1'; $params[]=password_hash($password,PASSWORD_BCRYPT); }
        $sql.=' WHERE id=?'; $params[]=$id; $pdo->prepare($sql)->execute($params);
    } elseif ($module === 'roles' && $action === 'guardar') {
        $name=$text('nombre'); $branch=$master?$positive('sucursal_id',1):$branchScope;
        if($name===''||!$branch) throw new RuntimeException('Indica nombre y sucursal.');
        if(!$master&&$branch!==$branchScope) api_json(['error'=>'No puedes crear roles para otra sucursal.'],403);
        $pdo->beginTransaction();
        $s=$pdo->prepare("INSERT INTO roles(nombre,tipo,sucursal_id,puede_gestionar_roles) VALUES(?,'tienda',?,0) RETURNING id"); $s->execute([$name,$branch]); $roleId=(int)$s->fetchColumn();
        $allowed=$pdo->query("SELECT id FROM permisos WHERE clave NOT IN ('configuracion.gestionar','roles.gestionar')")->fetchAll(PDO::FETCH_COLUMN);
        $grant=$pdo->prepare('INSERT INTO rol_permisos(rol_id,permiso_id) VALUES(?,?)'); foreach($allowed as $permissionId)$grant->execute([$roleId,$permissionId]);
        $pdo->commit();
    } elseif ($module === 'roles' && $action === 'editar') {
        $name=$text('nombre'); if(!$id||$name==='') throw new RuntimeException('Indica un nombre de rol válido.');
        $roleCheck=$pdo->prepare("SELECT tipo,sucursal_id,puede_gestionar_roles FROM roles WHERE id=?"); $roleCheck->execute([$id]); $targetRole=$roleCheck->fetch();
        if (!$targetRole || $targetRole['tipo'] !== 'tienda' || (!$master && ((int)$targetRole['sucursal_id'] !== $branchScope || !empty($targetRole['puede_gestionar_roles'])))) {
            throw new RuntimeException('No puedes editar un rol de otra sucursal o protegido.');
        }
        $stmt=$pdo->prepare("UPDATE roles SET nombre=? WHERE id=? AND tipo='tienda'"); $stmt->execute([$name,$id]);
        if(!$stmt->rowCount()) throw new RuntimeException('No se encontró un rol editable.');
    } elseif ($module === 'sucursales' && in_array($action, ['guardar', 'editar'], true)) {
        if(!$master) api_require_permission($actor,'configuracion.gestionar');
        $name=$text('nombre'); if($name==='') throw new RuntimeException('El nombre es obligatorio.');
        if($id) $pdo->prepare('UPDATE sucursales SET nombre=?,direccion=?,telefono=? WHERE id=?')->execute([$name,$text('direccion'),$text('telefono'),$id]);
        else $pdo->prepare('INSERT INTO sucursales(nombre,direccion,telefono) VALUES(?,?,?)')->execute([$name,$text('direccion'),$text('telefono')]);
    } elseif ($module === 'sucursales' && $action === 'estado') {
        if(!$master) api_require_permission($actor,'configuracion.gestionar');
        $pdo->prepare('UPDATE sucursales SET activo=CASE WHEN activo=1 THEN 0 ELSE 1 END WHERE id=?')->execute([$id]);
    } elseif ($module === 'pedidos' && $action === 'solicitar_reemplazo') {
        $pdo->beginTransaction();
        $replacement = solicitar_reemplazo($pdo, $id, $positive('detalle_id'), $positive('producto_nuevo_id'), $text('motivo'), (int)$actor['id'], $master, $branchScope);
        $pdo->commit();
        $order = $replacement['pedido'];
        if (!empty($order['usuario_id'])) {
            $pdo->prepare('INSERT INTO notificaciones (usuario_id,pedido_id,titulo,mensaje) VALUES (?,?,?,?)')->execute([$order['usuario_id'],$id,'Reemplazo pendiente','Revisa y aprueba el reemplazo propuesto para tu pedido.']);
        }
        notificar_pedido_por_email($order, 'Reemplazo pendiente');
    } elseif ($module === 'pedidos' && $action === 'responder_reemplazo') {
        if (!$master) {
            $scopeCheck = $pdo->prepare('SELECT 1 FROM pedido_reemplazos r JOIN pedidos p ON p.id=r.pedido_id WHERE r.id=? AND p.sucursal_id=?');
            $scopeCheck->execute([$positive('reemplazo_id'), $branchScope]);
            if (!$scopeCheck->fetchColumn()) throw new RuntimeException('El reemplazo no pertenece a tu sucursal.');
        }
        $pdo->beginTransaction();
        $replacement = responder_reemplazo($pdo, $positive('reemplazo_id'), (int)$actor['id'], $text('decision'), null);
        $pdo->commit();
        notificar_pedido_por_email($replacement, 'Reemplazo ' . ($replacement['estado'] ?? 'respondido'));
    } elseif ($module === 'pedidos' && $action === 'estado') {
        $status=$text('estado'); $allowed=['Pendiente','Confirmado','Preparando','Listo para recoger','Entregado','Cancelado']; if(!in_array($status,$allowed,true)) throw new RuntimeException('Estado de pedido no válido.');
        $pdo->beginTransaction();
        cambiar_estado_pedido($pdo, $id, $status, $text('motivo_cancelacion'), (int)$actor['id'], $master, $branchScope);
        if ($status === 'Entregado') aplicar_inventario_entrega($pdo, $id, (int)$actor['id']);
        $order=$pdo->prepare('SELECT numero_pedido,nombre_cliente,email_cliente FROM pedidos WHERE id=?'); $order->execute([$id]); $orderData=$order->fetch();
        $pdo->commit();
        if ($orderData) notificar_pedido_por_email($orderData, $status);
    } elseif ($module === 'pedidos' && $action === 'confirmar_pago') {
        if (!$id) throw new RuntimeException('Pedido no válido.');
        $pdo->beginTransaction();
        $sql='UPDATE pedidos SET pago_confirmado=1,pago_confirmado_por=?,pago_confirmado_en=CURRENT_TIMESTAMP WHERE id=?'; $params=[(int)$actor['id'],$id];
        if(!$master){$sql.=' AND sucursal_id=?';$params[]=$branchScope;}
        $stmt=$pdo->prepare($sql); $stmt->execute($params);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('No se encontró el pedido o no pertenece a tu sucursal.');
        $order=$pdo->prepare('SELECT mesa_id,modo_local,estado,inventario_descontado FROM pedidos WHERE id=?'); $order->execute([$id]); $orderData=$order->fetch();
        if ($orderData && (int)($orderData['mesa_id'] ?? 0) > 0 && ($orderData['modo_local'] ?? '') === 'venta_rapida') {
            if ($orderData['estado'] !== 'Entregado') {
                cambiar_estado_pedido($pdo, $id, 'Entregado', '', (int)$actor['id'], $master, $branchScope);
            }
            if ((int)($orderData['inventario_descontado'] ?? 0) !== 1) {
                aplicar_inventario_entrega($pdo, $id, (int)$actor['id']);
            }
        }
        $pdo->commit();
        if (!empty($orderData)) {
            $emailOrder = $pdo->prepare('SELECT numero_pedido,nombre_cliente,email_cliente,estado FROM pedidos WHERE id=?');
            $emailOrder->execute([$id]);
            notificar_pedido_por_email($emailOrder->fetch() ?: [], 'Entregado');
        }
    } else throw new RuntimeException('Acción no válida para este módulo.');
    if($pdo->inTransaction()) $pdo->commit();
    api_json(['ok'=>true,'mensaje'=>'Cambios guardados.']);
} catch(Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    if(get_class($e)===RuntimeException::class) api_json(['error'=>$e->getMessage()],422);
    error_log('API gestión error: '.$e->getMessage());
    api_json(['error'=>'No se pudo guardar el cambio. Verifica los datos e inténtalo de nuevo.'],500);
}
