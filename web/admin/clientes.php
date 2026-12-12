<?php
// admin/clientes.php - Customer List Directory
require_once __DIR__ . '/includes/header.php';

try {
    if (es_master()) {
        $stmt = $pdo->query("SELECT u.*, COUNT(p.id) as total_pedidos FROM usuarios u LEFT JOIN pedidos p ON u.id = p.usuario_id WHERE u.rol_id = 2 GROUP BY u.id ORDER BY u.id DESC");
    } else {
        // Un cliente recién registrado (incluido por Google) todavía no tiene
        // pedidos. Usar LEFT JOIN lo mantiene visible con 0 pedidos.
        $stmt = $pdo->prepare("SELECT u.*, COUNT(p.id) as total_pedidos FROM usuarios u LEFT JOIN pedidos p ON u.id = p.usuario_id AND p.sucursal_id = ? WHERE u.rol_id = 2 GROUP BY u.id ORDER BY u.id DESC");
        $branch_id = (int)sucursal_actual_id();
        $stmt->execute([$branch_id]);
    }
    $clientes = $stmt->fetchAll();
} catch (Exception $e) {
    $clientes = [];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="display-6 font-heading mb-0">Directorio de Clientes 👥</h1>
        <p class="text-muted">Consulta la lista de clientes registrados en el sistema</p>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4">ID</th>
                        <th>Nombre</th>
                        <th>Correo Electrónico</th>
                        <th>Teléfono</th>
                        <th>Dirección</th>
                        <th>Pedidos Realizados</th>
                        <th class="pe-4">Fecha Registro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clientes as $c): ?>
                        <tr>
                            <td class="ps-4 text-muted">#<?= $c['id'] ?></td>
                            <td class="font-heading fs-5"><?= htmlspecialchars($c['nombre']) ?></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td><?= htmlspecialchars($c['telefono'] ?: 'N/A') ?></td>
                            <td><?= htmlspecialchars($c['direccion'] ?: 'N/A') ?></td>
                            <td>
                                <span class="badge bg-danger rounded-pill px-3"><?= $c['total_pedidos'] ?> pedidos</span>
                            </td>
                            <td class="small text-muted pe-4"><?= date('d/m/Y', strtotime($c['fecha_registro'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
