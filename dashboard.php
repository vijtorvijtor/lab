<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'header.php';

// Consultas rápidas para salud del inventario
$critico = 0;
$resCritico = $conn->query("SELECT COUNT(*) as total FROM micas WHERE stock_actual <= 1");
if ($resCritico && ($rC = $resCritico->fetch_assoc())) {
    $critico = (int)$rC['total'];
}

$sinMov = 0;
$resSinMov = $conn->query("SELECT COUNT(*) as total FROM micas m WHERE m.stock_actual > 0 AND NOT EXISTS (SELECT 1 FROM movimientos_inventario mov WHERE mov.id_mica = m.id_mica AND mov.fecha >= DATE_SUB(NOW(), INTERVAL 3 MONTH))");
if ($resSinMov && ($rSM = $resSinMov->fetch_assoc())) {
    $sinMov = (int)$rSM['total'];
}

$snapshotActivo = isset($_SESSION['snapshot_conteo']) && is_array($_SESSION['snapshot_conteo']) && !empty($_SESSION['snapshot_conteo']);
?>

<div class="container-fluid mt-4">
    <h3 class="mb-4 fw-bold">🏠 Dashboard de Salud de Inventario</h3>
    
    <div class="row g-4">
        <!-- Tarjeta Stock Crítico -->
        <div class="col-md-4">
            <div class="card shadow-sm border-danger h-100">
                <div class="card-body">
                    <h6 class="text-danger fw-bold text-uppercase">🚨 Stock Crítico (<= 1)</h6>
                    <h2 class="display-5 fw-bold"><?php echo $critico; ?></h2>
                    <p class="text-muted small">Micas próximas a agotarse.</p>
                    <a href="conteo.php" class="btn btn-sm btn-outline-danger">Ir a conteo</a>
                </div>
            </div>
        </div>

        <!-- Tarjeta Auditoría -->
        <div class="col-md-4">
            <div class="card shadow-sm <?php echo $snapshotActivo ? 'border-warning' : 'border-success'; ?> h-100">
                <div class="card-body">
                    <h6 class="<?php echo $snapshotActivo ? 'text-warning' : 'text-success'; ?> fw-bold text-uppercase">🔍 Estado Auditoría</h6>
                    <h2 class="display-5 fw-bold"><?php echo $snapshotActivo ? 'Activa' : 'Sin sesión'; ?></h2>
                    <p class="text-muted small"><?php echo $snapshotActivo ? 'Hay un conteo en curso.' : 'No hay conteo activo.'; ?></p>
                    <a href="conteo.php" class="btn btn-sm <?php echo $snapshotActivo ? 'btn-outline-warning' : 'btn-outline-success'; ?>">Gestionar</a>
                </div>
            </div>
        </div>

        <!-- Tarjeta Mantenimiento -->
        <div class="col-md-4">
            <div class="card shadow-sm border-info h-100">
                <div class="card-body">
                    <h6 class="text-info fw-bold text-uppercase">📉 Inventario Estancado</h6>
                    <h2 class="display-5 fw-bold"><?php echo $sinMov; ?></h2>
                    <p class="text-muted small">Sin movimiento (> 3 meses).</p>
                    <a href="reportes.php" class="btn btn-sm btn-outline-info">Ver reporte</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
