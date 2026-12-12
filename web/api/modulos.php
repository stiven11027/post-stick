<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();
$roleScopeStmt = $pdo->prepare('SELECT tipo,sucursal_id FROM roles WHERE id=?');
$roleScopeStmt->execute([(int)$user['rol_id']]);
$roleScope = $roleScopeStmt->fetch() ?: [];
$isMaster = ($roleScope['tipo'] ?? '') === 'master' || (int)$user['rol_id'] === 1;
$branchScope = (int)($roleScope['sucursal_id'] ?? 0);
$module = strtolower(trim((string)($_GET['modulo'] ?? '')));
$permissionByModule = [
    'dashboard' => 'dashboard.ver', 'pos' => 'pedidos.gestionar', 'mesas' => 'pedidos.gestionar',
    'pedidos' => 'pedidos.gestionar',
    'inventario' => 'productos.gestionar', 'productos' => 'productos.gestionar',
    'proveedores' => 'catalogo.gestionar', 'usuarios' => 'usuarios.gestionar',
    'clientes' => 'clientes.ver', 'roles' => 'roles.gestionar', 'ventas' => 'ventas.ver',
    'configuracion' => 'configuracion.gestionar',
    'salsas' => 'catalogo.gestionar', 'toppings' => 'catalogo.gestionar',
    'puntos_recogida' => 'catalogo.gestionar',
    'adiciones' => 'catalogo.gestionar', 'variantes' => 'productos.gestionar',
    'materias_primas' => 'inventario.materias.gestionar', 'recetas' => 'recetas.gestionar',
];
if (isset($permissionByModule[$module])) api_require_permission($user, $permissionByModule[$module]);
$items = [];
$summary = [];
try {
    if ($module === 'dashboard') {
        $dashboardScope = $isMaster ? '' : ' AND sucursal_id=' . $branchScope;
        $ventasHoy = $pdo->query("SELECT COALESCE(SUM(total), 0) FROM pedidos WHERE DATE(fecha_creacion) = CURRENT_DATE AND estado <> 'Cancelado'{$dashboardScope}")->fetchColumn();
        $pedidosHoy = $pdo->query("SELECT COUNT(*) FROM pedidos WHERE DATE(fecha_creacion) = CURRENT_DATE AND estado <> 'Cancelado'{$dashboardScope}")->fetchColumn();
        $ventasMes = $pdo->query("SELECT COALESCE(SUM(total), 0) FROM pedidos WHERE DATE_TRUNC('month', fecha_creacion) = DATE_TRUNC('month', CURRENT_DATE) AND estado <> 'Cancelado'{$dashboardScope}")->fetchColumn();
        $summary = [
            'productos' => (int)$pdo->query('SELECT COUNT(*) FROM productos WHERE activo = 1')->fetchColumn(),
            'ventas_hoy' => (float)$ventasHoy,
            'pedidos' => (int)$pedidosHoy,
            'clientes' => $isMaster ? (int)$pdo->query('SELECT COUNT(*) FROM usuarios WHERE rol_id = 2')->fetchColumn() : (int)$pdo->query('SELECT COUNT(DISTINCT usuario_id) FROM pedidos WHERE usuario_id IS NOT NULL AND sucursal_id=' . $branchScope)->fetchColumn(),
            'ventas_mes' => (float)$ventasMes,
        ];
        $sales = $pdo->query("SELECT DATE(fecha_creacion) AS fecha, COALESCE(SUM(total), 0) AS total FROM pedidos WHERE fecha_creacion >= CURRENT_DATE - INTERVAL '6 days' AND estado <> 'Cancelado'{$dashboardScope} GROUP BY DATE(fecha_creacion) ORDER BY fecha")->fetchAll();
        $recent = $pdo->query("SELECT p.numero_pedido, p.total, p.estado, p.fecha_creacion, COALESCE('Mesa ' || m.numero, 'Para llevar') AS mesa FROM pedidos p LEFT JOIN mesas m ON m.id = p.mesa_id WHERE 1=1{$dashboardScope} ORDER BY p.fecha_creacion DESC LIMIT 3")->fetchAll();
        api_json(['modulo' => $module, 'resumen' => $summary, 'ventas_7_dias' => $sales, 'pedidos_recientes' => $recent]);
    } elseif ($module === 'productos') {
        $stockJoin = $isMaster ? '' : ' LEFT JOIN inventario_sucursal si ON si.producto_id=p.id AND si.sucursal_id=' . $branchScope;
        $stockSelect = $isMaster ? 'p.stock_actual' : 'COALESCE(si.stock_actual,p.stock_actual)';
        $items = $pdo->query('SELECT p.id,p.nombre,p.tamano,p.descripcion,p.precio_base AS precio,p.precio_base,p.costo,p.imagen,' . $stockSelect . ' AS stock_actual,' . ($isMaster ? 'p.stock_minimo' : 'COALESCE(si.stock_minimo,p.stock_minimo)') . ' AS stock_minimo,p.max_salsas,p.max_toppings_clasicos,p.max_toppings_especiales,p.activo FROM productos p' . $stockJoin . ' ORDER BY p.nombre')->fetchAll();
        foreach ($items as &$item) $item['imagen'] = imagen_url_publica($item['imagen']);
        unset($item);
    } elseif ($module === 'personalizar') {
        $stmt = $pdo->query('SELECT id, nombre, tamano, precio_base AS precio, imagen, stock_actual, max_salsas, max_toppings_clasicos, max_toppings_especiales FROM productos WHERE activo = 1 ORDER BY nombre');
        $items = $stmt->fetchAll();
        foreach ($items as &$item) $item['imagen'] = imagen_url_publica($item['imagen']);
        unset($item);
    } elseif ($module === 'pedidos') {
        if ($isMaster) {
            $items = $pdo->query("SELECT p.id,p.numero_pedido,p.estado,p.total,p.fecha_creacion,p.nombre_cliente,p.email_cliente,p.telefono_cliente,p.tipo_entrega,p.modo_local,p.mesa_id,m.numero AS mesa_numero,p.fecha_recogida,p.hora_recogida,p.pago_confirmado FROM pedidos p LEFT JOIN mesas m ON m.id=p.mesa_id ORDER BY p.fecha_creacion DESC LIMIT 100")->fetchAll();
        } else {
            $scope = $pdo->prepare("SELECT sucursal_id FROM roles WHERE id=?"); $scope->execute([$user['rol_id']]); $branch = $scope->fetchColumn();
            $stmt = $pdo->prepare("SELECT p.id,p.numero_pedido,p.estado,p.total,p.fecha_creacion,p.nombre_cliente,p.email_cliente,p.telefono_cliente,p.tipo_entrega,p.modo_local,p.mesa_id,m.numero AS mesa_numero,p.fecha_recogida,p.hora_recogida,p.pago_confirmado FROM pedidos p LEFT JOIN mesas m ON m.id=p.mesa_id WHERE p.sucursal_id=? ORDER BY p.fecha_creacion DESC LIMIT 100"); $stmt->execute([(int)$branch]); $items = $stmt->fetchAll();
        }
    } elseif ($module === 'inventario') {
        $inventoryJoin = $isMaster ? '' : ' LEFT JOIN inventario_sucursal i ON i.producto_id=p.id AND i.sucursal_id=' . $branchScope;
        $inventoryStock = $isMaster ? 'p.stock_actual' : 'COALESCE(i.stock_actual,p.stock_actual)';
        $inventoryMin = $isMaster ? 'p.stock_minimo' : 'COALESCE(i.stock_minimo,p.stock_minimo)';
        $items = $pdo->query('SELECT p.id,p.nombre,p.tamano,' . $inventoryStock . ' AS stock_actual,' . $inventoryMin . ' AS stock_minimo,p.activo FROM productos p' . $inventoryJoin . ' ORDER BY stock_actual ASC,p.nombre')->fetchAll();
    } elseif ($module === 'materias_primas') {
        $matterJoin = $isMaster ? '' : ' AND i.sucursal_id=' . $branchScope;
        $items = $pdo->query('SELECT m.id,m.nombre,m.unidad,COALESCE(SUM(i.stock_gramos),0) stock_gramos FROM materias_primas m LEFT JOIN inventario_materias_primas i ON i.materia_prima_id=m.id' . $matterJoin . ' WHERE m.activo=1 GROUP BY m.id,m.nombre,m.unidad ORDER BY m.nombre')->fetchAll();
        $movementSql = "SELECT mv.id,mv.materia_prima_id,mv.tipo,mv.cantidad_gramos,mv.proveedor_id,mv.costo,mv.motivo,mv.fecha_creacion,
                m.nombre AS materia_prima,u.nombre AS usuario_nombre,pr.nombre AS proveedor_nombre,s.nombre AS sucursal_nombre
            FROM inventario_materia_movimientos mv
            JOIN materias_primas m ON m.id=mv.materia_prima_id
            LEFT JOIN usuarios u ON u.id=mv.usuario_id
            LEFT JOIN proveedores pr ON pr.id=mv.proveedor_id
            LEFT JOIN sucursales s ON s.id=mv.sucursal_id
            WHERE mv.tipo IN ('entrada','desperdicio') AND mv.pedido_id IS NULL";
        $movementParams = [];
        if (!$isMaster) {
            $scope = $pdo->prepare('SELECT sucursal_id FROM roles WHERE id=?');
            $scope->execute([$user['rol_id']]);
            $movementSql .= ' AND mv.sucursal_id=?';
            $movementParams[] = (int)$scope->fetchColumn();
        }
        $movementSql .= ' ORDER BY mv.fecha_creacion DESC,mv.id DESC LIMIT 30';
        $movementStmt = $pdo->prepare($movementSql);
        $movementStmt->execute($movementParams);
        $movimientos = $movementStmt->fetchAll();
    } elseif ($module === 'recetas') {
        $items = $pdo->query("SELECT r.id,'producto' tipo,p.nombre producto,m.nombre materia_prima,r.gramos_por_unidad FROM recetas_materias_primas r JOIN productos p ON p.id=r.producto_id JOIN materias_primas m ON m.id=r.materia_prima_id UNION ALL SELECT r.id,r.componente_tipo tipo,CASE r.componente_tipo WHEN 'salsa' THEN s.nombre WHEN 'topping' THEN t.nombre WHEN 'adicion' THEN a.nombre END producto,m.nombre materia_prima,r.gramos_por_unidad FROM recetas_componentes r JOIN materias_primas m ON m.id=r.materia_prima_id LEFT JOIN salsas s ON r.componente_tipo='salsa' AND s.id=r.componente_id LEFT JOIN toppings t ON r.componente_tipo='topping' AND t.id=r.componente_id LEFT JOIN adiciones a ON r.componente_tipo='adicion' AND a.id=r.componente_id ORDER BY 2,3,4")->fetchAll();
    } elseif ($module === 'proveedores') {
        $items = $pdo->query('SELECT id,nombre,contacto,telefono,email,activo FROM proveedores ORDER BY nombre')->fetchAll();
    } elseif ($module === 'salsas') {
        $items = $pdo->query('SELECT id,nombre,activo FROM salsas ORDER BY nombre')->fetchAll();
    } elseif ($module === 'toppings') {
        $items = $pdo->query('SELECT id,nombre,tipo,activo FROM toppings ORDER BY tipo,nombre')->fetchAll();
    } elseif ($module === 'puntos_recogida') {
        if ($isMaster) {
            $items = $pdo->query('SELECT p.id,p.sucursal_id,p.nombre,p.direccion,p.telefono,p.horario_atencion,p.activo,s.nombre AS sucursal_nombre FROM puntos_recogida p JOIN sucursales s ON s.id=p.sucursal_id ORDER BY s.nombre,p.nombre')->fetchAll();
        } else {
            $scope = $pdo->prepare('SELECT sucursal_id FROM roles WHERE id=?'); $scope->execute([$user['rol_id']]); $branch = (int)$scope->fetchColumn();
            $stmt = $pdo->prepare('SELECT p.id,p.sucursal_id,p.nombre,p.direccion,p.telefono,p.horario_atencion,p.activo,s.nombre AS sucursal_nombre FROM puntos_recogida p JOIN sucursales s ON s.id=p.sucursal_id WHERE p.sucursal_id=? ORDER BY p.nombre'); $stmt->execute([$branch]); $items = $stmt->fetchAll();
        }
    } elseif ($module === 'adiciones') {
        $items = $pdo->query('SELECT id,nombre,precio,activo FROM adiciones ORDER BY nombre')->fetchAll();
    } elseif ($module === 'variantes') {
        $items = $pdo->query('SELECT v.id,v.producto_id,v.nombre,v.precio_adicional,v.stock_actual,v.activo,p.nombre AS producto FROM producto_variantes v JOIN productos p ON p.id=v.producto_id ORDER BY p.nombre,v.nombre')->fetchAll();
    } elseif ($module === 'usuarios' || $module === 'clientes') {
        if ($module === 'clientes') {
            $sql = $isMaster ? 'SELECT id,nombre,email,telefono FROM usuarios WHERE rol_id=2 ORDER BY nombre' : 'SELECT DISTINCT u.id,u.nombre,u.email,u.telefono FROM usuarios u JOIN pedidos p ON p.usuario_id=u.id WHERE u.rol_id=2 AND p.sucursal_id=' . $branchScope . ' ORDER BY u.nombre';
        } else {
            $sql = $isMaster ? 'SELECT id,nombre,email,telefono,rol_id FROM usuarios ORDER BY nombre' : 'SELECT u.id,u.nombre,u.email,u.telefono,u.rol_id FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE r.tipo=\'tienda\' AND r.sucursal_id=' . $branchScope . ' ORDER BY u.nombre';
        }
        $items = $pdo->query($sql)->fetchAll();
    } elseif ($module === 'roles') {
        $items = $pdo->query($isMaster ? 'SELECT id,nombre,tipo FROM roles ORDER BY nombre' : 'SELECT id,nombre,tipo FROM roles WHERE tipo=\'tienda\' AND sucursal_id=' . $branchScope . ' ORDER BY nombre')->fetchAll();
    } elseif ($module === 'ventas') {
        $from = preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : date('Y-m-01');
        $to = preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : date('Y-m-d');
        $roleQ = $pdo->prepare('SELECT tipo,sucursal_id FROM roles WHERE id=?'); $roleQ->execute([$user['rol_id']]); $role = $roleQ->fetch() ?: [];
        $master = ($role['tipo'] ?? '') === 'master' || (int)$user['rol_id'] === 1;
        $branch = $master ? (int)($_GET['sucursal_id'] ?? 0) : (int)($role['sucursal_id'] ?? 0);
        $branchFilter = $branch > 0 ? ' AND sucursal_id=' . $branch : '';
        $productBranchFilter = $branch > 0 ? ' AND pe.sucursal_id=' . $branch : '';
        // El reporte móvil debe coincidir con Ventas en la web: solo ventas
        // pagadas y dentro del período por creación o confirmación de pago.
        $paidFilter = " AND COALESCE(pago_confirmado::text, '0') IN ('1', 't', 'true')";
        $period = " AND (fecha_creacion::date BETWEEN '" . $from . "'::date AND '" . $to . "'::date OR pago_confirmado_en::date BETWEEN '" . $from . "'::date AND '" . $to . "'::date)";
        $productPeriod = " AND (pe.fecha_creacion::date BETWEEN '" . $from . "'::date AND '" . $to . "'::date OR pe.pago_confirmado_en::date BETWEEN '" . $from . "'::date AND '" . $to . "'::date)";
        $items = $pdo->query("SELECT DATE(fecha_creacion) AS fecha, COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS total FROM pedidos WHERE estado <> 'Cancelado'{$paidFilter}{$branchFilter}{$period} GROUP BY DATE(fecha_creacion) ORDER BY fecha DESC LIMIT 90")->fetchAll();
        $products = $pdo->query("SELECT pd.producto_id, pd.nombre_producto, SUM(pd.cantidad) AS cantidad_vendida, SUM(pd.subtotal) AS ingresos FROM pedido_detalle pd JOIN pedidos pe ON pe.id=pd.pedido_id WHERE pe.estado <> 'Cancelado' AND COALESCE(pe.pago_confirmado::text, '0') IN ('1', 't', 'true'){$productBranchFilter}{$productPeriod} GROUP BY pd.producto_id,pd.nombre_producto ORDER BY cantidad_vendida DESC,pd.nombre_producto")->fetchAll();
        $branches = [];
        if ($master) {
            $branches = $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll();
        }
        api_json(['modulo'=>$module,'items'=>$items,'productos_vendidos'=>$products,'sucursales'=>$branches,'filtros'=>['desde'=>$from,'hasta'=>$to,'sucursal_id'=>$branch]]);
    } elseif ($module === 'mesas' || $module === 'pos') {
        $mesaScope = $isMaster ? '' : ' AND m.sucursal_id=' . $branchScope;
        $items = $pdo->query("SELECT m.id,m.numero,CASE WHEN EXISTS (SELECT 1 FROM pedidos p WHERE p.mesa_id=m.id AND p.estado NOT IN ('Entregado','Cancelado')) THEN 'ocupada' ELSE 'libre' END AS estado,m.capacidad,m.sucursal_id FROM mesas m WHERE m.activo=1{$mesaScope} ORDER BY m.numero")->fetchAll();
    } elseif ($module === 'configuracion') {
        $items = $pdo->query($isMaster ? 'SELECT id,nombre,direccion,telefono,activo FROM sucursales ORDER BY nombre' : 'SELECT id,nombre,direccion,telefono,activo FROM sucursales WHERE id=' . $branchScope)->fetchAll();
    } else {
        api_json(['error' => 'Módulo no encontrado.'], 404);
    }
    if ($module === 'pedidos' && $items) {
        $detailStmt = $pdo->prepare('SELECT d.id,d.nombre_producto,d.tamano_producto,d.cantidad FROM pedido_detalle d WHERE d.pedido_id=? ORDER BY d.id');
        $salsaStmt = $pdo->prepare('SELECT nombre_salsa FROM pedido_salsas WHERE detalle_id=? ORDER BY id');
        $toppingStmt = $pdo->prepare('SELECT nombre_topping FROM pedido_toppings WHERE detalle_id=? ORDER BY id');
        $adicionStmt = $pdo->prepare('SELECT nombre_adicion,cantidad,precio_unitario FROM pedido_adiciones WHERE detalle_id=? ORDER BY id');
        $replacementStmt = $pdo->prepare('SELECT r.id,r.detalle_id,r.estado,r.diferencia_total,p.nombre AS producto_nuevo FROM pedido_reemplazos r JOIN productos p ON p.id=r.producto_nuevo_id WHERE r.pedido_id=? ORDER BY r.id DESC');
        foreach ($items as &$order) {
            $detailStmt->execute([(int)$order['id']]);
            $order['detalles'] = $detailStmt->fetchAll();
            foreach ($order['detalles'] as &$detail) {
                $salsaStmt->execute([(int)$detail['id']]);
                $detail['salsas'] = $salsaStmt->fetchAll(PDO::FETCH_COLUMN);
                $toppingStmt->execute([(int)$detail['id']]);
                $detail['toppings'] = $toppingStmt->fetchAll(PDO::FETCH_COLUMN);
                $adicionStmt->execute([(int)$detail['id']]);
                $detail['adiciones'] = $adicionStmt->fetchAll();
            }
            unset($detail);
            $replacementStmt->execute([(int)$order['id']]); $order['reemplazos'] = $replacementStmt->fetchAll();
        }
        unset($order);
    }
    $options = [];
    if (in_array($module, ['inventario','variantes','recetas','pedidos'], true)) {
        $options['productos'] = $pdo->query('SELECT id,nombre FROM productos ORDER BY nombre')->fetchAll();
    }
    if ($module === 'materias_primas' || $module === 'recetas') {
        $options['materias_primas'] = $pdo->query('SELECT id,nombre,unidad FROM materias_primas WHERE activo=1 ORDER BY nombre')->fetchAll();
        $options['proveedores'] = $pdo->query('SELECT id,nombre FROM proveedores WHERE activo=1 ORDER BY nombre')->fetchAll();
        $options['salsas'] = $pdo->query('SELECT id,nombre FROM salsas WHERE activo=1 ORDER BY nombre')->fetchAll();
        $options['toppings'] = $pdo->query('SELECT id,nombre FROM toppings WHERE activo=1 ORDER BY nombre')->fetchAll();
        $options['adiciones'] = $pdo->query('SELECT id,nombre FROM adiciones WHERE activo=1 ORDER BY nombre')->fetchAll();
    }
    if (in_array($module, ['inventario','roles','configuracion','puntos_recogida'], true)) {
        if ($isMaster) {
            $options['sucursales'] = $pdo->query('SELECT id,nombre FROM sucursales WHERE activo=1 ORDER BY nombre')->fetchAll();
        } elseif ($branchScope > 0) {
            $branchOption = $pdo->prepare('SELECT id,nombre FROM sucursales WHERE id=? AND activo=1');
            $branchOption->execute([$branchScope]);
            $options['sucursales'] = $branchOption->fetchAll();
        } else {
            $options['sucursales'] = [];
        }
    }
    if ($module === 'usuarios') {
        if ($isMaster) {
            $options['roles'] = $pdo->query("SELECT id,nombre FROM roles WHERE tipo = 'tienda' ORDER BY nombre")->fetchAll();
        } else {
            $roleScope = $pdo->prepare("SELECT sucursal_id FROM roles WHERE id = ?");
            $roleScope->execute([$user['rol_id']]);
            $branch = (int)$roleScope->fetchColumn();
            $roleOptions = $pdo->prepare("SELECT id,nombre FROM roles WHERE tipo = 'tienda' AND sucursal_id = ? AND puede_gestionar_roles = 0 ORDER BY nombre");
            $roleOptions->execute([$branch]);
            $options['roles'] = $roleOptions->fetchAll();
        }
    }
    $response = ['modulo' => $module, 'resumen' => $summary, 'items' => $items, 'opciones' => $options];
    if ($module === 'materias_primas') $response['movimientos'] = $movimientos ?? [];
    api_json($response);
} catch (PDOException $e) {
    error_log('API módulo error: ' . $e->getMessage());
    api_json(['error' => 'No se pudo cargar este módulo.'], 500);
}
