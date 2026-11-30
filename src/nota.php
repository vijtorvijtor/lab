<?php
require_once 'auth.php';
require_once 'db.php';
include 'header.php';

$idNota = (int)$_GET['id'];
$esAdmin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'Administrador');

// Función de formato estricto: +0.00 / -0.00 x 0 Add +0.00
function formatoGrad($e, $c, $ej, $a) {
    $esfStr = ((float)$e >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$e));
    $cilStr = '-' . sprintf("%0.2f", abs((float)$c));
    $g = "{$esfStr} / {$cilStr} x " . (int)$ej;
    if ((float)$a != 0.00) {
        $g .= " Add +" . sprintf("%0.2f", abs((float)$a));
    }
    return $g;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Procesamiento de Estado de Nota
    if (isset($_POST['update_estatus']) && $esAdmin) {
        $nuevoEstatus = $_POST['estatus'];
        $conn->query("UPDATE notas SET estatus = '$nuevoEstatus' WHERE id_nota = $idNota");
    }

if (isset($_POST['add_mica'])) {
    $idMica = (int)$_POST['id_mica'];
    $cantidad = (int)$_POST['cantidad'];
    $precioUnitario = (float)$_POST['precio_unitario'];
    $descuentoPorc = isset($_POST['descuento_porcentaje']) ? (float)$_POST['descuento_porcentaje'] : 0.00;
    if ($descuentoPorc < 0) $descuentoPorc = 0.00;
    if ($descuentoPorc > 100) $descuentoPorc = 100.00;

    $subtotal = $cantidad * $precioUnitario * (1 - ($descuentoPorc / 100));

    if ($cantidad > 0 && $idMica > 0) {
        $resM = $conn->query("SELECT m.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi
                              FROM micas m
                              JOIN marcas mar ON m.id_marca = mar.id_marca
                              JOIN graduaciones g ON m.id_grad = g.id_grad
                              JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                              WHERE m.id_mica = $idMica");
        if ($rowM = $resM->fetch_assoc()) {
            $adiVal = ((float)$rowM['adi'] != 0.00) ? $rowM['adi'] : $rowM['grad_adi'];
            $grad = formatoGrad($rowM['esf'], $rowM['cil'], $rowM['eje'], $adiVal);
            $descMica = "{$grad} | {$rowM['marca']} | {$rowM['tratamiento']}";

            $stmt = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, id_mica, cantidad, descripcion, precio_unitario, descuento_porcentaje, subtotal, fecha_partida) VALUES (?, 'mica', ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("iiisddd", $idNota, $idMica, $cantidad, $descMica, $precioUnitario, $descuentoPorc, $subtotal);
            $stmt->execute();

            // Reducir stock
            $conn->query("UPDATE micas SET stock_actual = stock_actual - $cantidad WHERE id_mica = $idMica");
        }
    }
}
if (isset($_POST['add_servicio'])) {
    $tipo = $_POST['tipo_servicio'];
    $precio = (float)$_POST['precio'];
    $descuentoServ = isset($_POST['descuento_servicio']) ? (float)$_POST['descuento_servicio'] : 0.00;
    if ($descuentoServ < 0) $descuentoServ = 0.00;
    if ($descuentoServ > 100) $descuentoServ = 100.00;
    $subtotalServ = $precio * (1 - ($descuentoServ / 100));

    $stmt = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, descripcion, precio_unitario, descuento_porcentaje, subtotal, cantidad, fecha_partida) VALUES (?, '$tipo', '$tipo', ?, ?, ?, 1, NOW())");
    $stmt->bind_param("iddd", $idNota, $precio, $descuentoServ, $subtotalServ);
    $stmt->execute();
}
if (isset($_POST['add_abono'])) {
    $monto = (float)$_POST['monto'];
    $conn->query("INSERT INTO abonos (id_nota, monto, fecha, forma_pago) VALUES ($idNota, $monto, NOW(), 'Efectivo')");
}
if (isset($_POST['update_fecha_partida'])) {
    $idPartida = (int)$_POST['id_partida'];
    $nuevaFecha = $_POST['fecha_partida'];
    if (!empty($nuevaFecha)) {
        $stmtF = $conn->prepare("UPDATE partidas SET fecha_partida = ? WHERE id_partida = ? AND id_nota = ?");
        $stmtF->bind_param("sii", $nuevaFecha, $idPartida, $idNota);
        $stmtF->execute();
    }
}
if (isset($_POST['del_partida']) && $esAdmin) {
    $idPartida = (int)$_POST['id_partida'];
    // Si es mica, devolver stock
    $resP = $conn->query("SELECT tipo_partida, id_mica, cantidad FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
    if ($pData = $resP->fetch_assoc()) {
        if ($pData['tipo_partida'] === 'mica' && $pData['id_mica'] > 0) {
            $conn->query("UPDATE micas SET stock_actual = stock_actual + " . (int)$pData['cantidad'] . " WHERE id_mica = " . (int)$pData['id_mica']);
        }
    }
    $conn->query("DELETE FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
}
}

// Obtener detalles de la nota
$resNota = $conn->query("SELECT n.*, c.nombre as cliente, c.optica FROM notas n JOIN clientes c ON n.id_cliente = c.id_cliente WHERE n.id_nota = $idNota");
$nota = $resNota->fetch_assoc();

if (!$nota) { die("Nota no encontrada."); }

$clienteLabel = (!empty($nota['optica']) ? htmlspecialchars($nota['optica']) . " - " . htmlspecialchars($nota['cliente']) : htmlspecialchars($nota['cliente']));

// Obtener totales usando subtotal real con descuento
$resTotales = $conn->query("SELECT SUM(IF(subtotal > 0, subtotal, (precio_unitario * cantidad * (1 - (descuento_porcentaje / 100))))) as total FROM partidas WHERE id_nota = $idNota");
$totalVenta = $resTotales->fetch_assoc()['total'] ?? 0;

$resAbonos = $conn->query("SELECT SUM(monto) as total_abonos FROM abonos WHERE id_nota = $idNota");
$totalAbonos = $resAbonos->fetch_assoc()['total_abonos'] ?? 0;
$saldoPendiente = $totalVenta - $totalAbonos;
?>
<div class="row g-4">
    <div class="col-md-8">
        <div class="card p-4 shadow-sm">
            <h3 class="mb-4">Nota #<?php echo $idNota; ?> <small class="text-muted">| Cliente: <?php echo $clienteLabel; ?></small></h3>
            <table class="table table-hover align-middle" id="tablaPartidas">
        <thead>
            <tr>
                <th onclick="sortTable(0)">Tipo</th>
                <th onclick="sortTable(1)">Descripción</th>
                <th class="text-center">Cant.</th>
                <th>P. Unitario</th>
                <th class="text-center">Desc. %</th>
                <th>Subtotal</th>
                <th>Fecha</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $partidas = $conn->query("SELECT * FROM partidas WHERE id_nota = $idNota ORDER BY id_partida ASC");
                    while($row = $partidas->fetch_assoc()) {
                        $cant = (int)$row['cantidad'];
                        $pUnit = (float)$row['precio_unitario'];
                        $desc = (float)($row['descuento_porcentaje'] ?? 0);
                        $sub = (float)($row['subtotal'] > 0 ? $row['subtotal'] : ($cant * $pUnit * (1 - ($desc / 100))));
                        echo "<tr>";
                        echo "<td><span class='badge " . ($row['tipo_partida'] === 'mica' ? 'bg-primary' : 'bg-secondary') . "'>{$row['tipo_partida']}</span></td>";
                        echo "<td><strong>{$row['descripcion']}</strong></td>";
                        echo "<td class='text-center fw-bold'>{$cant}</td>";
                        echo "<td>$".number_format($pUnit, 2)."</td>";
                        echo "<td class='text-center text-danger'>" . ($desc > 0 ? number_format($desc, 1)."%" : "0%") . "</td>";
                        echo "<td class='fw-bold text-success'>$".number_format($sub, 2)."</td>";
                        $fVal = !empty($row['fecha_partida']) ? date('Y-m-d\TH:i', strtotime($row['fecha_partida'])) : '';
                        $fDisp = !empty($row['fecha_partida']) ? date('d/m/Y H:i', strtotime($row['fecha_partida'])) : '-';
                        echo "<td>";
                        echo "<form method='POST' class='d-flex align-items-center gap-1 m-0'>";
                        echo "<input type='hidden' name='id_partida' value='{$row['id_partida']}'>";
                        echo "<input type='datetime-local' name='fecha_partida' value='{$fVal}' class='form-control form-control-sm' style='max-width:175px; font-size:0.8rem;'>";
                        echo "<button type='submit' name='update_fecha_partida' class='btn btn-sm btn-outline-secondary' title='Guardar fecha' style='padding: 2px 6px;'>✓</button>";
                        echo "</form>";
                        echo "</td>";
                        echo "<td>";
                        if($esAdmin) {
                            echo '<form method="POST" onsubmit="return confirm(\'¿Eliminar partida?\');"><input type="hidden" name="id_partida" value="'.$row['id_partida'].'"><button type="submit" name="del_partida" class="btn btn-sm btn-outline-danger">x</button></form>';
                        }
                        echo "</td></tr>";
                    }
            ?>
        </tbody>
    </table>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card p-4 shadow-sm mb-3 border-primary">
            <h5 class="text-primary fw-bold">👓 Agregar Mica (Producto Principal)</h5>
            <form method="POST" id="formMicaNota">
                <label class="small text-muted mb-1">Mica (Marca | Tratamiento | Graduación y Stock):</label>
                <select name="id_mica" id="selMica" class="select-filtrable form-select" required>
                    <option value="">Seleccione mica...</option>
                    <?php
                    $m = $conn->query("SELECT m.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi
                                       FROM micas m
                                       JOIN marcas mar ON m.id_marca = mar.id_marca
                                       JOIN graduaciones g ON m.id_grad = g.id_grad
                                       JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                       WHERE m.stock_actual > 0
                                       ORDER BY mar.nombre ASC, t.nombre ASC, g.esf ASC");
                    while($r = $m->fetch_assoc()) {
                        $adiVal = ((float)$r['adi'] != 0.00) ? $r['adi'] : $r['grad_adi'];
                        $grad = formatoGrad($r['esf'], $r['cil'], $r['eje'], $adiVal);
                        // Formato: Marca | Tratamiento | Graduación y Stock
                        $label = "{$r['marca']} | {$r['tratamiento']} | {$grad} (Stock: {$r['stock_actual']})";
                        $pUnit = (float)($r['precio_venta'] > 0 ? $r['precio_venta'] : 0.00);
                        echo "<option value='{$r['id_mica']}' data-precio='{$pUnit}'>$label</option>";
                    }
                    ?>
                </select>

                <div class="row mt-3 g-2">
                    <div class="col-4">
                        <label class="small text-muted">Cantidad:</label>
                        <input type="number" name="cantidad" id="micaCantidad" class="form-control text-center" value="1" min="1" required>
                    </div>
                    <div class="col-8">
                        <label class="small text-muted">Precio Unitario ($):</label>
                        <input type="number" step="0.01" name="precio_unitario" id="micaPrecio" class="form-control text-end" value="0.00" required>
                    </div>
                </div>

                <div class="row mt-2 g-2">
                    <div class="col-6">
                        <label class="small text-muted">Descuento (%):</label>
                        <div class="input-group">
                            <input type="number" step="1" min="0" max="100" name="descuento_porcentaje" id="micaDescuento" class="form-control text-center" value="0">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted">Precio Final ($):</label>
                        <input type="text" id="micaPrecioFinal" class="form-control text-end fw-bold text-success bg-light" value="$0.00" readonly>
                    </div>
                </div>

                <div class="mt-3">
                    <button type="submit" name="add_mica" class="btn btn-primary w-100 fw-bold">+ Agregar Mica</button>
                </div>
            </form>
        </div>

        <form method="POST" class="card p-3 mb-3">
            <label>Estado de Nota:</label>
            <select name="estatus" class="form-select">
                <option value="abierta" <?php echo $nota['estatus'] == 'abierta' ? 'selected' : ''; ?>>Abierta</option>
                <option value="cerrada" <?php echo $nota['estatus'] == 'cerrada' ? 'selected' : ''; ?>>Cerrada</option>
                <option value="cancelada" <?php echo $nota['estatus'] == 'cancelada' ? 'selected' : ''; ?>>Cancelada</option>
        </select>
            <button type="submit" name="update_estatus" class="btn btn-warning mt-2">Actualizar Estado</button>
    </form>

        <div class="card p-4 shadow-sm mb-3">
            <h5>Resumen</h5>
            <p>Total: $<?php echo number_format($totalVenta, 2); ?></p>
            <p>Pagado: $<?php echo number_format($totalAbonos, 2); ?></p>
            <h4 class="text-primary">Saldo: $<?php echo number_format($saldoPendiente, 2); ?></h4>
        </div>

        <div class="card p-4 shadow-sm mb-3">
            <h5>Registrar Abono</h5>
            <form method="POST" class="d-flex gap-2">
                <input type="number" name="monto" class="form-control" step="0.01" required>
                <button type="submit" name="add_abono" class="btn btn-success">Pagar</button>
    </form>
        </div>

        <div class="card p-4 shadow-sm mb-3">
            <h5>Agregar Servicio</h5>
            <form method="POST" class="d-flex flex-column gap-2" id="formServicioNota">
                <select name="tipo_servicio" class="form-select">
                    <option value="Bisel">Bisel</option><option value="Reparacion">Reparación</option>
                    <option value="Taladro">Taladro</option><option value="Facetado">Facetado</option>
                    <option value="Ranurado">Ranurado</option>
                </select>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="small text-muted">Precio ($):</label>
                        <input type="number" name="precio" id="servPrecio" class="form-control text-end" step="0.01" placeholder="Precio" value="0.00" required>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted">Desc (%):</label>
                        <div class="input-group">
                            <input type="number" step="1" min="0" max="100" name="descuento_servicio" id="servDescuento" class="form-control text-center" value="0">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <span class="small text-muted">Precio Final:</span>
                    <strong id="servPrecioFinal" class="text-success">$0.00</strong>
                </div>
                <button type="submit" name="add_servicio" class="btn btn-warning mt-2">Agregar Servicio</button>
            </form>
        </div>
    </div>
</div>
<script>
$(document).ready(function() {
    function recalcularMica() {
        var cant = parseFloat($('#micaCantidad').val()) || 0;
        var pUnit = parseFloat($('#micaPrecio').val()) || 0;
        var descPorc = parseFloat($('#micaDescuento').val()) || 0;

        if (descPorc < 0) descPorc = 0;
        if (descPorc > 100) descPorc = 100;

        var totalBruto = cant * pUnit;
        var totalFinal = totalBruto * (1 - (descPorc / 100));
        $('#micaPrecioFinal').val('$' + totalFinal.toFixed(2));
    }

    function recalcularServicio() {
        var precio = parseFloat($('#servPrecio').val()) || 0;
        var descPorc = parseFloat($('#servDescuento').val()) || 0;

        if (descPorc < 0) descPorc = 0;
        if (descPorc > 100) descPorc = 100;

        var finalServ = precio * (1 - (descPorc / 100));
        $('#servPrecioFinal').text('$' + finalServ.toFixed(2));
    }

    // Al seleccionar una mica, cargar su precio de catálogo
    $('#selMica').on('change', function() {
        var p = $(this).find(':selected').data('precio');
        if (typeof p !== 'undefined') {
            $('#micaPrecio').val(parseFloat(p).toFixed(2));
        }
        recalcularMica();
    });

    $('#micaCantidad, #micaPrecio, #micaDescuento').on('input change keyup', recalcularMica);
    $('#servPrecio, #servDescuento').on('input change keyup', recalcularServicio);

    recalcularMica();
    recalcularServicio();
});

function sortTable(n) {
          var table = document.getElementById("tablaPartidas");
          var rows, switching, i, x, y, shouldSwitch, dir, switchcount = 0;
          switching = true;
          dir = "asc";
          while (switching) {
            switching = false;
            rows = table.rows;
            for (i = 1; i < (rows.length - 1); i++) {
              shouldSwitch = false;
              x = rows[i].getElementsByTagName("TD")[n];
              y = rows[i + 1].getElementsByTagName("TD")[n];
              if (dir == "asc") {
                if (x.innerHTML.toLowerCase() > y.innerHTML.toLowerCase()) { shouldSwitch = true; break; }
              } else if (dir == "desc") {
                if (x.innerHTML.toLowerCase() < y.innerHTML.toLowerCase()) { shouldSwitch = true; break; }
              }
            }
            if (shouldSwitch) {
              rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
              switching = true;
              switchcount ++;
            } else {
              if (switchcount == 0 && dir == "asc") { dir = "desc"; switching = true; }
            }
          }
        }
    </script>
<?php include 'footer.php'; ?>

