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
            $precio = (float)($rowM['precio_venta'] > 0 ? $rowM['precio_venta'] : 0.00);

            $stmt = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, id_mica, cantidad, descripcion, precio_unitario, fecha_partida) VALUES (?, 'mica', ?, ?, ?, ?, NOW())");
            $stmt->bind_param("iiisd", $idNota, $idMica, $cantidad, $descMica, $precio);
            $stmt->execute();

            // Reducir stock
            $conn->query("UPDATE micas SET stock_actual = stock_actual - $cantidad WHERE id_mica = $idMica");
        }
    }
}
if (isset($_POST['add_servicio'])) {
    $tipo = $_POST['tipo_servicio'];
    $precio = (float)$_POST['precio'];
        $conn->query("INSERT INTO partidas (id_nota, tipo_partida, descripcion, precio_unitario, cantidad, fecha_partida) VALUES ($idNota, '$tipo', '$tipo', $precio, 1, NOW())");
}
if (isset($_POST['add_abono'])) {
    $monto = (float)$_POST['monto'];
    $conn->query("INSERT INTO abonos (id_nota, monto, fecha, forma_pago) VALUES ($idNota, $monto, NOW(), 'Efectivo')");
}
    if (isset($_POST['del_partida']) && $esAdmin) {
        $idPartida = (int)$_POST['id_partida'];
        $conn->query("DELETE FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
    }
}

// Obtener detalles de la nota
$resNota = $conn->query("SELECT n.*, c.nombre as cliente, c.optica FROM notas n JOIN clientes c ON n.id_cliente = c.id_cliente WHERE n.id_nota = $idNota");
$nota = $resNota->fetch_assoc();

if (!$nota) { die("Nota no encontrada."); }

$clienteLabel = (!empty($nota['optica']) ? htmlspecialchars($nota['optica']) . " - " . htmlspecialchars($nota['cliente']) : htmlspecialchars($nota['cliente']));

// Obtener totales
$resTotales = $conn->query("SELECT SUM(precio_unitario * cantidad) as total FROM partidas WHERE id_nota = $idNota");
$totalVenta = $resTotales->fetch_assoc()['total'] ?? 0;

$resAbonos = $conn->query("SELECT SUM(monto) as total_abonos FROM abonos WHERE id_nota = $idNota");
$totalAbonos = $resAbonos->fetch_assoc()['total_abonos'] ?? 0;
$saldoPendiente = $totalVenta - $totalAbonos;
?>
<div class="row g-4">
    <div class="col-md-8">
        <div class="card p-4 shadow-sm">
            <h3 class="mb-4">Nota #<?php echo $idNota; ?> <small class="text-muted">| Cliente: <?php echo $clienteLabel; ?></small></h3>
            <table class="table table-hover" id="tablaPartidas">
        <thead>
            <tr>
                <th onclick="sortTable(0)">Tipo</th>
                <th onclick="sortTable(1)">Descripción</th>
                <th>Fecha</th>
                <th>Precio</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $partidas = $conn->query("SELECT * FROM partidas WHERE id_nota = $idNota");
                    while($row = $partidas->fetch_assoc()) {
                        echo "<tr><td>{$row['tipo_partida']}</td><td>{$row['descripcion']}</td><td>{$row['fecha_partida']}</td><td>$".number_format($row['precio_unitario'], 2)."</td><td>";
                        if($esAdmin) {
                            echo '<form method="POST"><input type="hidden" name="id_partida" value="'.$row['id_partida'].'"><button type="submit" name="del_partida" class="btn btn-sm btn-danger">x</button></form>';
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
            <form method="POST">
                <label class="small text-muted mb-1">Mica (Graduación | Marca | Tratamiento):</label>
                <select name="id_mica" class="select-filtrable form-select" required>
                    <option value="">Seleccione mica...</option>
                    <?php
                    $m = $conn->query("SELECT m.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi
                                       FROM micas m
                                       JOIN marcas mar ON m.id_marca = mar.id_marca
                                       JOIN graduaciones g ON m.id_grad = g.id_grad
                                       JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                       WHERE m.stock_actual > 0
                                       ORDER BY mar.nombre ASC, g.esf ASC");
                    while($r = $m->fetch_assoc()) {
                        $adiVal = ((float)$r['adi'] != 0.00) ? $r['adi'] : $r['grad_adi'];
                        $grad = formatoGrad($r['esf'], $r['cil'], $r['eje'], $adiVal);
                        $label = "{$grad} | {$r['marca']} | {$r['tratamiento']} (Stock: {$r['stock_actual']})";
                        echo "<option value='{$r['id_mica']}'>$label</option>";
                    }
                    ?>
                </select>
                <div class="row mt-2 g-2">
                    <div class="col-5">
                        <label class="small text-muted">Cantidad:</label>
                        <input type="number" name="cantidad" class="form-control" value="1" min="1" required>
                    </div>
                    <div class="col-7 align-self-end">
                        <button type="submit" name="add_mica" class="btn btn-primary w-100 fw-bold">+ Agregar Mica</button>
                    </div>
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
            <form method="POST" class="d-flex flex-column gap-2">
                <select name="tipo_servicio" class="form-select">
                    <option value="Bisel">Bisel</option><option value="Reparacion">Reparación</option>
                    <option value="Taladro">Taladro</option><option value="Facetado">Facetado</option>
                    <option value="Ranurado">Ranurado</option>
                </select>
                <input type="number" name="precio" class="form-control" step="0.01" placeholder="Precio" required>
                <button type="submit" name="add_servicio" class="btn btn-warning">Agregar Servicio</button>
            </form>
        </div>
    </div>
</div>
<script>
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

