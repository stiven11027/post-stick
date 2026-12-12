<?php
require_once __DIR__ . '/config/db.php';
if (!esta_autenticado()) { header('Location: login.php'); exit; }
$user_id = (int)$_SESSION['usuario_id'];
$stmt = $pdo->prepare('SELECT codigo, sellos, premios_entregados FROM tarjetas_fidelidad WHERE usuario_id = ? AND activa = 1 LIMIT 1');
$stmt->execute([$user_id]);
$tarjeta = $stmt->fetch();
$premios = [];
if ($tarjeta) {
    $stmt = $pdo->prepare('SELECT posicion, tipo, porcentaje, codigo, usado FROM tarjeta_premios WHERE tarjeta_id = (SELECT id FROM tarjetas_fidelidad WHERE usuario_id = ? LIMIT 1) ORDER BY posicion');
    $stmt->execute([$user_id]);
    foreach ($stmt->fetchAll() as $premio) $premios[(int)$premio['posicion']] = $premio;
}
$premiosPorPosicion = [5 => ['tipo' => 'descuento', 'porcentaje' => 15], 8 => ['tipo' => 'descuento', 'porcentaje' => 10], 9 => ['tipo' => 'gratis', 'porcentaje' => 0]];
include __DIR__ . '/includes/header.php';
?>
<style>
.digital-card{background:linear-gradient(135deg,#e94b68,#c91f43);color:#fff;border-radius:28px;box-shadow:0 18px 45px rgba(201,31,67,.25)}.digital-stamp{width:58px;height:58px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;border:3px solid rgba(255,255,255,.8);background:rgba(255,255,255,.15);font-size:1.1rem}.digital-stamp.active{background:#fff;color:#d9244b}.reward-box{background:#fff5f6;border:1px solid #ffd7df;border-radius:18px}
</style>
<main class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="font-heading mb-1">Mi tarjeta de sellos 🍓</h1><p class="text-muted mb-0">Cada compra avanza una posición. Toca un premio desbloqueado para ver tu código.</p></div><a href="perfil.php" class="btn btn-outline-danger rounded-pill">Mi perfil</a></div>
    <?php if (!$tarjeta): ?>
        <div class="alert alert-info rounded-4">Todavía no tienes una tarjeta de sellos. Se creará automáticamente al completar tu registro.</div>
    <?php else: $sellos = (int)$tarjeta['sellos']; ?>
        <div class="digital-card p-4 p-md-5 mb-4"><div class="d-flex justify-content-between align-items-start"><div><div class="small opacity-75">CLIENTE FIEL</div><div class="fs-2 fw-bold">Post Stick</div></div><div class="text-end"><div class="small opacity-75">MI CÓDIGO</div><div class="fs-4 fw-bold">#<?= htmlspecialchars($tarjeta['codigo']) ?></div></div></div><div class="text-center mt-4"><div class="display-5 fw-bold"><?= $sellos ?>/10</div><div>sellos acumulados</div></div><div class="d-flex justify-content-center gap-2 flex-wrap mt-4"><?php for ($i=1;$i<=10;$i++): $especial=$premiosPorPosicion[$i]??null; $premio=$premios[$i]??null; ?><div class="text-center"><span class="digital-stamp <?= $i <= $sellos ? 'active' : '' ?>" title="<?= $especial ? ($especial['tipo']==='gratis'?'Gratis':$especial['porcentaje'].'%') : 'Sello '.$i ?>"><i class="fas fa-stamp"></i></span><?php if($especial): ?><div class="small fw-bold mt-1"><?= $especial['tipo']==='gratis'?'Gratis':$especial['porcentaje'].'%' ?></div><?php endif; ?></div><?php endfor; ?></div></div>
        <?php if ($premios): ?><div class="row g-3"><div class="col-12"><h3 class="font-heading">Mis códigos desbloqueados</h3></div><?php foreach ($premios as $posicion => $premio): ?><div class="col-md-4"><div class="reward-box p-3 h-100"><div class="small text-muted">Posición <?= $posicion ?></div><h5 class="text-danger mb-2"><?= $premio['tipo'] === 'gratis' ? 'Fress Mini gratis' : (int)$premio['porcentaje'].'% de descuento' ?></h5><code class="fs-5"><?= htmlspecialchars($premio['codigo']) ?></code><?php if ((int)$premio['usado']): ?><div class="small text-muted mt-2">Código usado</div><?php else: ?><div class="small text-success mt-2">Disponible para usar</div><?php endif; ?></div></div><?php endforeach; ?></div><?php else: ?><div class="reward-box p-4 text-center text-muted"><i class="fas fa-gift fa-2x mb-2"></i><div>Tus premios aparecerán aquí cuando llegues a una posición especial.</div></div><?php endif; ?>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
