<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';

// Manejo de actualización rápida de stock vía AJAX (Conteo Físico)
if (isset($_POST['ajax_conteo'])) {
    $id_mica = (int)$_POST['id_mica'];
    $nuevoStock = (int)$_POST['nuevo_stock'];

    if ($nuevoStock < 0) {
        responderJSON(['status' => 'error', 'message' => 'Stock no puede ser negativo']);
    }

    $res = $conn->query("SELECT stock_actual FROM micas WHERE id_mica = $id_mica");
    if ($row = $res->fetch_assoc()) {
        $stockAnterior = (int)$row['stock_actual'];
        $diferencia = $nuevoStock - $stockAnterior;

        $conn->query("UPDATE micas SET stock_actual = $nuevoStock WHERE id_mica = $id_mica");

        if ($diferencia != 0) {
            $comentario = "Ajuste por Conteo Físico (Dif: " . ($diferencia > 0 ? '+' . $diferencia : $diferencia) . ")";
            registrarMovimientoKardex($conn, $id_mica, 'ajuste_fisico', abs($diferencia), $stockAnterior, $nuevoStock, $comentario);

            if (!isset($_SESSION['historial_conteo']) || !is_array($_SESSION['historial_conteo'])) {
                $_SESSION['historial_conteo'] = [];
            }
            $_SESSION['historial_conteo'][] = [
                'descripcion' => "Ajuste manual Mica #$id_mica ($stockAnterior ➔ $nuevoStock)",
                'hora' => date('H:i:s'),
                'cambios' => [['id_mica' => $id_mica, 'stock_anterior' => $stockAnterior, 'stock_nuevo' => $nuevoStock]]
            ];
        }

        responderJSON([
            'status' => 'OK',
            'id_mica' => $id_mica,
            'stock_nuevo' => $nuevoStock,
            'stock_anterior' => $stockAnterior,
            'diferencia' => $diferencia
        ]);
    }
    responderJSON(['status' => 'error', 'message' => 'Mica no encontrada']);
}

include 'header.php';

$histConteo = (isset($_SESSION['historial_conteo']) && is_array($_SESSION['historial_conteo'])) ? $_SESSION['historial_conteo'] : [];
$histCount = count($histConteo);
$ultimoHist = $histCount > 0 ? end($histConteo) : null;
$ultimaDesc = $ultimoHist ? ($ultimoHist['descripcion'] ?? 'Deshacer') : 'No hay acciones previas';
?>

<!-- Conteo Físico por Lotes con Lector de Códigos de Barras -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card shadow-sm border-primary">
            <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h4 class="mb-0 fs-5"><i class="bi bi-bar-chart-steps"></i> 📊 Conteo Físico por Lotes</h4>
                <div class="d-flex gap-2">
                    <button type="button" id="btnDeshacerConteo" class="btn btn-sm btn-outline-light fw-bold" <?php echo $histCount === 0 ? 'disabled' : ''; ?> title="<?php echo htmlspecialchars($ultimaDesc); ?>">
                        ↩️ Deshacer Último
                    </button>
                    <button class="btn btn-sm btn-outline-light fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseConteoCB" aria-expanded="true">
                        Alternar Panel
                    </button>
                </div>
            </div>
            <div class="collapse show" id="collapseConteoCB">
                <div class="card-body">
                    <div class="alert alert-light border small mb-3">
                        <div class="row align-items-center g-3">
                            <div class="col-lg-8">
                                <strong>🛡️ Flujo de Conteo:</strong> 
                                Usa <strong>"Poner en 0"</strong> para limpiar marcas específicas. 
                                En modo <strong>"🔄 Acumulativo"</strong>, puedes escanear en varias sesiones y sumar micas manualmente abajo.
                            </div>
                            <div class="col-lg-4">
                                <div class="input-group input-group-sm">
                                    <select id="selResetMarca" class="form-select">
                                        <?php
                                        $resMar = $conn->query("SELECT * FROM marcas ORDER BY id_marca ASC");
                                        while ($m = $resMar->fetch_assoc()) echo "<option value='{$m['id_marca']}'>{$m['nombre']}</option>";
                                        ?>
                                    </select>
                                    <select id="selResetTrat" class="form-select">
                                        <option value="0">Todos Trat.</option>
                                        <?php
                                        $resTr = $conn->query("SELECT * FROM tratamientos ORDER BY id_tratamiento ASC");
                                        while ($t = $resTr->fetch_assoc()) echo "<option value='{$t['id_tratamiento']}'>{$t['nombre']}</option>";
                                        ?>
                                    </select>
                                    <button type="button" id="btnResetGrupoCero" class="btn btn-warning fw-bold">Poner en 0</button>
                                </div>
                            </div>
                        </div>
                    </div>
                <div id="alertFeedbackConteoCB" class="alert d-none py-2 mb-3"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="small fw-bold mb-0">Códigos Escaneados:</label>
                            <select id="selUbicacionConteoCB" class="form-select form-select-sm w-auto">
                                <?php
                                $resUb = $conn->query("SELECT * FROM ubicaciones");
                                if ($resUb && $resUb->num_rows > 0) {
                                    while ($u = $resUb->fetch_assoc()) {
                                        echo "<option value='{$u['nombre']}'>Ubic: {$u['nombre']}</option>";
                                    }
                                } else {
                                    echo "<option value='Alm01'>Ubic: Alm01</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <textarea id="txtConteoCB" class="form-control font-monospace" rows="6" placeholder="Escanea o pega aquí los códigos de barras...
0020100120
0020100570
0013100200"></textarea>
                        <div class="d-flex gap-2 mt-2">
                            <button type="button" id="btnCompararConteoCB" class="btn btn-outline-primary fw-bold flex-grow-1">🔍 Sumarizar y Comparar</button>
                            <button type="button" id="btnLimpiarConteoCB" class="btn btn-outline-secondary">Limpiar</button>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <label class="small fw-bold mb-0">Comparativa de Auditoría (Conteo Escaneado vs. Stock Sistema):</label>
                            <div class="d-flex align-items-center gap-3">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="chkIncluirFaltantesCero" checked>
                                    <label class="form-check-label small fw-bold text-danger" for="chkIncluirFaltantesCero" title="Muestra también las micas que tienen existencia en el sistema pero NO aparecieron físicamente en el escaneo (Conteo = 0)">🔍 Mostrar faltantes no escaneados (en 0)</label>
                                </div>
                                <span id="resumenConteoCB" class="small fw-bold text-secondary">0 micas escaneadas | 0 lotes</span>
                            </div>
                        </div>
                        <div id="erroresConteoCB" class="alert alert-warning py-1 px-2 small d-none mb-2"></div>
                        <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0" id="tablaPreviewConteoCB">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th onclick="sortTable(0, 'tablaPreviewConteoCB')">Marca / Tratamiento ↕</th>
                                        <th onclick="sortTable(1, 'tablaPreviewConteoCB')">Material / Serie ↕</th>
                                        <th class="text-center" onclick="sortTable(2, 'tablaPreviewConteoCB')">Graduación ↕</th>
                                        <th class="text-center" onclick="sortTable(3, 'tablaPreviewConteoCB')">En Sistema ↕</th>
                                        <th class="text-center" onclick="sortTable(4, 'tablaPreviewConteoCB')">Escaneado (Lote) ↕</th>
                                        <th class="text-center" onclick="sortTable(5, 'tablaPreviewConteoCB')">Stock Final ↕</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyPreviewConteoCB">
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">Escanea o pega códigos de barras a la izquierda para previsualizar el conteo.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                            <div class="d-flex align-items-center gap-2">
                                <label class="small fw-bold mb-0">Modo de Aplicación:</label>
                                <select id="selModoConteoCB" class="form-select form-select-sm w-auto fw-bold border-primary">
                                    <option value="acumular" selected>🔄 Acumulativo: SUMAR a lo que ya llevo contado (Conteo en partes / desordenado)</option>
                                    <option value="reemplazar">🎯 Reemplazo: Fijar esta cantidad como el total exacto de la graduación</option>
                                </select>
                            </div>
                            <button type="button" id="btnAplicarConteoCB" class="btn btn-success fw-bold px-4" disabled>✅ Aplicar Lote de Conteo</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$snapActivo = isset($_SESSION['snapshot_conteo']) && is_array($_SESSION['snapshot_conteo']) && !empty($_SESSION['snapshot_conteo']);
$snapFecha = $_SESSION['snapshot_fecha'] ?? '';
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h4 class="mb-0 text-primary">🔍 Conteo Físico y Auditoría de Inventario de Micas</h4>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" id="btnTomarSnapshot" class="btn btn-sm btn-outline-dark fw-bold" title="Guarda el stock actual como punto de partida para comparar faltantes/sobrantes al terminar tu conteo">
                        📸 <?php echo $snapActivo ? "Actualizar Foto Inicial ($snapFecha)" : "1. Guardar Foto Inicial antes de contar"; ?>
                    </button>
                    <button type="button" id="btnFiltroDiscrepancias" class="btn btn-sm btn-outline-danger fw-bold" <?php echo !$snapActivo ? 'disabled' : ''; ?>>
                        🚨 Ver Solo Discrepancias (Faltantes / Sobrantes)
                    </button>
                    <?php if ($snapActivo): ?>
                    <button type="button" id="btnLimpiarSnapshot" class="btn btn-sm btn-outline-secondary" title="Cerrar sesión de comparación">✕ Cerrar Auditoría</button>
                    <?php endif; ?>
                </div>
            </div>
            <p class="text-muted small mb-3">
                Usa el buscador general para escribir fragmentos sin importar el orden (ej. <strong>"blue seto -3"</strong> o <strong>"vitrina 1 bifocal"</strong>). Los filtros aplicarán la lógica <code>&&</code> (todos los términos deben coincidir). Puedes editar el conteo físico directamente en la celda y presionar <strong>Enter</strong> para guardar al instante.
            </p>
            
            <div class="row g-3">
                <div class="col-md-9">
                    <input type="text" id="buscadorConteo" data-filter-table="#tablaConteo" data-filter-count="#contadorResultados" class="form-control form-control-lg" placeholder="Escribe términos de búsqueda (ej. seto -2.00 bifocal vitrina)...">
                </div>
                <div class="col-md-3 d-flex align-items-center">
                    <span id="contadorResultados" data-label="registros encontrados" class="badge bg-secondary p-2 w-100 fs-6">Cargando registros...</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="tablaConteo">
                    <thead class="table-dark">
                        <tr>
                            <th onclick="sortTable(0, 'tablaConteo')">Ubicación ↕</th>
                            <th onclick="sortTable(1, 'tablaConteo')">Marca ↕</th>
                            <th onclick="sortTable(2, 'tablaConteo')">Serie ↕</th>
                            <th onclick="sortTable(3, 'tablaConteo')">Graduación ↕</th>
                            <th onclick="sortTable(4, 'tablaConteo')">Material ↕</th>
                            <th onclick="sortTable(5, 'tablaConteo')">Tratamiento ↕</th>
                            <th onclick="sortTable(6, 'tablaConteo')">Visión ↕</th>
                            <th class="text-center" onclick="sortTable(7, 'tablaConteo')">Stock Actual ↕</th>
                            <th class="text-center" onclick="sortTable(8, 'tablaConteo')">Discrepancia (vs Inicial) ↕</th>
                            <th class="text-center" onclick="sortTable(9, 'tablaConteo')">Conteo Físico (Editar) ↕</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyConteo">
                        <?php
                        $snapData = isset($_SESSION['snapshot_conteo']) && is_array($_SESSION['snapshot_conteo']) ? $_SESSION['snapshot_conteo'] : [];
                        $query = "SELECT m.*, mar.nombre as marca_nombre, mat.nombre as material_nombre, t.nombre as tratamiento_nombre, 
                                  g.esf, g.cil, g.eje, g.adi as grad_adi
                                  FROM micas m
                                  JOIN marcas mar ON m.id_marca = mar.id_marca
                                  JOIN materiales mat ON m.id_material = mat.id_material
                                  JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                  JOIN graduaciones g ON m.id_grad = g.id_grad
                                  ORDER BY m.ubicacion ASC, mar.nombre ASC";
                        $res = $conn->query($query);
                        while ($r = $res->fetch_assoc()) {
                            $idMicaRow = (int)$r['id_mica'];
                            $stActualRow = (int)$r['stock_actual'];
                            $esfStr = formatoEsf($r['esf']);
                            $cilStr = formatoCil($r['cil']);
                            $adiVal = resolverAdiVal($r['adi'], $r['grad_adi']);
                            $gradText = formatoGrad($r['esf'], $r['cil'], $r['eje'], $adiVal);

                            $stockClass = ($stActualRow <= 1) ? 'table-danger fw-bold' : '';
                            $badgeCritico = ($stActualRow <= 1) ? '<span class="badge bg-danger ms-1">Crítico</span>' : '';

                            $tieneSnap = array_key_exists($idMicaRow, $snapData);
                            $stInicial = $tieneSnap ? (int)$snapData[$idMicaRow] : $stActualRow;
                            $difSnap = $stActualRow - $stInicial;
                            $tieneDiscrepancia = ($tieneSnap && $difSnap !== 0) ? '1' : '0';

                            if (!$tieneSnap) {
                                $htmlDifSnap = '<span class="text-muted small">—</span>';
                                $sortDif = 0;
                            } elseif ($difSnap === 0) {
                                $htmlDifSnap = "<span class='badge bg-secondary'>0 (Antes: {$stInicial})</span>";
                                $sortDif = 0;
                            } elseif ($difSnap < 0) {
                                $htmlDifSnap = "<span class='badge bg-danger'>{$difSnap} Faltante (Antes: {$stInicial})</span>";
                                $sortDif = $difSnap;
                            } else {
                                $htmlDifSnap = "<span class='badge bg-success'>+{$difSnap} Sobrante (Antes: {$stInicial})</span>";
                                $sortDif = $difSnap;
                            }

                            $adiKeyPart = ($adiVal > 0.001) ? ('|+' . number_format(abs($adiVal), 2, '.', '')) : '';
                            $keyMica = "{$r['id_marca']}|{$r['id_material']}|{$r['id_tratamiento']}|{$r['vision']}|{$r['serie']}|{$esfStr}|{$cilStr}{$adiKeyPart}|{$r['ubicacion']}";
                            echo "<tr class='{$stockClass}' data-key='{$keyMica}' data-id-marca='{$r['id_marca']}' data-marca='" . htmlspecialchars($r['marca_nombre'], ENT_QUOTES) . "' data-id-material='{$r['id_material']}' data-material='" . htmlspecialchars($r['material_nombre'], ENT_QUOTES) . "' data-id-trat='{$r['id_tratamiento']}' data-trat='" . htmlspecialchars($r['tratamiento_nombre'], ENT_QUOTES) . "' data-vision='" . htmlspecialchars($r['vision'], ENT_QUOTES) . "' data-serie='" . htmlspecialchars($r['serie'], ENT_QUOTES) . "' data-esf='{$r['esf']}' data-cil='{$r['cil']}' data-adi='{$adiVal}' data-grad='" . htmlspecialchars($gradText, ENT_QUOTES) . "' data-ubicacion='" . htmlspecialchars($r['ubicacion'], ENT_QUOTES) . "' data-stock='{$stActualRow}' data-inicial='{$stInicial}' data-has-snap='" . ($tieneSnap ? '1' : '0') . "' data-discrepancia='{$tieneDiscrepancia}' data-search='" . strtolower("{$r['ubicacion']} {$r['marca_nombre']} {$r['serie']} {$gradText} {$r['material_nombre']} {$r['tratamiento_nombre']} {$r['vision']} " . ($difSnap < 0 ? 'faltante' : ($difSnap > 0 ? 'sobrante' : ''))) . "'>";
                            echo "<td><span class='badge bg-info text-dark'>{$r['ubicacion']}</span></td>";
                            echo "<td><strong>{$r['marca_nombre']}</strong></td>";
                            echo "<td>{$r['serie']}</td>";
                            echo "<td><code>{$gradText}</code></td>";
                            echo "<td>{$r['material_nombre']}</td>";
                            echo "<td>{$r['tratamiento_nombre']}</td>";
                            echo "<td>{$r['vision']}</td>";
                            echo "<td class='text-center fs-6 cell-stock-actual'>{$stActualRow} {$badgeCritico}</td>";
                            echo "<td class='text-center cell-dif-snap' data-sort='{$sortDif}'>{$htmlDifSnap}</td>";
                            echo "<td class='text-center' style='width: 190px;'>
                                    <div class='input-group input-group-sm'>
                                        <button type='button' class='btn btn-outline-secondary btn-step-conteo' data-id='{$r['id_mica']}' data-delta='-1' title='Restar 1'>-1</button>
                                        <input type='number' class='form-control form-control-sm text-center input-conteo fw-bold' data-id='{$r['id_mica']}' value='{$r['stock_actual']}' min='0'>
                                        <button type='button' class='btn btn-outline-primary btn-step-conteo fw-bold' data-id='{$r['id_mica']}' data-delta='1' title='Sumar 1 (Mica sin CB)'>+1</button>
                                    </div>
                                  </td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Inicializar contador (el filtrado multi-término es manejado automáticamente por scripts.js)
    $('#contadorResultados').text($('#tbodyConteo tr').length + ' registros encontrados');

    // ============================================================
    // CONTEO FÍSICO Y AUDITORÍA POR CÓDIGOS DE BARRAS (USA MOTOR UNIVERSAL EN scripts.js + cb_lotes.php)
    // ============================================================
    var lotesConteoCB = [];

    function obtenerStockSistemaPorKey(key) {
        var $tr = $("#tbodyConteo tr[data-key='" + key + "']");
        if ($tr.length > 0) {
            return parseInt($tr.attr('data-stock'), 10) || 0;
        }
        return 0;
    }

    function procesarConteoCB() {
        var rawText = $('#txtConteoCB').val() || '';
        var ubicacion = $('#selUbicacionConteoCB').val() || 'Alm01';
        var sum = window.sumarizarTextoCB(rawText, ubicacion, obtenerStockSistemaPorKey);
        lotesConteoCB = sum.lotes;
        var errores = sum.errores;
        var totalEscaneadas = sum.totalValidos;

        if (errores.length > 0) {
            var htmlErr = '<div class="d-flex justify-content-between align-items-center mb-1">' +
                '<span>⚠️ <strong>Lista completa de códigos omitidos (' + errores.length + '):</strong></span>' +
                '<button type="button" class="btn btn-xs btn-outline-dark py-0 px-2 small" onclick="navigator.clipboard.writeText(window._ultimosErroresConteoCB.join(\'\\n\')); alert(\'Lista de fallas copiada al portapapeles\');">📋 Copiar fallas</button>' +
                '</div>' +
                '<div style="max-height: 170px; overflow-y: auto; background: #fff8e5; padding: 6px; border: 1px solid #f0ad4e; font-family: monospace; font-size: 0.8rem;">' +
                errores.map(function(e, idx) { return (idx + 1) + '. ' + e; }).join('<br>') +
                '</div>';
            window._ultimosErroresConteoCB = errores;
            $('#erroresConteoCB').removeClass('d-none').html(htmlErr);
        } else {
            window._ultimosErroresConteoCB = [];
            $('#erroresConteoCB').addClass('d-none').html('');
        }

        // Si está activado "Mostrar faltantes no escaneados (en 0)", buscar micas del mismo grupo (Marca + Material + Tratamiento + Ubicación) que tienen Stock > 0 pero no se escanearon
        var incluirFaltantesCero = $('#chkIncluirFaltantesCero').is(':checked');
        var faltantesAgregados = 0;
        if (incluirFaltantesCero && lotesConteoCB.length > 0) {
            var gruposEscaneados = {};
            var keysEscaneadas = {};
            lotesConteoCB.forEach(function(it) {
                var gKey = [it.id_marca, it.id_material, it.id_tratamiento, ubicacion].join('|');
                gruposEscaneados[gKey] = true;
                keysEscaneadas[it.key] = true;
            });

            $('#tbodyConteo tr').each(function() {
                var $tr = $(this);
                var stSis = parseInt($tr.attr('data-stock'), 10) || 0;
                if (stSis <= 0) return;
                var k = $tr.attr('data-key');
                if (keysEscaneadas[k]) return;
                var gKeyRow = [$tr.attr('data-id-marca'), $tr.attr('data-id-material'), $tr.attr('data-id-trat'), $tr.attr('data-ubicacion')].join('|');
                if (gruposEscaneados[gKeyRow]) {
                    var esfVal = parseFloat($tr.attr('data-esf')) || 0;
                    var cilVal = parseFloat($tr.attr('data-cil')) || 0;
                    lotesConteoCB.push({
                        key: k,
                        id_marca: parseInt($tr.attr('data-id-marca'), 10),
                        marca_nombre: $tr.attr('data-marca'),
                        id_material: parseInt($tr.attr('data-id-material'), 10),
                        material_nombre: $tr.attr('data-material'),
                        id_tratamiento: parseInt($tr.attr('data-id-trat'), 10),
                        tratamiento_nombre: $tr.attr('data-trat'),
                        vision: $tr.attr('data-vision'),
                        serie: $tr.attr('data-serie'),
                        esf: esfVal,
                        cil: cilVal,
                        adi: parseFloat($tr.attr('data-adi')) || 0.00,
                        esfStr: (esfVal >= 0 ? '+' : '-') + Math.abs(esfVal).toFixed(2),
                        cilStr: '-' + Math.abs(cilVal).toFixed(2),
                        gradLabel: $tr.attr('data-grad'),
                        stock_sistema: stSis,
                        cantidad: 0,
                        no_escaneada: true,
                        codigo_ejemplo: 'NO-ESCANEADA'
                    });
                    faltantesAgregados++;
                }
            });
        }

        $('#resumenConteoCB').text(totalEscaneadas + ' micas escaneadas | ' + lotesConteoCB.length + ' lotes (' + faltantesAgregados + ' faltantes en 0)');

        var $tbody = $('#tbodyPreviewConteoCB');
        $tbody.empty();

        if (lotesConteoCB.length === 0) {
            $tbody.html('<tr><td colspan="6" class="text-center text-muted py-4">Escanea o pega códigos de barras a la izquierda para auditar diferencias.</td></tr>');
            $('#btnAplicarConteoCB').prop('disabled', true);
            return;
        }

        var modo = $('#selModoConteoCB').val() || 'acumular';
        lotesConteoCB.forEach(function(item) {
            var stockResultante = (modo === 'acumular') ? (item.stock_sistema + item.cantidad) : item.cantidad;
            var dif = stockResultante - item.stock_sistema;
            var badgeFinal = '';
            var trClass = item.no_escaneada ? 'table-danger' : '';
            var cantLabel = item.no_escaneada ? '<span class="text-danger fw-bold">0 (No escaneada)</span>' : ('+' + item.cantidad);

            if (item.no_escaneada) {
                badgeFinal = `<span class="badge bg-danger fs-6">-${item.stock_sistema} Faltante</span> <small class="text-muted">(En sistema: ${item.stock_sistema}, Contado: 0)</small>`;
            } else if (modo === 'acumular') {
                badgeFinal = `<span class="badge bg-primary fs-6">${stockResultante}</span> <small class="text-success fw-bold">(+${item.cantidad})</small>`;
            } else {
                var difTxt = dif === 0 ? 'Exacto' : (dif > 0 ? '+' + dif + ' Sobrante' : dif + ' Faltante');
                var badgeColor = dif === 0 ? 'bg-secondary' : (dif > 0 ? 'bg-success' : 'bg-danger');
                badgeFinal = `<span class="badge ${badgeColor} fs-6">${stockResultante}</span> <small class="text-muted">(${difTxt})</small>`;
            }

            var tr = `<tr class="${trClass}">
                <td><strong>${item.marca_nombre}</strong> <span class="badge bg-info text-dark">${item.tratamiento_nombre}</span></td>
                <td>${item.material_nombre} (${item.serie})</td>
                <td class="text-center font-monospace fw-bold">${item.gradLabel}</td>
                <td class="text-center">${item.stock_sistema}</td>
                <td class="text-center fw-bold text-primary fs-6">${cantLabel}</td>
                <td class="text-center">${badgeFinal}</td>
            </tr>`;
            $tbody.append(tr);
        });

        $('#btnAplicarConteoCB').prop('disabled', false);
    }

    $('#btnCompararConteoCB, #selUbicacionConteoCB, #selModoConteoCB, #chkIncluirFaltantesCero').on('click change', function() {
        procesarConteoCB();
    });

    $('#txtConteoCB').on('input paste', function() {
        setTimeout(procesarConteoCB, 50);
    });

    $('#btnLimpiarConteoCB').on('click', function() {
        $('#txtConteoCB').val('');
        procesarConteoCB();
        $('#txtConteoCB').focus();
    });

    $('#btnDeshacerConteo').on('click', function() {
        if (!confirm('↩️ ¿Deshacer la última operación de conteo físico y restaurar exactamente las existencias anteriores?')) {
            return;
        }
        var $btn = $(this);
        var originalText = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Deshaciendo...');
        $.post('cb_lotes.php', { ajax_deshacer_ultimo_conteo: 1 }, function(res) {
            if (res && res.status === 'OK') {
                alert(`✅ Se deshizo la operación: [${res.descripcion}].\nSe restauraron ${res.revertidos} graduaciones a su stock anterior.`);
                location.reload();
            } else {
                $btn.prop('disabled', false).html(originalText);
                alert('Aviso: ' + ((res && res.message) ? res.message : 'No se pudo deshacer'));
            }
        }, 'json');
    });

    // Botón para poner en 0 una Marca/Tratamiento antes de iniciar el conteo en partes
    $('#btnResetGrupoCero').on('click', function() {
        var idMarca = $('#selResetMarca').val();
        var nombreMarca = $('#selResetMarca option:selected').text();
        var idTrat = $('#selResetTrat').val();
        var nombreTrat = $('#selResetTrat option:selected').text();
        var ubicacion = $('#selUbicacionConteoCB').val() || 'Alm01';

        if (!confirm(`⚠️ ¿Poner en 0 todas las existencias de [${nombreMarca} - ${nombreTrat}] en [${ubicacion}] para comenzar a contar desde cero?\n\nDespués podrás ir escaneando lotes hoy/mañana y sumando micas sin CB con +1.`)) {
            return;
        }

        var $btn = $(this);
        var originalText = $btn.text();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Reiniciando...');
        $.post('cb_lotes.php', {
            ajax_reset_grupo_conteo: 1,
            id_marca: idMarca,
            id_tratamiento: idTrat,
            ubicacion: ubicacion
        }, function(res) {
            $btn.prop('disabled', false).text(originalText);
            if (res && res.status === 'OK') {
                alert(`✅ Se pusieron en 0 (${res.afectados} graduaciones) de ${nombreMarca} (${nombreTrat}). ¡Ya puedes empezar a escanear o sumar micas!`);
                location.reload();
            } else {
                alert('Error: ' + ((res && res.message) ? res.message : 'No se pudo reiniciar'));
            }
        }, 'json');
    });

    // Controles de Foto Inicial (Snapshot) y Filtro de Discrepancias (Faltantes / Sobrantes)
    var soloDiscrepanciasActivo = false;
    $('#btnTomarSnapshot').on('click', function() {
        if (!confirm('📸 ¿Guardar el stock actual como Foto Inicial antes de contar?\n\nEsto te permitirá comparar exactamente qué micas faltaron o sobraron al finalizar tu conteo físico (incluso si usas Poner en 0 y cuentas en varios lotes).')) return;
        var $btn = $(this);
        var originalText = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...');
        $.post('cb_lotes.php', { ajax_snapshot_conteo: 1, accion_snap: 'tomar' }, function(res) {
            if (res && res.status === 'OK') {
                alert('✅ Foto Inicial guardada (' + res.fecha + '). Ahora puedes realizar tu conteo y ver las discrepancias en tiempo real.');
                location.reload();
            } else {
                $btn.prop('disabled', false).html(originalText);
                alert('Error al guardar foto inicial.');
            }
        }, 'json');
    });

    $('#btnLimpiarSnapshot').on('click', function() {
        if (!confirm('¿Cerrar la sesión de comparación contra Foto Inicial?')) return;
        $.post('cb_lotes.php', { ajax_snapshot_conteo: 1, accion_snap: 'limpiar' }, function() {
            location.reload();
        }, 'json');
    });

    $('#btnFiltroDiscrepancias').on('click', function() {
        soloDiscrepanciasActivo = !soloDiscrepanciasActivo;
        var $btn = $(this);
        if (soloDiscrepanciasActivo) {
            $btn.removeClass('btn-outline-danger').addClass('btn-danger').text('🚨 Viendo Solo Discrepancias (Clic para ver todas)');
            var vis = 0;
            $('#tbodyConteo tr').each(function() {
                if ($(this).attr('data-discrepancia') === '1') {
                    $(this).show();
                    vis++;
                } else {
                    $(this).hide();
                }
            });
            $('#contadorResultados').text(vis + ' discrepancias (faltantes / sobrantes)');
        } else {
            $btn.removeClass('btn-danger').addClass('btn-outline-danger').text('🚨 Ver Solo Discrepancias (Faltantes / Sobrantes)');
            $('#buscadorConteo').trigger('keyup');
        }
    });

    $('#btnAplicarConteoCB').on('click', function() {
        if (lotesConteoCB.length === 0) return;
        var modo = $('#selModoConteoCB').val() || 'acumular';
        // En modo acumulativo enviamos solo las escaneadas (>0); en modo reemplazo enviamos también las faltantes en 0 si el check está activo
        var lotesAEnviar = (modo === 'acumular')
            ? lotesConteoCB.filter(function(it) { return !it.no_escaneada && it.cantidad > 0; })
            : lotesConteoCB;
        if (lotesAEnviar.length === 0) {
            alert('No hay micas con cantidad mayor a 0 para sumar.');
            return;
        }
        var msgConfirm = (modo === 'acumular')
            ? '🔄 MODO ACUMULATIVO: Las micas escaneadas en este lote SE SUMARÁN a lo que ya tienes en el sistema. ¿Continuar?'
            : '🎯 MODO REEMPLAZO: El stock de estas graduaciones se fijará exactamente en la cantidad de este lote. ¿Continuar?';
        if (!confirm(msgConfirm)) return;

        var $btn = $(this);
        var ubicacion = $('#selUbicacionConteoCB').val() || 'Alm01';
        $btn.prop('disabled', true).text('⏳ Aplicando conteo...');

        $.post('cb_lotes.php', {
            ajax_procesar_lote_cb: 1,
            origen: 'conteo',
            ubicacion: ubicacion,
            modo_conteo: modo,
            lotes: JSON.stringify(lotesAEnviar)
        }, function(res) {
            $btn.text('✅ Aplicar Lote de Conteo');
            if (res && res.status === 'OK') {
                $('#alertFeedbackConteoCB')
                    .removeClass('d-none alert-danger')
                    .addClass('alert-success')
                    .html(`✅ <strong>¡Lote de Conteo Aplicado (${modo === 'acumular' ? 'Sumado' : 'Reemplazado'})!</strong> Se procesaron <strong>${res.total_grupos} graduaciones</strong> (${res.total_micas} micas). Recargando...`);
                setTimeout(function() { location.reload(); }, 1300);
            } else {
                $btn.prop('disabled', false);
                alert('Error: ' + ((res && res.message) ? res.message : 'No se pudo aplicar el conteo'));
            }
        }, 'json').fail(function(xhr) {
            $btn.prop('disabled', false).text('✅ Aplicar Lote de Conteo');
            alert('Error de conexión: ' + xhr.responseText);
        });
    });

    // Botones rápidos +1 / -1 para micas SIN código de barras en la tabla inferior
    $(document).on('click', '.btn-step-conteo', function() {
        var $btn = $(this);
        var delta = parseInt($btn.data('delta'), 10) || 0;
        var $input = $btn.closest('.input-group').find('.input-conteo');
        var actual = parseInt($input.val(), 10) || 0;
        var nuevo = Math.max(0, actual + delta);
        $input.val(nuevo);
        var e = $.Event('keypress');
        e.which = 13;
        $input.trigger(e);
    });

    // Guardar al presionar Enter en el input de conteo físico
    $(document).on('keypress', '.input-conteo', function(e) {
        if (e.which == 13) {
            e.preventDefault();
            var $input = $(this);
            var id_mica = $input.data('id');
            var nuevo_stock = $input.val();

            if (nuevo_stock < 0) {
                alert('El stock no puede ser negativo');
                return;
            }

            $.post('conteo.php', { ajax_conteo: 1, id_mica: id_mica, nuevo_stock: nuevo_stock }, function(res) {
                try {
                    var json = typeof res === 'object' ? res : JSON.parse(res);
                    if (json.status === 'OK') {
                        $input.addClass('border-success bg-light text-success');
                        var $tr = $input.closest('tr');
                        var stNuevo = parseInt(json.stock_nuevo, 10) || 0;
                        $tr.attr('data-stock', stNuevo);
                        var badgeCrit = stNuevo <= 1 ? ' <span class="badge bg-danger ms-1">Crítico</span>' : '';
                        $tr.find('.cell-stock-actual').html(stNuevo + badgeCrit);
                        if ($tr.attr('data-has-snap') === '1') {
                            var stIni = parseInt($tr.attr('data-inicial'), 10) || 0;
                            var difS = stNuevo - stIni;
                            $tr.attr('data-discrepancia', difS !== 0 ? '1' : '0');
                            var htmlD = difS === 0
                                ? `<span class="badge bg-secondary">0 (Antes: ${stIni})</span>`
                                : (difS < 0
                                    ? `<span class="badge bg-danger">${difS} Faltante (Antes: ${stIni})</span>`
                                    : `<span class="badge bg-success">+${difS} Sobrante (Antes: ${stIni})</span>`);
                            $tr.find('.cell-dif-snap').attr('data-sort', difS).html(htmlD);
                        }
                        $tr.toggleClass('table-danger fw-bold', stNuevo <= 1);
                        $('#btnDeshacerConteo').prop('disabled', false);
                        setTimeout(function() {
                            $input.removeClass('border-success bg-light text-success');
                        }, 1500);

                        // Salto automático de foco al siguiente input de conteo visible
                        var $inputs = $('.input-conteo:visible');
                        var index = $inputs.index($input);
                        if (index + 1 < $inputs.length) {
                            $inputs.eq(index + 1).focus().select();
                        }
                    } else {
                        alert('Error: ' + json.message);
                    }
                } catch(err) {
                    alert('Error en respuesta del servidor');
                }
            });
        }
    });
});
</script>
<?php include 'footer.php'; ?>
