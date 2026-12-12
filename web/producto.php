<?php
// producto.php - Product detail entrypoint
$id = isset($_GET['id']) ? (int)$_GET['id'] : 1;
header("Location: personalizar.php?id=" . $id);
exit;
