<?php
require_once 'auth.php';
require_once 'db.php';

$idNota = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$esAdmin = (isset($_SESSION['rol']) && in_array(strtolower($_SESSION['rol']), ['administrador', 'admin'], true));

// Función de formato estricto sin eje: +0.00 / -0.00 Add +0.00
function formatoGrad($e, $c, $ej, $a) {
    $esfStr = ((float)$e >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$e));
    $cilStr = '-' . sprintf("%0.2f", abs((float)$c));
    $g = "{$esfStr} / {$cilStr}";
    if ((float)$a != 0.00) {
        $g .= " Add +" . sprintf("%0.2f", abs((float)$a));
    }
    return $g;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['ajax_action'];

    if ($action === 'save_batch') {
        $items = isset($_POST['items']) ? json_decode($_POST['items'], true) : [];
        if (!is_array($items) || empty($items)) {
            echo json_encode(['ok' => false, 'msg' => 'No hay partidas pendientes por guardar.']);
            exit;
        }
        $conn->begin_transaction();
        try {
            // Validar stock acumulado por mica antes de insertar
            $reqStock = [];
            foreach ($items as $it) {
                if (($it['tipo_partida'] ?? '') === 'mica') {
                    $idM = (int)($it['id_mica'] ?? 0);
                    $cant = (int)($it['cantidad'] ?? 0);
                    if ($idM <= 0 || $cant <= 0) throw new Exception("Datos de mica inválidos.");
                    $reqStock[$idM] = ($reqStock[$idM] ?? 0) + $cant;
                }
            }
            $micaInfo = [];
            foreach ($reqStock as $idM => $totalCant) {
                $resM = $conn->query("SELECT m.*, mar.nombre as marca, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi
                                      FROM micas m
                                      JOIN marcas mar ON m.id_marca = mar.id_marca
                                      JOIN graduaciones g ON m.id_grad = g.id_grad
                                      JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                      WHERE m.id_mica = $idM FOR UPDATE");
                $rowM = $resM ? $resM->fetch_assoc() : null;
                if (!$rowM) throw new Exception("Mica ID #$idM no encontrada.");
                if ((int)$rowM['stock_actual'] < $totalCant) {
                    throw new Exception("Stock insuficiente para {$rowM['marca']} {$rowM['tratamiento']} (Disponible: {$rowM['stock_actual']}, Solicitado: $totalCant).");
                }
                $micaInfo[$idM] = $rowM;
            }

            foreach ($items as $it) {
                $tipo = $it['tipo_partida'] ?? '';
                $cant = max(1, (int)($it['cantidad'] ?? 1));
                $pUnit = max(0, (float)($it['precio_unitario'] ?? 0));
                $desc = max(0, min(100, (float)($it['descuento_porcentaje'] ?? 0)));
                $sub = round($cant * $pUnit * (1 - ($desc / 100)), 2);
                $fecha = !empty($it['fecha_partida']) ? date('Y-m-d H:i:s', strtotime($it['fecha_partida'])) : date('Y-m-d H:i:s');

                if ($tipo === 'mica') {
                    $idM = (int)$it['id_mica'];
                    $rowM = $micaInfo[$idM];
                    $adiVal = ((float)$rowM['adi'] != 0.00) ? $rowM['adi'] : $rowM['grad_adi'];
                    $grad = formatoGrad($rowM['esf'], $rowM['cil'], $rowM['eje'], $adiVal);
                    $descMica = "{$grad} | {$rowM['marca']} | {$rowM['tratamiento']}";

                    $stmt = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, id_mica, cantidad, descripcion, precio_unitario, descuento_porcentaje, subtotal, fecha_partida) VALUES (?, 'mica', ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiisddds", $idNota, $idM, $cant, $descMica, $pUnit, $desc, $sub, $fecha);
                    $stmt->execute();

                    $conn->query("UPDATE micas SET stock_actual = stock_actual - $cant WHERE id_mica = $idM");
                } else {
                    $tipoServ = trim($conn->real_escape_string($tipo));
                    $descServ = !empty($it['descripcion']) ? trim($conn->real_escape_string($it['descripcion'])) : $tipoServ;
                    $stmt = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, cantidad, descripcion, precio_unitario, descuento_porcentaje, subtotal, fecha_partida) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("isisddds", $idNota, $tipoServ, $cant, $descServ, $pUnit, $desc, $sub, $fecha);
                    $stmt->execute();
                }
            }
            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
            exit;
        }
    } elseif ($action === 'admin_edit_saved' && $esAdmin) {
        $idPartida = (int)($_POST['id_partida'] ?? 0);
        $nuevaCant = max(1, (int)($_POST['cantidad'] ?? 1));
        $nuevoPrecio = max(0, (float)($_POST['precio_unitario'] ?? 0));
        $nuevoDesc = max(0, min(100, (float)($_POST['descuento_porcentaje'] ?? 0)));
        $nuevaFecha = !empty($_POST['fecha_partida']) ? date('Y-m-d H:i:s', strtotime($_POST['fecha_partida'])) : date('Y-m-d H:i:s');
        $nuevoSub = round($nuevaCant * $nuevoPrecio * (1 - ($nuevoDesc / 100)), 2);

        $resP = $conn->query("SELECT * FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
        if ($pData = $resP->fetch_assoc()) {
            if ($pData['tipo_partida'] === 'mica' && (int)$pData['id_mica'] > 0) {
                $idM = (int)$pData['id_mica'];
                $diffCant = $nuevaCant - (int)$pData['cantidad'];
                if ($diffCant > 0) {
                    $resSt = $conn->query("SELECT stock_actual FROM micas WHERE id_mica = $idM");
                    $stRow = $resSt->fetch_assoc();
                    if ((int)$stRow['stock_actual'] < $diffCant) {
                        echo json_encode(['ok' => false, 'msg' => 'Stock insuficiente para aumentar la cantidad. Disponible: ' . $stRow['stock_actual']]);
                        exit;
                    }
                }
                if ($diffCant != 0) {
                    $conn->query("UPDATE micas SET stock_actual = stock_actual - ($diffCant) WHERE id_mica = $idM");
                }
            }
            $stmtU = $conn->prepare("UPDATE partidas SET cantidad = ?, precio_unitario = ?, descuento_porcentaje = ?, subtotal = ?, fecha_partida = ? WHERE id_partida = ? AND id_nota = ?");
            $stmtU->bind_param("idddsii", $nuevaCant, $nuevoPrecio, $nuevoDesc, $nuevoSub, $nuevaFecha, $idPartida, $idNota);
            $stmtU->execute();
        }
    } elseif ($action === 'admin_del_saved' && $esAdmin) {
        $idPartida = (int)($_POST['id_partida'] ?? 0);
        $resP = $conn->query("SELECT tipo_partida, id_mica, cantidad FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
        if ($pData = $resP->fetch_assoc()) {
            if ($pData['tipo_partida'] === 'mica' && (int)$pData['id_mica'] > 0) {
                $conn->query("UPDATE micas SET stock_actual = stock_actual + " . (int)$pData['cantidad'] . " WHERE id_mica = " . (int)$pData['id_mica']);
            }
            $conn->query("DELETE FROM partidas WHERE id_partida = $idPartida AND id_nota = $idNota");
        }
    } elseif ($action === 'add_abono') {
        $monto = (float)($_POST['monto'] ?? 0);
        if ($monto > 0) {
            $stmtA = $conn->prepare("INSERT INTO abonos (id_nota, monto, fecha, forma_pago) VALUES (?, ?, NOW(), 'Efectivo')");
            $stmtA->bind_param("id", $idNota, $monto);
            $stmtA->execute();
        }
    } elseif ($action === 'update_estatus' && $esAdmin) {
        $nuevoEstatus = $conn->real_escape_string($_POST['estatus'] ?? 'abierta');
        $conn->query("UPDATE notas SET estatus = '$nuevoEstatus' WHERE id_nota = $idNota");
    }

    // Recalcular estado completo para devolver al cliente sin recargar
    $partidasGuardadas = [];
    $resPart = $conn->query("SELECT * FROM partidas WHERE id_nota = $idNota ORDER BY id_partida ASC");
    $totalGuardado = 0.0;
    while ($r = $resPart->fetch_assoc()) {
        $c = (int)$r['cantidad'];
        $pu = (float)$r['precio_unitario'];
        $d = (float)($r['descuento_porcentaje'] ?? 0);
        $s = (float)($r['subtotal'] > 0 ? $r['subtotal'] : ($c * $pu * (1 - ($d / 100))));
        $totalGuardado += $s;
        $partidasGuardadas[] = [
            'id_partida' => (int)$r['id_partida'],
            'tipo_partida' => $r['tipo_partida'],
            'id_mica' => (int)$r['id_mica'],
            'descripcion' => $r['descripcion'],
            'cantidad' => $c,
            'precio_unitario' => $pu,
            'descuento_porcentaje' => $d,
            'subtotal' => round($s, 2),
            'fecha_input' => !empty($r['fecha_partida']) ? date('Y-m-d\TH:i', strtotime($r['fecha_partida'])) : date('Y-m-d\TH:i'),
            'fecha_display' => !empty($r['fecha_partida']) ? date('d/m/y H:i', strtotime($r['fecha_partida'])) : '-'
        ];
    }
    $resAb = $conn->query("SELECT SUM(monto) as total_abonos FROM abonos WHERE id_nota = $idNota");
    $totalAbonosActual = (float)($resAb->fetch_assoc()['total_abonos'] ?? 0);

    $stocks = [];
    $resStAll = $conn->query("SELECT id_mica, stock_actual FROM micas");
    while ($st = $resStAll->fetch_assoc()) {
        $stocks[(int)$st['id_mica']] = (int)$st['stock_actual'];
    }

    echo json_encode([
        'ok' => true,
        'partidas' => $partidasGuardadas,
        'total_guardado' => round($totalGuardado, 2),
        'total_abonos' => round($totalAbonosActual, 2),
        'stocks' => $stocks
    ]);
    exit;
}

include 'header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Procesamiento de Estado de Nota (fallback no-AJAX)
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
<style>
    @media (max-width: 767.98px) {
        .tabla-responsiva-optica th, .tabla-responsiva-optica td { font-size: 0.85rem; padding: 0.45rem 0.35rem; }
        .input-movil { min-height: 36px; font-size: 0.9rem !important; }
    }
    .fila-pendiente { background-color: #fffbeb !important; }
</style>
<!-- Encabezado compacto de la Nota al inicio -->
<div class="card px-3 py-2 shadow-sm mb-3 bg-white border-start border-4 border-primary">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="fw-bold fs-6 text-primary">Nota #<?php echo $idNota; ?></span>
            <span class="text-muted small">|</span>
            <span class="fw-semibold small text-dark">Cliente: <?php echo $clienteLabel; ?></span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-info text-dark" id="badgeEstatusNota">Estatus: <?php echo ucfirst(htmlspecialchars($nota['estatus'])); ?></span>
        </div>
    </div>
</div>

<div id="alertaFlotante" class="alert d-none shadow-sm mb-3 py-2 small" role="alert"></div>
<div class="row g-3 g-md-4">
    <div class="col-lg-8 order-2 order-lg-1">
        <!-- Carrito temporal de partidas por guardar -->
        <div class="card p-3 p-md-4 shadow-sm mb-3 border-warning" id="cardPendientes" style="display:none;">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                <h5 class="mb-0 text-warning-emphasis fw-bold">🛒 Partidas por Guardar (<span id="countPendientes">0</span>)</h5>
                <div class="d-flex gap-2">
                    <button type="button" id="btnLimpiarPendientes" class="btn btn-sm btn-outline-secondary">Vaciar</button>
                    <button type="button" id="btnGuardarPartidas" class="btn btn-success fw-bold px-3">💾 Guardar Partidas</button>
                </div>
            </div>
            <p class="small text-muted mb-2">Puedes editar cantidad, precio, descuento o eliminar partidas antes de guardarlas definitivamente.</p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle tabla-responsiva-optica mb-0" id="tablaPendientes">
                    <thead class="table-warning">
                        <tr>
                            <th>Tipo</th>
                            <th style="min-width:150px;">Descripción</th>
                            <th class="text-center" style="width:75px;">Cant.</th>
                            <th style="width:105px;">P. Unit ($)</th>
                            <th class="text-center" style="width:85px;">Desc %</th>
                            <th class="text-end">Subtotal</th>
                            <th style="width:155px;">Fecha</th>
                            <th class="text-center" style="width:50px;">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyPendientes"></tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="5" class="text-end">Subtotal en Captura:</td>
                            <td class="text-end text-primary" id="subtotalPendientesLabel">$0.00</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Partidas ya guardadas en la nota -->
        <div class="card p-3 p-md-4 shadow-sm">
            <h6 class="fw-bold text-secondary mb-2">📋 Partidas Guardadas en la Nota</h6>
            <div class="table-responsive">
                <table class="table table-hover align-middle tabla-responsiva-optica mb-0" id="tablaPartidas">
                    <thead class="table-light">
                        <tr>
                            <th onclick="sortTable(0)" style="cursor:pointer;">Tipo</th>
                            <th onclick="sortTable(1)" style="cursor:pointer; min-width:150px;">Descripción</th>
                            <th class="text-center">Cant.</th>
                            <th>P. Unitario</th>
                            <th class="text-center">Desc. %</th>
                            <th class="text-end">Subtotal</th>
                            <th>Fecha</th>
                            <?php if($esAdmin): ?><th class="text-center">Acción (Admin)</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="tbodyGuardadas"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4 order-1 order-lg-2">
        <div class="card p-3 p-md-4 shadow-sm mb-3 border-primary">
            <h5 class="text-primary fw-bold mb-2">👓 Agregar Mica</h5>
            <div class="mb-3 p-2 bg-light border border-primary rounded">
                <label class="small fw-bold text-primary mb-1">🔫 Escanear Código de Barras (Pistola):</label>
                <div class="input-group input-group-sm">
                    <input type="text" id="inpPistolaCB" class="form-control font-monospace" placeholder="Pistolea el sobre aquí y presiona Enter..." autocomplete="off">
                    <button type="button" id="btnPistolaCB" class="btn btn-primary fw-bold">Agregar</button>
                </div>
                <div id="feedbackPistolaCB" class="small mt-1 d-none"></div>
            </div>
            <form id="formMicaNota" onsubmit="return false;">
                <label class="small text-muted mb-1">O selecciona manualmente (Marca | Tratamiento | Graduación | Stock):</label>
                <select name="id_mica" id="selMica" class="select-filtrable form-select" required>
                    <option value="">Seleccione mica...</option>
                    <?php
                    $micasCatalogo = [];
                    $m = $conn->query("SELECT m.*, mar.nombre as marca, t.nombre as tratamiento, t.precio_base as precio_tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi
                                       FROM micas m
                                       JOIN marcas mar ON m.id_marca = mar.id_marca
                                       JOIN graduaciones g ON m.id_grad = g.id_grad
                                       JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                       WHERE m.stock_actual > 0
                                       ORDER BY mar.nombre ASC, t.nombre ASC, g.esf ASC");
                    while($r = $m->fetch_assoc()) {
                        $adiVal = ((float)$r['adi'] != 0.00) ? $r['adi'] : $r['grad_adi'];
                        $grad = formatoGrad($r['esf'], $r['cil'], $r['eje'], $adiVal);
                        $baseLabel = "{$r['marca']} | {$r['tratamiento']} | {$grad}";
                        $descPartida = "{$grad} | {$r['marca']} | {$r['tratamiento']}";
                        $pUnit = (float)($r['precio_tratamiento'] > 0 ? $r['precio_tratamiento'] : ($r['precio_venta'] ?? 0.00));
                        $st = (int)$r['stock_actual'];
                        $idM = (int)$r['id_mica'];
                        $esfFmt = ((float)$r['esf'] >= 0 ? '+' : '-') . sprintf('%0.2f', abs((float)$r['esf']));
                        $cilFmt = '-' . sprintf('%0.2f', abs((float)$r['cil']));
                        $micasCatalogo[$idM] = [
                            'id_mica' => $idM,
                            'id_marca' => (int)$r['id_marca'],
                            'id_material' => (int)$r['id_material'],
                            'id_tratamiento' => (int)$r['id_tratamiento'],
                            'esf_str' => $esfFmt,
                            'cil_str' => $cilFmt,
                            'base_label' => $baseLabel,
                            'desc_partida' => $descPartida,
                            'precio' => $pUnit,
                            'stock_db' => $st
                        ];
                        echo "<option value='{$idM}' data-precio='{$pUnit}' data-base='" . htmlspecialchars($baseLabel, ENT_QUOTES) . "' data-desc='" . htmlspecialchars($descPartida, ENT_QUOTES) . "'>{$baseLabel} (Stock: {$st})</option>";
                    }
                    ?>
                </select>
                <div class="small mt-1 text-end" id="infoStockDisponible"></div>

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
                    <button type="button" id="btnAgregarMicaLista" class="btn btn-primary w-100 fw-bold">+ Agregar a Lista por Guardar</button>
                </div>
            </form>
        </div>

        <?php
        $conn->query("CREATE TABLE IF NOT EXISTS servicios_catalogo (
            id_servicio INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL UNIQUE,
            precio_base DECIMAL(10,2) NOT NULL DEFAULT 0.00
        )");
        $resCountServN = $conn->query("SELECT COUNT(*) as total FROM servicios_catalogo");
        if ($resCountServN && $resCountServN->fetch_assoc()['total'] == 0) {
            $conn->query("INSERT IGNORE INTO servicios_catalogo (nombre, precio_base) VALUES 
                ('Bisel', 0.00), ('Reparacion', 0.00), ('Taladro', 0.00), ('Facetado', 0.00), ('Ranurado', 0.00)");
        }
        $serviciosCat = [];
        $resServCat = $conn->query("SELECT * FROM servicios_catalogo ORDER BY id_servicio ASC");
        if ($resServCat) {
            while ($sc = $resServCat->fetch_assoc()) {
                $serviciosCat[] = $sc;
            }
        }
        $precioPrimerServ = isset($serviciosCat[0]) ? number_format((float)$serviciosCat[0]['precio_base'], 2, '.', '') : '0.00';
        ?>
        <div class="card p-3 p-md-4 shadow-sm mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="fw-bold mb-0">🔧 Agregar Servicio</h5>
                <a href="catalogos.php" class="btn btn-sm btn-outline-secondary py-0 px-2 small" title="Configurar precios base">⚙️ Precios</a>
            </div>
            <form class="d-flex flex-column gap-2" id="formServicioNota" onsubmit="return false;">
                <select name="tipo_servicio" id="selTipoServicio" class="form-select">
                    <?php foreach ($serviciosCat as $sc): ?>
                        <option value="<?php echo htmlspecialchars($sc['nombre'], ENT_QUOTES); ?>" data-precio="<?php echo number_format((float)$sc['precio_base'], 2, '.', ''); ?>">
                            <?php echo htmlspecialchars($sc['nombre']); ?> ($<?php echo number_format((float)$sc['precio_base'], 2); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="row g-2">
                    <div class="col-4">
                        <label class="small text-muted">Cantidad:</label>
                        <input type="number" name="cantidad_servicio" id="servCantidad" class="form-control text-center" value="1" min="1" required>
                    </div>
                    <div class="col-8">
                        <label class="small text-muted">Precio Unitario ($):</label>
                        <input type="number" name="precio" id="servPrecio" class="form-control text-end" step="0.01" placeholder="Precio" value="<?php echo $precioPrimerServ; ?>" required>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="small text-muted">Desc (%):</label>
                        <div class="input-group">
                            <input type="number" step="1" min="0" max="100" name="descuento_servicio" id="servDescuento" class="form-control text-center" value="0">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="small text-muted">Precio Final ($):</label>
                        <input type="text" id="servPrecioFinal" class="form-control text-end fw-bold text-success bg-light" value="$0.00" readonly>
                    </div>
                </div>
                <button type="button" id="btnAgregarServLista" class="btn btn-warning fw-bold mt-1">+ Agregar Servicio a Lista</button>
            </form>
        </div>

        <div class="card p-3 p-md-4 shadow-sm mb-3 border-success">
            <h5 class="fw-bold mb-2">📊 Resumen en Tiempo Real</h5>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Guardado en Nota:</span>
                <span id="resTotalGuardado">$<?php echo number_format($totalVenta, 2); ?></span>
            </div>
            <div class="d-flex justify-content-between small text-warning-emphasis mb-1" id="rowResumenPendiente" style="display:none;">
                <span>+ Por Guardar (en lista):</span>
                <span id="resTotalPendiente">$0.00</span>
            </div>
            <div class="d-flex justify-content-between fw-bold border-top pt-1 mb-1">
                <span>Total Proyectado:</span>
                <span id="resTotalProyectado">$<?php echo number_format($totalVenta, 2); ?></span>
            </div>
            <div class="d-flex justify-content-between text-success mb-2">
                <span>Pagado (Abonos):</span>
                <span id="resTotalPagado">$<?php echo number_format($totalAbonos, 2); ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded">
                <span class="fw-bold">Saldo Pendiente:</span>
                <h4 class="text-primary mb-0 fw-bold" id="resSaldoPendiente">$<?php echo number_format($saldoPendiente, 2); ?></h4>
            </div>
        </div>

        <div class="card p-3 p-md-4 shadow-sm mb-3">
            <h5 class="fw-bold mb-2">💵 Registrar Abono</h5>
            <form id="formAbonoAjax" class="d-flex gap-2" onsubmit="return false;">
                <input type="number" name="monto" id="inputMontoAbono" class="form-control" step="0.01" min="0.01" placeholder="Monto $" required>
                <button type="submit" class="btn btn-success fw-bold px-3">Pagar</button>
            </form>
        </div>

        <?php if($esAdmin): ?>
        <form id="formEstatusAjax" class="card p-3 shadow-sm mb-3" onsubmit="return false;">
            <label class="fw-bold small mb-1">Estado de Nota (Admin):</label>
            <div class="d-flex gap-2">
                <select name="estatus" id="selEstatusNota" class="form-select">
                    <option value="abierta" <?php echo $nota['estatus'] == 'abierta' ? 'selected' : ''; ?>>Abierta</option>
                    <option value="cerrada" <?php echo $nota['estatus'] == 'cerrada' ? 'selected' : ''; ?>>Cerrada</option>
                    <option value="cancelada" <?php echo $nota['estatus'] == 'cancelada' ? 'selected' : ''; ?>>Cancelada</option>
                </select>
                <button type="submit" class="btn btn-warning fw-bold">Guardar</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php
$partidasInit = [];
$resPInit = $conn->query("SELECT * FROM partidas WHERE id_nota = $idNota ORDER BY id_partida ASC");
while ($r = $resPInit->fetch_assoc()) {
    $c = (int)$r['cantidad'];
    $pu = (float)$r['precio_unitario'];
    $d = (float)($r['descuento_porcentaje'] ?? 0);
    $s = (float)($r['subtotal'] > 0 ? $r['subtotal'] : ($c * $pu * (1 - ($d / 100))));
    $partidasInit[] = [
        'id_partida' => (int)$r['id_partida'],
        'tipo_partida' => $r['tipo_partida'],
        'id_mica' => (int)$r['id_mica'],
        'descripcion' => $r['descripcion'],
        'cantidad' => $c,
        'precio_unitario' => $pu,
        'descuento_porcentaje' => $d,
        'subtotal' => round($s, 2),
        'fecha_input' => !empty($r['fecha_partida']) ? date('Y-m-d\TH:i', strtotime($r['fecha_partida'])) : date('Y-m-d\TH:i'),
        'fecha_display' => !empty($r['fecha_partida']) ? date('d/m/y H:i', strtotime($r['fecha_partida'])) : '-'
    ];
}
?>
<script>
var ES_ADMIN = <?php echo $esAdmin ? 'true' : 'false'; ?>;
var ID_NOTA = <?php echo (int)$idNota; ?>;
var CATALOGO_MICAS = <?php echo json_encode($micasCatalogo ?? []); ?>;
var PARTIDAS_GUARDADAS = <?php echo json_encode($partidasInit); ?>;
var TOTAL_GUARDADO = <?php echo round((float)$totalVenta, 2); ?>;
var TOTAL_ABONOS = <?php echo round((float)$totalAbonos, 2); ?>;
var PARTIDAS_PENDIENTES = [];

function fmtMoney(n) {
    return '$' + (parseFloat(n) || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function ahoraInputLocal() {
    var d = new Date();
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
    return d.toISOString().slice(0, 16);
}

function mostrarAlerta(msg, tipo) {
    var $a = $('#alertaFlotante');
    $a.removeClass('d-none alert-success alert-danger alert-warning').addClass('alert-' + (tipo || 'success')).html(msg);
    setTimeout(function() { $a.addClass('d-none'); }, 4000);
}

function stockDisponibleMica(idMica, excludeIdx) {
    if (!CATALOGO_MICAS[idMica]) return 0;
    var base = parseInt(CATALOGO_MICAS[idMica].stock_db, 10) || 0;
    var usado = 0;
    for (var i = 0; i < PARTIDAS_PENDIENTES.length; i++) {
        if (excludeIdx !== undefined && i === excludeIdx) continue;
        if (PARTIDAS_PENDIENTES[i].tipo_partida === 'mica' && parseInt(PARTIDAS_PENDIENTES[i].id_mica, 10) === parseInt(idMica, 10)) {
            usado += (parseInt(PARTIDAS_PENDIENTES[i].cantidad, 10) || 0);
        }
    }
    return Math.max(0, base - usado);
}

function actualizarEtiquetasStockSelect() {
    $('#selMica option').each(function() {
        var val = parseInt($(this).val(), 10);
        if (val && CATALOGO_MICAS[val]) {
            var disp = stockDisponibleMica(val);
            $(this).text(CATALOGO_MICAS[val].base_label + ' (Stock disp: ' + disp + ')');
            $(this).prop('disabled', disp <= 0);
        }
    });
    if ($('#selMica').hasClass('select2-hidden-accessible')) {
        $('#selMica').trigger('change.select2');
    }
    var selVal = parseInt($('#selMica').val(), 10);
    if (selVal && CATALOGO_MICAS[selVal]) {
        var d = stockDisponibleMica(selVal);
        $('#infoStockDisponible').html('<span class="badge ' + (d > 0 ? 'bg-info text-dark' : 'bg-danger') + '">Disponible considerando lista: ' + d + '</span>');
    } else {
        $('#infoStockDisponible').html('');
    }
}

function actualizarResumenVivo() {
    var totalPend = 0;
    for (var i = 0; i < PARTIDAS_PENDIENTES.length; i++) {
        var it = PARTIDAS_PENDIENTES[i];
        var sub = (parseFloat(it.cantidad) || 0) * (parseFloat(it.precio_unitario) || 0) * (1 - ((parseFloat(it.descuento_porcentaje) || 0) / 100));
        it.subtotal = Math.round(sub * 100) / 100;
        totalPend += it.subtotal;
    }
    var proyectado = TOTAL_GUARDADO + totalPend;
    var saldo = proyectado - TOTAL_ABONOS;

    $('#resTotalGuardado').text(fmtMoney(TOTAL_GUARDADO));
    if (PARTIDAS_PENDIENTES.length > 0) {
        $('#rowResumenPendiente').show();
        $('#resTotalPendiente').text(fmtMoney(totalPend));
    } else {
        $('#rowResumenPendiente').hide();
    }
    $('#resTotalProyectado').text(fmtMoney(proyectado));
    $('#resTotalPagado').text(fmtMoney(TOTAL_ABONOS));
    $('#resSaldoPendiente').text(fmtMoney(saldo));
    $('#subtotalPendientesLabel').text(fmtMoney(totalPend));
}

function renderPendientes() {
    var $tb = $('#tbodyPendientes');
    $tb.empty();
    if (PARTIDAS_PENDIENTES.length === 0) {
        $('#cardPendientes').hide();
        actualizarResumenVivo();
        actualizarEtiquetasStockSelect();
        return;
    }
    $('#cardPendientes').show();
    $('#countPendientes').text(PARTIDAS_PENDIENTES.length);

    for (var i = 0; i < PARTIDAS_PENDIENTES.length; i++) {
        var it = PARTIDAS_PENDIENTES[i];
        var sub = (parseFloat(it.cantidad) || 0) * (parseFloat(it.precio_unitario) || 0) * (1 - ((parseFloat(it.descuento_porcentaje) || 0) / 100));
        it.subtotal = Math.round(sub * 100) / 100;
        var badgeClass = it.tipo_partida === 'mica' ? 'bg-primary' : 'bg-secondary';
        var tr = '<tr class="fila-pendiente" data-idx="' + i + '">' +
            '<td><span class="badge ' + badgeClass + '">' + it.tipo_partida + '</span></td>' +
            '<td><strong>' + $('<div>').text(it.descripcion).html() + '</strong></td>' +
            '<td><input type="number" min="1" class="form-control form-control-sm text-center input-movil pend-cant" data-idx="' + i + '" value="' + it.cantidad + '"></td>' +
            '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end input-movil pend-precio" data-idx="' + i + '" value="' + parseFloat(it.precio_unitario).toFixed(2) + '"></td>' +
            '<td><input type="number" step="1" min="0" max="100" class="form-control form-control-sm text-center input-movil pend-desc" data-idx="' + i + '" value="' + parseFloat(it.descuento_porcentaje) + '"></td>' +
            '<td class="text-end fw-bold text-success pend-sub-cell">' + fmtMoney(it.subtotal) + '</td>' +
            '<td><input type="datetime-local" class="form-control form-control-sm input-movil pend-fecha" data-idx="' + i + '" value="' + it.fecha_partida + '"></td>' +
            '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-quitar-pend" data-idx="' + i + '" title="Quitar">✕</button></td>' +
            '</tr>';
        $tb.append(tr);
    }
    actualizarResumenVivo();
    actualizarEtiquetasStockSelect();
}

function renderGuardadas() {
    var $tb = $('#tbodyGuardadas');
    $tb.empty();
    if (PARTIDAS_GUARDADAS.length === 0) {
        var cols = ES_ADMIN ? 8 : 7;
        $tb.append('<tr><td colspan="' + cols + '" class="text-center text-muted py-3">No hay partidas guardadas en esta nota.</td></tr>');
        return;
    }
    for (var i = 0; i < PARTIDAS_GUARDADAS.length; i++) {
        var r = PARTIDAS_GUARDADAS[i];
        var badgeClass = r.tipo_partida === 'mica' ? 'bg-primary' : 'bg-secondary';
        if (ES_ADMIN) {
            var trAdmin = '<tr data-id="' + r.id_partida + '">' +
                '<td><span class="badge ' + badgeClass + '">' + r.tipo_partida + '</span></td>' +
                '<td><strong>' + $('<div>').text(r.descripcion).html() + '</strong></td>' +
                '<td style="width:75px;"><input type="number" min="1" class="form-control form-control-sm text-center input-movil adm-cant" value="' + r.cantidad + '"></td>' +
                '<td style="width:105px;"><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end input-movil adm-precio" value="' + parseFloat(r.precio_unitario).toFixed(2) + '"></td>' +
                '<td style="width:80px;"><input type="number" step="1" min="0" max="100" class="form-control form-control-sm text-center input-movil adm-desc" value="' + parseFloat(r.descuento_porcentaje) + '"></td>' +
                '<td class="text-end fw-bold text-success">' + fmtMoney(r.subtotal) + '</td>' +
                '<td style="width:155px;"><input type="datetime-local" class="form-control form-control-sm input-movil adm-fecha" value="' + r.fecha_input + '"></td>' +
                '<td class="text-center text-nowrap">' +
                    '<button type="button" class="btn btn-sm btn-outline-success me-1 btn-adm-save" data-id="' + r.id_partida + '" title="Guardar cambios">✓</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger btn-adm-del" data-id="' + r.id_partida + '" title="Eliminar partida">✕</button>' +
                '</td></tr>';
            $tb.append(trAdmin);
        } else {
            var trUser = '<tr>' +
                '<td><span class="badge ' + badgeClass + '">' + r.tipo_partida + '</span></td>' +
                '<td><strong>' + $('<div>').text(r.descripcion).html() + '</strong></td>' +
                '<td class="text-center fw-bold">' + r.cantidad + '</td>' +
                '<td>' + fmtMoney(r.precio_unitario) + '</td>' +
                '<td class="text-center text-danger">' + (r.descuento_porcentaje > 0 ? parseFloat(r.descuento_porcentaje).toFixed(1) + '%' : '0%') + '</td>' +
                '<td class="text-end fw-bold text-success">' + fmtMoney(r.subtotal) + '</td>' +
                '<td class="small text-muted">' + r.fecha_display + '</td>' +
                '</tr>';
            $tb.append(trUser);
        }
    }
}

function sincronizarRespuestaServidor(res) {
    if (res.partidas) PARTIDAS_GUARDADAS = res.partidas;
    if (typeof res.total_guardado !== 'undefined') TOTAL_GUARDADO = parseFloat(res.total_guardado) || 0;
    if (typeof res.total_abonos !== 'undefined') TOTAL_ABONOS = parseFloat(res.total_abonos) || 0;
    if (res.stocks) {
        for (var idM in res.stocks) {
            if (CATALOGO_MICAS[idM]) {
                CATALOGO_MICAS[idM].stock_db = parseInt(res.stocks[idM], 10) || 0;
            }
        }
    }
    renderGuardadas();
    renderPendientes();
}

$(document).ready(function() {
    renderGuardadas();
    renderPendientes();

    function recalcularMica() {
        var cant = parseFloat($('#micaCantidad').val()) || 0;
        var pUnit = parseFloat($('#micaPrecio').val()) || 0;
        var descPorc = parseFloat($('#micaDescuento').val()) || 0;
        if (descPorc < 0) descPorc = 0;
        if (descPorc > 100) descPorc = 100;
        var totalFinal = cant * pUnit * (1 - (descPorc / 100));
        $('#micaPrecioFinal').val('$' + totalFinal.toFixed(2));
    }

    function recalcularServicio() {
        var cant = parseFloat($('#servCantidad').val()) || 0;
        var precio = parseFloat($('#servPrecio').val()) || 0;
        var descPorc = parseFloat($('#servDescuento').val()) || 0;
        if (descPorc < 0) descPorc = 0;
        if (descPorc > 100) descPorc = 100;
        var finalServ = cant * precio * (1 - (descPorc / 100));
        $('#servPrecioFinal').val('$' + finalServ.toFixed(2));
    }

    $('#selMica').on('change', function() {
        var val = parseInt($(this).val(), 10);
        if (val && CATALOGO_MICAS[val]) {
            $('#micaPrecio').val(parseFloat(CATALOGO_MICAS[val].precio).toFixed(2));
        }
        actualizarEtiquetasStockSelect();
        recalcularMica();
    });

    $('#selTipoServicio').on('change', function() {
        var pBase = $(this).find(':selected').data('precio');
        if (typeof pBase !== 'undefined') {
            $('#servPrecio').val(parseFloat(pBase).toFixed(2));
        }
        recalcularServicio();
    });

    $('#micaCantidad, #micaPrecio, #micaDescuento').on('input change keyup', recalcularMica);
    $('#servCantidad, #servPrecio, #servDescuento').on('input change keyup', recalcularServicio);
    recalcularMica();
    recalcularServicio();

    // Pistola de Código de Barras en Nota de Venta
    function procesarDisparoPistolaCB() {
        var raw = ($('#inpPistolaCB').val() || '').trim();
        if (!raw) return;

        if (typeof window.decodificarCBUniversal !== 'function') {
            mostrarAlerta('El motor de códigos de barras no está cargado.', 'danger');
            return;
        }

        var res = window.decodificarCBUniversal(raw);
        var $fb = $('#feedbackPistolaCB');
        if (!res.ok) {
            $fb.removeClass('d-none text-success').addClass('text-danger fw-bold').text('❌ ' + res.error);
            $('#inpPistolaCB').select();
            return;
        }

        // Buscar la mica decodificada en CATALOGO_MICAS (priorizando coincidencia exacta con material, o por marca+tratamiento+graduación)
        var idMicaEncontrada = 0;
        for (var idKey in CATALOGO_MICAS) {
            var m = CATALOGO_MICAS[idKey];
            if (m.id_marca === res.id_marca && m.id_tratamiento === res.id_tratamiento && m.esf_str === res.esfStr && m.cil_str === res.cilStr && m.id_material === res.id_material) {
                idMicaEncontrada = parseInt(idKey, 10);
                break;
            }
        }
        // Fallback por si el material en BD fue dado de alta distinto (ej. CR vs HiIndex) pero coincide marca+tratamiento+graduación
        if (!idMicaEncontrada) {
            for (var idKey2 in CATALOGO_MICAS) {
                var m2 = CATALOGO_MICAS[idKey2];
                if (m2.id_marca === res.id_marca && m2.id_tratamiento === res.id_tratamiento && m2.esf_str === res.esfStr && m2.cil_str === res.cilStr) {
                    idMicaEncontrada = parseInt(idKey2, 10);
                    break;
                }
            }
        }

        if (!idMicaEncontrada || !CATALOGO_MICAS[idMicaEncontrada]) {
            var descBuscada = res.marca_nombre + ' | ' + res.tratamiento_nombre + ' | ' + res.gradLabel;
            $fb.removeClass('d-none text-success').addClass('text-danger fw-bold').text('⚠️ Sin stock o no registrada en inventario: ' + descBuscada);
            mostrarAlerta('La mica escaneada (' + descBuscada + ') no tiene stock disponible en inventario.', 'warning');
            $('#inpPistolaCB').select();
            return;
        }

        var disp = stockDisponibleMica(idMicaEncontrada);
        var infoM = CATALOGO_MICAS[idMicaEncontrada];
        if (disp < 1) {
            $fb.removeClass('d-none text-success').addClass('text-danger fw-bold').text('⚠️ Stock agotado para: ' + infoM.base_label);
            mostrarAlerta('Stock insuficiente para ' + infoM.base_label, 'danger');
            $('#inpPistolaCB').select();
            return;
        }

        var descActual = Math.max(0, Math.min(100, parseFloat($('#micaDescuento').val()) || 0));
        // Si ya está en PARTIDAS_PENDIENTES con el mismo precio y descuento, sumar +1 a la cantidad
        var agregadaEnExistente = false;
        for (var i = 0; i < PARTIDAS_PENDIENTES.length; i++) {
            var p = PARTIDAS_PENDIENTES[i];
            if (p.tipo_partida === 'mica' && parseInt(p.id_mica, 10) === idMicaEncontrada && Math.abs(parseFloat(p.descuento_porcentaje) - descActual) < 0.01) {
                p.cantidad = parseInt(p.cantidad, 10) + 1;
                agregadaEnExistente = true;
                break;
            }
        }

        if (!agregadaEnExistente) {
            PARTIDAS_PENDIENTES.push({
                tipo_partida: 'mica',
                id_mica: idMicaEncontrada,
                descripcion: infoM.desc_partida,
                cantidad: 1,
                precio_unitario: parseFloat(infoM.precio) || 0,
                descuento_porcentaje: descActual,
                fecha_partida: ahoraInputLocal()
            });
        }

        renderPendientes();
        $fb.removeClass('d-none text-danger').addClass('text-success fw-bold').text('✅ Agregada: ' + infoM.base_label);
        $('#inpPistolaCB').val('').focus();
    }

    $('#inpPistolaCB').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            procesarDisparoPistolaCB();
        }
    });

    $('#btnPistolaCB').on('click', function() {
        procesarDisparoPistolaCB();
    });

    // Agregar Mica al carrito temporal
    $('#btnAgregarMicaLista').on('click', function() {
        var idMica = parseInt($('#selMica').val(), 10);
        if (!idMica || !CATALOGO_MICAS[idMica]) {
            mostrarAlerta('Seleccione una mica válida.', 'warning');
            return;
        }
        var cant = parseInt($('#micaCantidad').val(), 10) || 0;
        var disp = stockDisponibleMica(idMica);
        if (cant <= 0) {
            mostrarAlerta('La cantidad debe ser mayor a 0.', 'warning');
            return;
        }
        if (cant > disp) {
            mostrarAlerta('Stock insuficiente considerando las partidas en lista. Disponible: ' + disp, 'danger');
            return;
        }
        var pUnit = parseFloat($('#micaPrecio').val()) || 0;
        var desc = Math.max(0, Math.min(100, parseFloat($('#micaDescuento').val()) || 0));

        PARTIDAS_PENDIENTES.push({
            tipo_partida: 'mica',
            id_mica: idMica,
            descripcion: CATALOGO_MICAS[idMica].desc_partida,
            cantidad: cant,
            precio_unitario: pUnit,
            descuento_porcentaje: desc,
            fecha_partida: ahoraInputLocal()
        });

        $('#micaCantidad').val(1);
        $('#micaDescuento').val(0);
        $('#selMica').val('').trigger('change');
        renderPendientes();
    });

    // Agregar Servicio al carrito temporal
    $('#btnAgregarServLista').on('click', function() {
        var tipo = $('#selTipoServicio').val();
        var cant = Math.max(1, parseInt($('#servCantidad').val(), 10) || 1);
        var precio = parseFloat($('#servPrecio').val()) || 0;
        var desc = Math.max(0, Math.min(100, parseFloat($('#servDescuento').val()) || 0));

        PARTIDAS_PENDIENTES.push({
            tipo_partida: tipo,
            id_mica: 0,
            descripcion: tipo,
            cantidad: cant,
            precio_unitario: precio,
            descuento_porcentaje: desc,
            fecha_partida: ahoraInputLocal()
        });

        $('#servCantidad').val('1');
        var pBase = $('#selTipoServicio').find(':selected').data('precio') || '0.00';
        $('#servPrecio').val(parseFloat(pBase).toFixed(2));
        $('#servDescuento').val('0');
        recalcularServicio();
        renderPendientes();
    });

    // Edición en vivo dentro de la tabla de partidas pendientes
    $(document).on('input change', '.pend-cant, .pend-precio, .pend-desc, .pend-fecha', function() {
        var idx = parseInt($(this).data('idx'), 10);
        var item = PARTIDAS_PENDIENTES[idx];
        if (!item) return;
        var $tr = $(this).closest('tr');
        var nCant = Math.max(1, parseInt($tr.find('.pend-cant').val(), 10) || 1);

        if (item.tipo_partida === 'mica') {
            var maxDisp = stockDisponibleMica(item.id_mica, idx);
            if (nCant > maxDisp) {
                nCant = maxDisp;
                $tr.find('.pend-cant').val(nCant);
                mostrarAlerta('Máximo stock disponible para esta mica: ' + maxDisp, 'warning');
            }
        }
        var nPrecio = Math.max(0, parseFloat($tr.find('.pend-precio').val()) || 0);
        var nDesc = Math.max(0, Math.min(100, parseFloat($tr.find('.pend-desc').val()) || 0));
        var nFecha = $tr.find('.pend-fecha').val();

        item.cantidad = nCant;
        item.precio_unitario = nPrecio;
        item.descuento_porcentaje = nDesc;
        item.fecha_partida = nFecha;
        item.subtotal = Math.round((nCant * nPrecio * (1 - (nDesc / 100))) * 100) / 100;

        $tr.find('.pend-sub-cell').text(fmtMoney(item.subtotal));
        actualizarResumenVivo();
        actualizarEtiquetasStockSelect();
    });

    // Quitar partida pendiente
    $(document).on('click', '.btn-quitar-pend', function() {
        var idx = parseInt($(this).data('idx'), 10);
        PARTIDAS_PENDIENTES.splice(idx, 1);
        renderPendientes();
    });

    $('#btnLimpiarPendientes').on('click', function() {
        if (confirm('¿Vaciar todas las partidas pendientes sin guardar?')) {
            PARTIDAS_PENDIENTES = [];
            renderPendientes();
        }
    });

    // Guardar lote de partidas por AJAX
    $('#btnGuardarPartidas').on('click', function() {
        if (PARTIDAS_PENDIENTES.length === 0) return;
        var $btn = $(this);
        $btn.prop('disabled', true).text('Guardando...');
        $.post('nota.php?id=' + ID_NOTA, {
            ajax_action: 'save_batch',
            items: JSON.stringify(PARTIDAS_PENDIENTES)
        }, function(res) {
            $btn.prop('disabled', false).html('💾 Guardar Partidas');
            if (res && res.ok) {
                PARTIDAS_PENDIENTES = [];
                sincronizarRespuestaServidor(res);
                mostrarAlerta('Partidas guardadas correctamente en la nota.', 'success');
            } else {
                mostrarAlerta((res && res.msg) ? res.msg : 'Error al guardar partidas.', 'danger');
            }
        }, 'json').fail(function() {
            $btn.prop('disabled', false).html('💾 Guardar Partidas');
            mostrarAlerta('Error de conexión al guardar.', 'danger');
        });
    });

    // Acciones exclusivas de Administrador sobre partidas ya guardadas
    $(document).on('click', '.btn-adm-save', function() {
        var idP = $(this).data('id');
        var $tr = $(this).closest('tr');
        $.post('nota.php?id=' + ID_NOTA, {
            ajax_action: 'admin_edit_saved',
            id_partida: idP,
            cantidad: $tr.find('.adm-cant').val(),
            precio_unitario: $tr.find('.adm-precio').val(),
            descuento_porcentaje: $tr.find('.adm-desc').val(),
            fecha_partida: $tr.find('.adm-fecha').val()
        }, function(res) {
            if (res && res.ok) {
                sincronizarRespuestaServidor(res);
                mostrarAlerta('Partida actualizada.', 'success');
            } else {
                mostrarAlerta((res && res.msg) ? res.msg : 'Error al actualizar.', 'danger');
            }
        }, 'json');
    });

    $(document).on('click', '.btn-adm-del', function() {
        if (!confirm('¿Eliminar esta partida guardada? Se devolverá el stock si es mica.')) return;
        var idP = $(this).data('id');
        $.post('nota.php?id=' + ID_NOTA, {
            ajax_action: 'admin_del_saved',
            id_partida: idP
        }, function(res) {
            if (res && res.ok) {
                sincronizarRespuestaServidor(res);
                mostrarAlerta('Partida eliminada.', 'success');
            }
        }, 'json');
    });

    // Registrar abono por AJAX
    $('#formAbonoAjax').on('submit', function(e) {
        e.preventDefault();
        var monto = parseFloat($('#inputMontoAbono').val()) || 0;
        if (monto <= 0) return;
        $.post('nota.php?id=' + ID_NOTA, {
            ajax_action: 'add_abono',
            monto: monto
        }, function(res) {
            if (res && res.ok) {
                $('#inputMontoAbono').val('');
                sincronizarRespuestaServidor(res);
                mostrarAlerta('Abono registrado correctamente.', 'success');
            }
        }, 'json');
    });

    // Actualizar estatus por AJAX
    $('#formEstatusAjax').on('submit', function(e) {
        e.preventDefault();
        var est = $('#selEstatusNota').val();
        $.post('nota.php?id=' + ID_NOTA, {
            ajax_action: 'update_estatus',
            estatus: est
        }, function(res) {
            if (res && res.ok) {
                $('#badgeEstatusNota').text('Estatus: ' + est.charAt(0).toUpperCase() + est.slice(1));
                mostrarAlerta('Estatus de la nota actualizado.', 'success');
            }
        }, 'json');
    });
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

