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
?>

<!-- Conteo Físico por Lotes con Lector de Códigos de Barras -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm border-primary">
            <?php
            $histCount = (isset($_SESSION['historial_conteo']) && is_array($_SESSION['historial_conteo'])) ? count($_SESSION['historial_conteo']) : 0;
            $ultimaDesc = $histCount > 0 ? $_SESSION['historial_conteo'][$histCount - 1]['descripcion'] . ' (' . $_SESSION['historial_conteo'][$histCount - 1]['hora'] . ')' : '';
            ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h4 class="mb-0 text-primary">📊 Conteo Físico por Lotes (Códigos de Barras)</h4>
                <div class="d-flex gap-2 align-items-center">
                    <button type="button" id="btnDeshacerConteo" class="btn btn-sm btn-danger fw-bold" <?php echo $histCount === 0 ? 'disabled' : ''; ?> title="<?php echo htmlspecialchars($ultimaDesc); ?>">
                        ↩️ Deshacer última operación <?php echo $histCount > 0 ? "($ultimaDesc)" : ''; ?>
                    </button>
                    <button class="btn btn-sm btn-outline-primary fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseConteoCB" aria-expanded="true">
                        Mostrar / Ocultar Escáner de Conteo
                    </button>
                </div>
            </div>
            <div class="collapse show" id="collapseConteoCB">
                <div class="alert alert-light border small mb-3 py-2">
                    <div class="row align-items-center g-2">
                        <div class="col-md-7">
                            <strong>🛡️ Flujo a prueba de balas (Conteo en varios días, desordenado o mixto con/sin CB):</strong><br>
                            1️⃣ Si vas a empezar a contar una marca/tratamiento desde cero, usa el botón <strong>"Poner en 0 para empezar"</strong>.<br>
                            2️⃣ Deja el modo en <strong>"🔄 Acumulativo (Sumar)"</strong>: así puedes escanear lotes hoy, mañana o cuando aparezca una mica fuera de lugar, y sumar a mano abajo las que no tengan código de barras.
                        </div>
                        <div class="col-md-5">
                            <div class="card p-2 bg-white border-warning">
                                <label class="small fw-bold text-dark mb-1">🧹 Paso Opcional: Poner en 0 antes de contar</label>
                                <div class="input-group input-group-sm">
                                    <select id="selResetMarca" class="form-select">
                                        <?php
                                        $resMar = $conn->query("SELECT * FROM marcas ORDER BY id_marca ASC");
                                        while ($m = $resMar->fetch_assoc()) echo "<option value='{$m['id_marca']}'>{$m['nombre']}</option>";
                                        ?>
                                    </select>
                                    <select id="selResetTrat" class="form-select">
                                        <option value="0">Todos los Trat.</option>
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
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="small fw-bold mb-0">Comparativa de Auditoría (Conteo Escaneado vs. Stock Sistema):</label>
                            <span id="resumenConteoCB" class="small fw-bold text-secondary">0 micas escaneadas | 0 lotes</span>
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

<div class="row mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <h4 class="mb-3 text-primary">🔍 Conteo Físico y Auditoría de Inventario de Micas</h4>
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
                            <th class="text-center" onclick="sortTable(7, 'tablaConteo')">Stock Sistema ↕</th>
                            <th class="text-center" onclick="sortTable(8, 'tablaConteo')">Conteo Físico (Editar) ↕</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyConteo">
                        <?php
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
                            $esfStr = formatoEsf($r['esf']);
                            $cilStr = formatoCil($r['cil']);
                            $adiVal = resolverAdiVal($r['adi'], $r['grad_adi']);
                            $gradText = formatoGrad($r['esf'], $r['cil'], $r['eje'], $adiVal);

                            $stockClass = ($r['stock_actual'] <= 1) ? 'table-danger fw-bold' : '';
                            $badgeCritico = ($r['stock_actual'] <= 1) ? '<span class="badge bg-danger ms-1">Crítico</span>' : '';

                            $keyMica = "{$r['id_marca']}|{$r['id_material']}|{$r['id_tratamiento']}|{$r['vision']}|{$r['serie']}|{$esfStr}|{$cilStr}|{$r['ubicacion']}";
                            echo "<tr class='{$stockClass}' data-key='{$keyMica}' data-stock='{$r['stock_actual']}' data-search='" . strtolower("{$r['ubicacion']} {$r['marca_nombre']} {$r['serie']} {$gradText} {$r['material_nombre']} {$r['tratamiento_nombre']} {$r['vision']}") . "'>";
                            echo "<td><span class='badge bg-info text-dark'>{$r['ubicacion']}</span></td>";
                            echo "<td><strong>{$r['marca_nombre']}</strong></td>";
                            echo "<td>{$r['serie']}</td>";
                            echo "<td><code>{$gradText}</code></td>";
                            echo "<td>{$r['material_nombre']}</td>";
                            echo "<td>{$r['tratamiento_nombre']}</td>";
                            echo "<td>{$r['vision']}</td>";
                            echo "<td class='text-center fs-6'>{$r['stock_actual']} {$badgeCritico}</td>";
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
            $('#erroresConteoCB').removeClass('d-none').html('⚠️ <strong>Códigos omitidos (' + errores.length + '):</strong><br>' + errores.slice(0, 5).join('<br>'));
        } else {
            $('#erroresConteoCB').addClass('d-none').html('');
        }

        $('#resumenConteoCB').text(totalEscaneadas + ' micas escaneadas | ' + lotesConteoCB.length + ' lotes auditados');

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
            var badgeFinal = '<span class="badge bg-success fs-6">' + stockResultante + '</span>';
            if (modo === 'acumular') {
                badgeFinal = `<span class="badge bg-primary fs-6">${stockResultante}</span> <small class="text-success fw-bold">(+${item.cantidad})</small>`;
            } else {
                var difTxt = dif === 0 ? 'Exacto' : (dif > 0 ? '+' + dif + ' Sobrante' : dif + ' Faltante');
                var badgeColor = dif === 0 ? 'bg-secondary' : (dif > 0 ? 'bg-success' : 'bg-danger');
                badgeFinal = `<span class="badge ${badgeColor} fs-6">${stockResultante}</span> <small class="text-muted">(${difTxt})</small>`;
            }

            var tr = `<tr>
                <td><strong>${item.marca_nombre}</strong> <span class="badge bg-info text-dark">${item.tratamiento_nombre}</span></td>
                <td>${item.material_nombre} (${item.serie})</td>
                <td class="text-center font-monospace fw-bold">${item.gradLabel}</td>
                <td class="text-center">${item.stock_sistema}</td>
                <td class="text-center fw-bold text-primary fs-6">+${item.cantidad}</td>
                <td class="text-center">${badgeFinal}</td>
            </tr>`;
            $tbody.append(tr);
        });

        $('#btnAplicarConteoCB').prop('disabled', false);
    }

    $('#btnCompararConteoCB, #selUbicacionConteoCB, #selModoConteoCB').on('click change', function() {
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

    // Botón para DESHACER la última operación de conteo (Poner en 0 o Lote CB)
    $('#btnDeshacerConteo').on('click', function() {
        if (!confirm('↩️ ¿Deshacer la última operación de conteo físico y restaurar exactamente las existencias anteriores?')) {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true).text('⏳ Restaurando...');
        $.post('cb_lotes.php', { ajax_deshacer_ultimo_conteo: 1 }, function(res) {
            if (res && res.status === 'OK') {
                alert(`✅ Se deshizo la operación: [${res.descripcion}].\nSe restauraron ${res.revertidos} graduaciones a su stock anterior.`);
                location.reload();
            } else {
                $btn.prop('disabled', false).text('↩️ Deshacer última operación');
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
        $btn.prop('disabled', true).text('Reiniciando...');
        $.post('cb_lotes.php', {
            ajax_reset_grupo_conteo: 1,
            id_marca: idMarca,
            id_tratamiento: idTrat,
            ubicacion: ubicacion
        }, function(res) {
            $btn.prop('disabled', false).text('Poner en 0');
            if (res && res.status === 'OK') {
                alert(`✅ Se pusieron en 0 (${res.afectados} graduaciones) de ${nombreMarca} (${nombreTrat}). ¡Ya puedes empezar a escanear o sumar micas!`);
                location.reload();
            } else {
                alert('Error: ' + ((res && res.message) ? res.message : 'No se pudo reiniciar'));
            }
        }, 'json');
    });

    $('#btnAplicarConteoCB').on('click', function() {
        if (lotesConteoCB.length === 0) return;
        var modo = $('#selModoConteoCB').val() || 'acumular';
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
            lotes: JSON.stringify(lotesConteoCB)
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
                        $tr.find('td').eq(7).html(stNuevo + badgeCrit);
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
