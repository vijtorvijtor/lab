<?php
require_once 'auth.php';
require_once 'db.php';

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
                $esfStr = ((float)$r['esf'] >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$r['esf']));
                $cilStr = '-' . sprintf("%0.2f", abs((float)$r['cil']));
                $adiVal = ((float)$r['mica_adi'] != 0.00) ? $r['mica_adi'] : $r['grad_adi'];
                $adiStr = ((float)$adiVal != 0.00) ? ('+' . sprintf("%0.2f", abs((float)$adiVal))) : '';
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
    }
    exit;
}

include 'header.php';
?>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card p-4 shadow-sm">
            <h5>Reporte de Ventas</h5>
            <p>Descargar historial completo de notas.</p>
            <a href="?export=ventas" class="btn btn-success w-100">Descargar CSV</a>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card p-4 shadow-sm">
            <h5>Reporte de Inventario</h5>
            <p>Descargar existencias actuales de micas.</p>
            <a href="?export=inventario" class="btn btn-primary w-100">Descargar CSV</a>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>