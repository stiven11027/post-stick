<?php
require_once __DIR__ . '/_bootstrap.php';
$user = api_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') api_json(['error' => 'Usa GET.'], 405);
$stmt = $pdo->prepare('SELECT n.id,n.titulo,n.mensaje,n.leida,n.fecha_creacion,n.pedido_id,p.numero_pedido,p.estado
    FROM notificaciones n
    LEFT JOIN pedidos p ON p.id=n.pedido_id
    WHERE n.usuario_id=?
    ORDER BY n.id DESC LIMIT 30');
$stmt->execute([(int)$user['id']]);
$items = $stmt->fetchAll();
api_json(['items' => $items, 'notificaciones' => $items]);
