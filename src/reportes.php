<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';

// Lógica de descarga CSV
if (isset($_GET['export'])) {
    $tipo = $_GET['export'];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="reporte_'.$tipo.'.csv"');
    $output = fopen('php://output', 'w');
    // BOM UTF-8 para que Excel reconozca acentos y caracteres especiales correctamente
    fwrite($output, "\xEF\xBB\xBF");

    if ($tipo == 'ventas') {
        fputcsv($output, ['ID Nota', 'Cliente', 'Optica', 'Fecha Apertura', 'Estatus', 'Total Venta', 'Total Abonos', 'Saldo Pendiente']);
        $sql = "SELECT n.id_nota, c.nombre as cliente, c.optica, n.fecha_apertura, n.estatus,
                COALESCE((SELECT SUM(IF(p.subtotal > 0, p.subtotal, (p.precio_unitario * p.cantidad * (1 - (p.descuento_porcentaje / 100))))) FROM partidas p WHERE p.id_nota = n.id_nota), 0) as total_venta,
                COALESCE((SELECT SUM(a.monto) FROM abonos a WHERE a.id_nota = n.id_nota), 0) as total_abonos
                FROM notas n 
                JOIN clientes c ON n.id_cliente = c.id_cliente 
                ORDER BY n.id_nota DESC";
        $res = $conn->query($sql);
        while($r = $res->fetch_assoc()) {
            $saldo = (float)$r['total_venta'] - (float)$r['total_abonos'];
            fputcsv($output, [
                $r['id_nota'],
                $r['cliente'],
                $r['optica'],
                $r['fecha_apertura'],
                $r['estatus'],
                number_format((float)$r['total_venta'], 2, '.', ''),
                number_format((float)$r['total_abonos'], 2, '.', ''),
                number_format($saldo, 2, '.', '')
            ]);
        }
    } elseif ($tipo == 'inventario') {
        fputcsv($output, ['ID Mica', 'Esfera', 'Cilindro', 'Adición', 'Marca', 'Material', 'Tratamiento', 'Visión', 'Serie', 'Ubicación', 'Stock Actual', 'Estado Stock']);
        $sql = "SELECT m.id_mica, m.adi as mica_adi, g.esf, g.cil, g.eje, g.adi as grad_adi, mar.nombre as marca, mat.nombre as material, t.nombre as tratamiento, m.vision, m.serie, m.ubicacion, m.stock_actual
                FROM micas m
                JOIN graduaciones g ON m.id_grad = g.id_grad
                JOIN marcas mar ON m.id_marca = mar.id_marca
                JOIN materiales mat ON m.id_material = mat.id_material
                JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                ORDER BY mar.nombre ASC, g.esf ASC";
        $res = $conn->query($sql);
        if ($res) {
            while($r = $res->fetch_assoc()) {
                $esfStr = formatoEsf($r['esf']);
                $cilStr = formatoCil($r['cil']);
                $adiVal = resolverAdiVal($r['mica_adi'], $r['grad_adi']);
                $adiStr = ($adiVal != 0.00) ? ('+' . sprintf("%0.2f", abs($adiVal))) : '';
                $alerta = ((int)$r['stock_actual'] <= 1) ? 'CRÍTICO (<=1)' : 'NORMAL';
                fputcsv($output, [
                    $r['id_mica'],
                    $esfStr,
                    $cilStr,
                    $adiStr,
                    $r['marca'],
                    $r['material'],
                    $r['tratamiento'],
                    $r['vision'],
                    $r['serie'],
                    $r['ubicacion'],
                    $r['stock_actual'],
                    $alerta
                ]);
            }
        }
    } elseif ($tipo == 'kardex') {
        fputcsv($output, ['ID Mov', 'Fecha', 'Tipo', 'Marca', 'Tratamiento', 'Graduación', 'Cantidad', 'Stock Anterior', 'Stock Nuevo', 'Comentarios']);
        $resK = $conn->query("SELECT mov.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi, m.adi as mica_adi
                              FROM movimientos_inventario mov
                              LEFT JOIN micas m ON mov.id_mica = m.id_mica
                              LEFT JOIN marcas mar ON m.id_marca = mar.id_marca
                              LEFT JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                              LEFT JOIN graduaciones g ON m.id_grad = g.id_grad
                              ORDER BY mov.id_movimiento DESC LIMIT 1000");
        if ($resK) {
            while ($k = $resK->fetch_assoc()) {
                $adiVal = resolverAdiVal($k['mica_adi'] ?? 0, $k['grad_adi'] ?? 0);
                $gradTxt = isset($k['esf']) ? formatoGrad($k['esf'], $k['cil'], $k['eje'], $adiVal) : '-';
                fputcsv($output, [$k['id_movimiento'], $k['fecha'], $k['tipo_movimiento'], $k['marca'] ?? '-', $k['tratamiento'] ?? '-', $gradTxt, $k['cantidad'], $k['stock_anterior'], $k['stock_nuevo'], $k['comentarios']]);
            }
        }
    }
    exit;
}

include 'header.php';

// KPIs rápidos de inventario y ventas
$kpiSt = $conn->query("SELECT COALESCE(SUM(stock_actual), 0) AS total_piezas, COUNT(CASE WHEN stock_actual <= 1 THEN 1 END) AS total_criticas FROM micas")->fetch_assoc();
$kpiVt = $conn->query("SELECT 
    COALESCE((SELECT SUM(IF(subtotal > 0, subtotal, precio_unitario * cantidad * (1 - (descuento_porcentaje / 100)))) FROM partidas), 0) AS ventas_totales,
    COALESCE((SELECT SUM(monto) FROM abonos), 0) AS abonos_totales")->fetch_assoc();
$saldoGlobal = round((float)($kpiVt['ventas_totales'] ?? 0) - (float)($kpiVt['abonos_totales'] ?? 0), 2);
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-4">
        <div class="card p-3 border-start border-4 border-success h-100 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">🧾 Ventas y Saldos</h6>
                <span class="badge bg-danger">Por cobrar: $<?php echo number_format(max(0, $saldoGlobal), 2); ?></span>
            </div>
            <p class="small text-muted mb-3">Historial de notas, ventas, abonos y saldos pendientes.</p>
            <a href="?export=ventas" class="btn btn-success fw-bold w-100 mt-auto">📥 Descargar Ventas (CSV)</a>
        </div>
    </div>
    <div class="col-sm-6 col-lg-4">
        <div class="card p-3 border-start border-4 border-primary h-100 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">📦 Inventario</h6>
                <span class="badge bg-primary"><?php echo number_format((int)($kpiSt['total_piezas'] ?? 0)); ?> micas</span>
            </div>
            <p class="small text-muted mb-3">Existencias por ubicación y alertas (<?php echo (int)($kpiSt['total_criticas'] ?? 0); ?> críticas).</p>
            <a href="?export=inventario" class="btn btn-primary fw-bold w-100 mt-auto">📥 Descargar Inventario (CSV)</a>
        </div>
    </div>
    <div class="col-sm-12 col-lg-4">
        <div class="card p-3 border-start border-4 border-dark h-100 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">📋 Bitácora Kardex</h6>
                <span class="badge bg-secondary">Auditoría</span>
            </div>
            <p class="small text-muted mb-3">Entradas, salidas y ajustes de conteo físico.</p>
            <a href="?export=kardex" class="btn btn-dark fw-bold w-100 mt-auto">📥 Descargar Kardex (CSV)</a>
        </div>
    </div>
</div>

<!-- Tabla en vivo de últimos movimientos de Kardex -->
<div class="card p-4 shadow-sm">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0">🕒 Últimos Movimientos (Kardex)</h5>
        <div class="d-flex gap-2 align-items-center">
            <span id="cntKardexRep" class="small text-muted fw-bold"></span>
            <input type="text" class="form-control form-control-sm" style="max-width: 250px;" data-filter-table="#tablaKardexRep" data-filter-count="#cntKardexRep" placeholder="🔍 Filtrar movimientos...">
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0" id="tablaKardexRep">
            <thead class="table-light">
                <tr>
                    <th onclick="sortTable(0, 'tablaKardexRep')">Fecha ↕</th>
                    <th onclick="sortTable(1, 'tablaKardexRep')">Tipo ↕</th>
                    <th onclick="sortTable(2, 'tablaKardexRep')">Mica / Graduación ↕</th>
                    <th class="text-center" onclick="sortTable(3, 'tablaKardexRep')">Cant. ↕</th>
                    <th class="text-center" onclick="sortTable(4, 'tablaKardexRep')">Stock Ant. ↕</th>
                    <th class="text-center" onclick="sortTable(5, 'tablaKardexRep')">Stock Nuevo ↕</th>
                    <th onclick="sortTable(6, 'tablaKardexRep')">Detalle ↕</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $resMovs = $conn->query("SELECT mov.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi, m.adi as mica_adi
                                         FROM movimientos_inventario mov
                                         LEFT JOIN micas m ON mov.id_mica = m.id_mica
                                         LEFT JOIN marcas mar ON m.id_marca = mar.id_marca
                                         LEFT JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                         LEFT JOIN graduaciones g ON m.id_grad = g.id_grad
                                         ORDER BY mov.id_movimiento DESC LIMIT 150");
                if ($resMovs && $resMovs->num_rows > 0):
                    while ($mv = $resMovs->fetch_assoc()):
                        $adiVal = resolverAdiVal($mv['mica_adi'] ?? 0, $mv['grad_adi'] ?? 0);
                        $gradTxt = isset($mv['esf']) ? formatoGrad($mv['esf'], $mv['cil'], $mv['eje'], $adiVal) : '';
                        $micaDesc = trim(($mv['marca'] ?? '') . ' ' . ($mv['tratamiento'] ?? '') . ' ' . $gradTxt) ?: ('Mica #' . (int)$mv['id_mica']);
                        $badgeTipo = $mv['tipo_movimiento'] === 'entrada' ? 'bg-success' : ($mv['tipo_movimiento'] === 'salida' ? 'bg-primary' : 'bg-warning text-dark');
                ?>
                    <tr>
                        <td class="small text-muted" data-sort="<?php echo htmlspecialchars($mv['fecha'] ?? ''); ?>"><?php echo !empty($mv['fecha']) ? date('d/m/Y H:i', strtotime($mv['fecha'])) : '-'; ?></td>
                        <td><span class="badge <?php echo $badgeTipo; ?>"><?php echo htmlspecialchars($mv['tipo_movimiento']); ?></span></td>
                        <td class="fw-semibold"><?php echo htmlspecialchars($micaDesc); ?></td>
                        <td class="text-center fw-bold"><?php echo (int)$mv['cantidad']; ?></td>
                        <td class="text-center"><?php echo (int)$mv['stock_anterior']; ?></td>
                        <td class="text-center fw-bold"><?php echo (int)$mv['stock_nuevo']; ?></td>
                        <td class="small"><?php echo htmlspecialchars($mv['comentarios'] ?? ''); ?></td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr id="trVacio"><td colspan="7" class="text-center text-muted py-4">Sin movimientos registrados aún.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

    <script>
    $(document).ready(function() {
        // Inicializar contador
        var count = $('#tablaKardexRep tbody tr').length;
        $('#cntKardexRep').text(count + ' movimientos');
    });
    </script>
    <?php include 'footer.php'; ?>