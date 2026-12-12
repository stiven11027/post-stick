<?php
require_once __DIR__ . '/includes/header.php'; $msg=''; $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verificar_csrf($_POST['csrf_token']??'')) $error='La sesión del formulario expiró.';
    else {
        $dir=__DIR__.'/../backups'; if(!is_dir($dir)) @mkdir($dir,0750,true);
        $file = $dir . '/pos_stic_' . date('Ymd_His') . '.sql';
        $port = defined('DB_PORT') ? (int)DB_PORT : 5432;
        $host = defined('DB_HOST') ? DB_HOST : 'localhost';
        $user = defined('DB_USER') ? DB_USER : 'post-stick';
        $db = defined('DB_NAME') ? DB_NAME : 'poststick_demo';
        $pass = defined('DB_PASS') ? DB_PASS : '';

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $command = 'set "PGPASSWORD=' . $pass . '" && pg_dump -h ' . escapeshellarg($host) . ' -p ' . $port . ' -U ' . escapeshellarg($user) . ' -d ' . escapeshellarg($db) . ' -f ' . escapeshellarg($file);
        } else {
            $command = 'PGPASSWORD=' . escapeshellarg($pass) . ' pg_dump -h ' . escapeshellarg($host) . ' -p ' . $port . ' -U ' . escapeshellarg($user) . ' -d ' . escapeshellarg($db) . ' -f ' . escapeshellarg($file);
        }
        @exec($command, $output, $status);
        if ($status === 0 && file_exists($file) && filesize($file) > 0) {
            $msg = 'Copia creada correctamente: ' . basename($file);
        } else {
            $error = 'No se pudo crear la copia con pg_dump. Verifica que las herramientas cliente de PostgreSQL estén disponibles en el servidor.';
            if (file_exists($file)) @unlink($file);
        }
    }
}
?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h1 class="display-6 font-heading mb-0">Copias de seguridad 💾</h1><p class="text-muted">Genera una copia SQL de la base de datos PostgreSQL POST STICK.</p></div></div>
<?php if($msg):?><div class="alert alert-success rounded-3"><?=htmlspecialchars($msg)?></div><?php endif;?><?php if($error):?><div class="alert alert-danger rounded-3"><?=htmlspecialchars($error)?></div><?php endif;?>
<div class="card border-0 shadow-sm rounded-4 p-4"><p>Las copias se guardan en la carpeta privada <code>backups/</code> del proyecto. Descárgalas y almacénalas en un lugar seguro.</p><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'])?>"><button class="btn btn-danger rounded-pill px-4"><i class="fas fa-download me-2"></i>Crear copia ahora</button></form></div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
