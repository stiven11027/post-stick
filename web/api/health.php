<?php
require_once __DIR__ . '/_bootstrap.php';
try {
        $check = $pdo->query("SELECT current_database() AS base, current_user AS usuario_db, to_regclass('public.usuarios') AS usuarios, to_regclass('public.api_tokens') AS api_tokens, to_regclass('public.materias_primas') AS materias_primas, to_regclass('public.recetas_materias_primas') AS recetas_materias_primas, to_regclass('public.inventario_alertas') AS inventario_alertas, to_regclass('public.pedido_reemplazos') AS pedido_reemplazos, to_regclass('public.historial_sellos') AS historial_sellos, to_regclass('public.notificaciones') AS notificaciones, to_regclass('public.pedido_historial') AS pedido_historial, EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='pedidos' AND column_name='modo_local') AS modo_local, EXISTS (SELECT 1 FROM public.productos WHERE nombre LIKE 'Demo %') AND NOT EXISTS (SELECT 1 FROM public.usuarios) AND NOT EXISTS (SELECT 1 FROM public.api_tokens) AND NOT EXISTS (SELECT 1 FROM public.pedidos) AS demo_activa, has_table_privilege(current_user, 'public.api_tokens', 'INSERT') AS puede_insertar, has_sequence_privilege(current_user, 'public.api_tokens_id_seq', 'USAGE') AS puede_usar_secuencia")->fetch();
    api_json([
        'ok' => $check['usuarios'] !== null && $check['api_tokens'] !== null && (bool)$check['modo_local'],
        'base' => $check['base'],
        'usuarios' => $check['usuarios'] !== null,
        'api_tokens' => $check['api_tokens'] !== null,
        'inventario_materias_primas' => $check['materias_primas'] !== null,
        'recetas' => $check['recetas_materias_primas'] !== null,
        'alertas_inventario' => $check['inventario_alertas'] !== null,
            'reemplazos_pedido' => $check['pedido_reemplazos'] !== null,
            'historial_sellos' => $check['historial_sellos'] !== null,
            'notificaciones' => $check['notificaciones'] !== null,
            'pedido_historial' => $check['pedido_historial'] !== null,
            'modo_local' => (bool)$check['modo_local'],
        'demo_activa' => (bool)$check['demo_activa'],
        'usuario_db' => $check['usuario_db'],
        'puede_insertar' => (bool)$check['puede_insertar'],
        'puede_usar_secuencia' => (bool)$check['puede_usar_secuencia'],
    ]);
} catch (PDOException $e) {
    error_log('API health database error: ' . $e->getMessage());
    api_json(['ok' => false, 'error' => 'Render no pudo consultar la base de datos. Revisa DB_HOST, DB_NAME y DB_USER.'], 500);
}
