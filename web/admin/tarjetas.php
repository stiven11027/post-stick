<?php
require_once __DIR__ . '/includes/header.php';
$msg = '';
$error = '';
$premiosPorPosicion = [
    5 => ['tipo' => 'descuento', 'porcentaje' => 15],
    8 => ['tipo' => 'descuento', 'porcentaje' => 10],
    9 => ['tipo' => 'gratis', 'porcentaje' => 0],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificar_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'La sesión del formulario expiró.';
    } else {
        try {
            $action = $_POST['action'] ?? '';
            $tarjeta_id = (int)($_POST['tarjeta_id'] ?? 0);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT codigo, sellos FROM tarjetas_fidelidad WHERE id = ? AND activa = 1 FOR UPDATE');
            $stmt->execute([$tarjeta_id]);
            $row = $stmt->fetch();
            if (!$row) throw new RuntimeException('La tarjeta no existe o está inactiva.');
            $sellosAntes = (int)$row['sellos'];
            if ($action === 'agregar_sello') {
                if ((int)$row['sellos'] >= 10) throw new RuntimeException('Esta tarjeta ya tiene 10 sellos. Entrega primero la Fress Mini.');
                $posicion = (int)$row['sellos'] + 1;
                $pdo->prepare('UPDATE tarjetas_fidelidad SET sellos = sellos + 1 WHERE id = ?')->execute([$tarjeta_id]);
                if (isset($premiosPorPosicion[$posicion])) {
                    $premio = $premiosPorPosicion[$posicion];
                    $codigo = 'FRE-' . strtoupper(bin2hex(random_bytes(4)));
                    $pdo->prepare('INSERT INTO tarjeta_premios (tarjeta_id, posicion, tipo, porcentaje, codigo) VALUES (?, ?, ?, ?, ?) ON CONFLICT (tarjeta_id,posicion) DO UPDATE SET tipo=EXCLUDED.tipo,porcentaje=EXCLUDED.porcentaje,codigo=EXCLUDED.codigo,usado=0,fecha_creacion=CURRENT_TIMESTAMP')->execute([$tarjeta_id, $posicion, $premio['tipo'], $premio['porcentaje'], $codigo]);
                    $msg = $premio['tipo'] === 'gratis' ? 'Premio desbloqueado: código para una Fress Mini gratis.' : 'Premio desbloqueado: código de descuento del ' . $premio['porcentaje'] . '%.';
                } else {
                    $msg = 'Sello agregado a la tarjeta ' . $row['codigo'] . '.';
                }
            } elseif ($action === 'redimir') {
                if ((int)$row['sellos'] < 10) throw new RuntimeException('La tarjeta aún no tiene 10 sellos.');
                $pdo->prepare('UPDATE tarjetas_fidelidad SET sellos = 0, premios_entregados = premios_entregados + 1 WHERE id = ?')->execute([$tarjeta_id]);
                $msg = 'Premio Fress Mini entregado. La tarjeta volvió a cero sellos.';
            }
            if (in_array($action, ['agregar_sello', 'redimir'], true)) {
                $sellosDespues = $action === 'agregar_sello' ? $sellosAntes + 1 : 0;
                $pdo->prepare('INSERT INTO historial_sellos (tarjeta_id, cliente_id, empleado_id, accion, sellos_antes, sellos_despues) SELECT ?, usuario_id, ?, ?, ?, ? FROM tarjetas_fidelidad WHERE id = ?')->execute([$tarjeta_id, $_SESSION['usuario_id'] ?? null, $action, $sellosAntes, $sellosDespues, $tarjeta_id]);
            }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

$search = trim($_GET['q'] ?? '');
$term = '%' . $search . '%';
$list = $pdo->prepare("SELECT t.id, t.codigo, t.sellos, t.premios_entregados, u.nombre, u.email
    FROM tarjetas_fidelidad t JOIN usuarios u ON u.id = t.usuario_id
    WHERE (? = '' OR t.codigo ILIKE ? OR u.nombre ILIKE ? OR u.email ILIKE ?) ORDER BY u.nombre");
$list->execute([$search, $term, $term, $term]);
$tarjetas = $list->fetchAll();
$historial = [];
try {
    $historial = $pdo->query("SELECT h.fecha_creacion, h.accion, h.sellos_antes, h.sellos_despues, t.codigo AS tarjeta_codigo, cliente.nombre AS cliente_nombre, empleado.nombre AS empleado_nombre
        FROM historial_sellos h
        JOIN tarjetas_fidelidad t ON t.id = h.tarjeta_id
        JOIN usuarios cliente ON cliente.id = h.cliente_id
        LEFT JOIN usuarios empleado ON empleado.id = h.empleado_id
        ORDER BY h.fecha_creacion DESC LIMIT 100")->fetchAll();
} catch (PDOException $e) {
    error_log('Historial de sellos pendiente de migración: ' . $e->getMessage());
}
$premios = [];
foreach ($pdo->query('SELECT id, tarjeta_id, posicion, codigo FROM tarjeta_premios ORDER BY posicion')->fetchAll() as $p) {
    $premios[(int)$p['tarjeta_id']][(int)$p['posicion']] = $p;
}
?>
<style>
.loyalty-hero{background:linear-gradient(135deg,#fff1f3,#fff 65%);border:1px solid #ffd7dd}.loyalty-card{cursor:pointer;transition:.18s}.loyalty-card:hover{transform:translateY(-2px);box-shadow:0 .5rem 1.2rem rgba(190,35,55,.12)!important}.stamp{width:28px;height:28px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:.75rem;border:2px solid #e4364f;color:#e4364f;background:#fff}.stamp.active{background:#e4364f;color:#fff}
</style>
<div class="loyalty-hero rounded-4 p-4 p-lg-5 mb-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><div><div class="text-danger fw-semibold mb-2"><i class="fas fa-heart me-2"></i>Post Stick fidelidad</div><h1 class="display-6 font-heading mb-2">Tarjetas de sellos 🍓</h1><p class="text-muted mb-0">Busca al cliente, abre su tarjeta y registra el siguiente sello.</p></div><div class="text-center bg-white rounded-4 p-3 shadow-sm"><div class="display-6 text-danger fw-bold">10</div><div class="small text-muted">sellos = Fress Mini</div></div></div></div>
<?php if ($msg): ?><div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card border-0 shadow-sm rounded-4 p-3 mb-4"><form method="GET" class="row g-2 align-items-center"><div class="col-md"><div class="input-group input-group-lg"><span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-danger"></i></span><input name="q" value="<?= htmlspecialchars($search) ?>" class="form-control border-start-0" autofocus placeholder="Buscar por nombre, correo o código (ej. 2328)"></div></div><div class="col-md-auto"><button class="btn btn-danger btn-lg rounded-pill px-4">Buscar cliente</button></div><?php if ($search !== ''): ?><div class="col-md-auto"><a href="tarjetas.php" class="btn btn-outline-secondary btn-lg rounded-pill px-4">Limpiar</a></div><?php endif; ?></form></div>
<?php if (!$tarjetas): ?><div class="card border-0 shadow-sm rounded-4 p-5 text-center text-muted">No encontramos tarjetas para esta búsqueda.</div><?php else: ?><div class="row g-3">
<?php foreach ($tarjetas as $t): $sellos=(int)$t['sellos']; $premiosTarjeta=$premios[(int)$t['id']]??[]; ?>
<div class="col-md-6 col-xl-4"><div class="loyalty-card card border-0 shadow-sm rounded-4 h-100 p-4" data-bs-toggle="modal" data-bs-target="#tarjetaModal<?= (int)$t['id'] ?>"><div class="d-flex justify-content-between align-items-start mb-3"><div class="rounded-circle bg-danger-subtle text-danger p-3"><i class="fas fa-user"></i></div><span class="badge <?= $sellos>=10?'bg-success':'bg-warning text-dark' ?> rounded-pill"><?= $sellos ?>/10</span></div><h5 class="font-heading mb-1"><?= htmlspecialchars($t['nombre']) ?></h5><div class="small text-muted mb-3"><?= htmlspecialchars($t['email']) ?></div><div class="d-flex gap-1 flex-wrap mb-3"><?php for($i=1;$i<=10;$i++): ?><?php $especial=$premiosPorPosicion[$i]??null; ?><span class="stamp <?= $i<=$sellos?'active':'' ?>" title="<?= $especial?($especial['tipo']==='gratis'?'Gratis':$especial['porcentaje'].'%'):'Sello '.$i ?>"><i class="fas fa-stamp"></i></span><?php endfor; ?></div><div class="d-flex justify-content-between align-items-center mt-auto"><strong class="text-danger">#<?= htmlspecialchars($t['codigo']) ?></strong><span class="btn btn-sm btn-outline-danger rounded-pill">Abrir tarjeta</span></div></div></div>
<div class="modal fade" id="tarjetaModal<?= (int)$t['id'] ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-0 rounded-4 overflow-hidden"><div class="modal-header bg-danger text-white border-0"><div><div class="small opacity-75">Tarjeta de sellos</div><h5 class="modal-title mb-0"><?= htmlspecialchars($t['nombre']) ?></h5></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><div class="d-flex justify-content-between align-items-center mb-4"><div><div class="small text-muted">Código de tarjeta</div><div class="fs-3 fw-bold text-danger">#<?= htmlspecialchars($t['codigo']) ?></div></div><div class="text-end"><div class="small text-muted">Premios entregados</div><strong><?= (int)$t['premios_entregados'] ?></strong></div></div><div class="d-flex justify-content-center gap-2 flex-wrap mb-4"><?php for($i=1;$i<=10;$i++): ?><?php $especial=$premiosPorPosicion[$i]??null; $premio=$premiosTarjeta[$i]??null; ?><div class="text-center"><span class="stamp <?= $i<=$sellos?'active':'' ?>" style="width:36px;height:36px"><i class="fas fa-stamp"></i></span><?php if($especial): ?><div class="small fw-bold text-danger mt-1"><?= $especial['tipo']==='gratis'?'Gratis':$especial['porcentaje'].'%' ?></div><?php endif; ?><?php if($premio): ?><button type="button" class="btn btn-link btn-sm p-0 text-success" data-bs-toggle="collapse" data-bs-target="#codigo<?= (int)$premio['id'] ?>">Ver código</button><div class="collapse" id="codigo<?= (int)$premio['id'] ?>"><code><?= htmlspecialchars($premio['codigo']) ?></code></div><?php endif; ?></div><?php endfor; ?></div><?php if($sellos<10): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="agregar_sello"><input type="hidden" name="tarjeta_id" value="<?= (int)$t['id'] ?>"><button class="btn btn-danger btn-lg rounded-pill w-100"><i class="fas fa-stamp me-2"></i>Colocar sello <?= $sellos+1 ?>/10</button></form><?php else: ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="redimir"><input type="hidden" name="tarjeta_id" value="<?= (int)$t['id'] ?>"><button class="btn btn-success btn-lg rounded-pill w-100"><i class="fas fa-gift me-2"></i>Entregar Fress Mini y reiniciar</button></form><?php endif; ?></div></div></div></div>
<?php endforeach; ?></div><?php endif; ?>
<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4"><div class="p-4 border-bottom"><h4 class="font-heading mb-1">Historial de sellos</h4><p class="text-muted mb-0">Consulta qué empleado realizó cada operación y en qué tarjeta.</p></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th class="ps-4">Fecha</th><th>Empleado</th><th>Cliente</th><th>Tarjeta</th><th>Operación</th><th class="pe-4">Sellos</th></tr></thead><tbody><?php if (!$historial): ?><tr><td colspan="6" class="text-center text-muted p-4">Todavía no hay operaciones registradas.</td></tr><?php else: foreach ($historial as $h): ?><tr><td class="ps-4 small"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($h['fecha_creacion']))) ?></td><td><?= htmlspecialchars($h['empleado_nombre'] ?? 'Sistema') ?></td><td><?= htmlspecialchars($h['cliente_nombre']) ?></td><td class="fw-semibold text-danger">#<?= htmlspecialchars($h['tarjeta_codigo']) ?></td><td><?= $h['accion'] === 'redimir' ? 'Premio redimido' : 'Sello colocado' ?></td><td class="pe-4"><?= (int)$h['sellos_antes'] ?> → <?= (int)$h['sellos_despues'] ?></td></tr><?php endforeach; endif; ?></tbody></table></div></div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
