<?php
// logout.php - Session destruction
require_once __DIR__ . '/config/db.php';
$sess_name = session_name();
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie($sess_name, '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();
session_write_close();
header("Location: index.php");
exit;
