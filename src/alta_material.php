<?php
require_once 'auth.php';
require_once 'db.php';

// Manejo AJAX para Crear Nueva Graduación al vuelo
if (isset($_POST['ajax_add_grad'])) {
    header('Content-Type: application/json; charset=utf-8');
    $esfRaw = isset($_POST['nueva_esf']) ? trim($_POST['nueva_esf']) : '';
    $cilRaw = isset($_POST['nuevo_cil']) ? trim($_POST['nuevo_cil']) : '';

    if ($esfRaw === '' || !is_numeric($esfRaw) || $cilRaw === '' || !is_numeric($cilRaw)) {
        exit(json_encode(['status' => 'error', 'message' => 'Ingrese valores numéricos válidos para Esfera y Cilindro.']));
    }

    // Redondear al múltiplo de 0.25 más cercano
    $esf = round(((float)$esfRaw) * 4) / 4;
    // El cilindro en laboratorio óptico se maneja siempre negativo (o 0.00)
    $cil = -abs(round(((float)$cilRaw) * 4) / 4);
    if (abs($cil) < 0.001) $cil = 0.00;

    // Verificar si ya existe en graduaciones
    $stmtG = $conn->prepare("SELECT id_grad, esf, cil, adi FROM graduaciones WHERE ABS(esf - ?) < 0.01 AND ABS(cil - ?) < 0.01 AND ABS(adi) < 0.01 LIMIT 1");
    $stmtG->bind_param("dd", $esf, $cil);
    $stmtG->execute();
    $resG = $stmtG->get_result();

    if ($rowG = $resG->fetch_assoc()) {
        $idGrad = (int)$rowG['id_grad'];
        $yaExistia = true;
    } else {
        $stmtInsG = $conn->prepare("INSERT INTO graduaciones (esf, cil, eje, adi) VALUES (?, ?, 0, 0.00)");
        $stmtInsG->bind_param("dd", $esf, $cil);
        $stmtInsG->execute();
        $idGrad = (int)$stmtInsG->insert_id;
        $yaExistia = false;
    }

    $esfStr = ($esf >= 0 ? '+' : '-') . sprintf("%0.2f", abs($esf));
    $cilStr = '-' . sprintf("%0.2f", abs($cil));
    $label = "{$esfStr} / {$cilStr}";

    echo json_encode([
        'status' => 'OK',
        'id_grad' => $idGrad,
        'label' => $label,
        'ya_existia' => $yaExistia
    ]);
    exit;
}

// Manejo AJAX para Guardar (UPSERT con suma de stock y bitácora)
if (isset($_POST['ajax'])) {
    $id_grad = (int)$_POST['id_grad'];
    $id_marca = (int)$_POST['id_marca'];
    $id_material = (int)$_POST['id_material'];
    $id_tratamiento = (int)$_POST['id_tratamiento'];
    $ubicacion = $conn->real_escape_string($_POST['ubicacion']);
    $vision = $conn->real_escape_string($_POST['vision']);
    $serie = $conn->real_escape_string($_POST['serie']);
    $cantidad = (int)$_POST['cantidad'];
    $requiereAdi = (stripos($vision, 'Bifocal') !== false || stripos($vision, 'Progresivo') !== false);
    $adi = ($requiereAdi && isset($_POST['adiccion'])) ? (float)$_POST['adiccion'] : 0.00;

    if ($cantidad <= 0) {
        exit(json_encode(['status' => 'error', 'message' => 'Cantidad inválida']));
    }

    // Verificar si ya existe este registro exacto
    $stmtCheck = $conn->prepare("SELECT id_mica, stock_actual FROM micas WHERE id_grad = ? AND id_marca = ? AND id_material = ? AND id_tratamiento = ? AND vision = ? AND serie = ? AND ubicacion = ? AND adi = ?");
    $stmtCheck->bind_param("iiiisssd", $id_grad, $id_marca, $id_material, $id_tratamiento, $vision, $serie, $ubicacion, $adi);
    $stmtCheck->execute();
    $resCheck = $stmtCheck->get_result();

    $id_mica = 0;
    $stockAnterior = 0;
    $stockNuevo = 0;
    $esNuevo = false;

    if ($row = $resCheck->fetch_assoc()) {
        $id_mica = (int)$row['id_mica'];
        $stockAnterior = (int)$row['stock_actual'];
        $stockNuevo = $stockAnterior + $cantidad;

        $stmtUp = $conn->prepare("UPDATE micas SET stock_actual = ? WHERE id_mica = ?");
        $stmtUp->bind_param("ii", $stockNuevo, $id_mica);
        $stmtUp->execute();
    } else {
        $esNuevo = true;
        $stockAnterior = 0;
        $stockNuevo = $cantidad;
        $stmtIns = $conn->prepare("INSERT INTO micas (id_grad, id_marca, id_material, id_tratamiento, ubicacion, stock_actual, vision, serie, adi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmtIns->bind_param("iiiisissd", $id_grad, $id_marca, $id_material, $id_tratamiento, $ubicacion, $cantidad, $vision, $serie, $adi);
        $stmtIns->execute();
        $id_mica = $stmtIns->insert_id;
    }

    // Registrar en movimientos_inventario (kardex)
    $stmtMov = $conn->prepare("INSERT INTO movimientos_inventario (id_mica, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, fecha, comentarios) VALUES (?, 'entrada', ?, ?, ?, NOW(), ?)");
    $comentario = $esNuevo ? "Alta inicial de lote" : "Ingreso adicional por lotes";
    $stmtMov->bind_param("iiiss", $id_mica, $cantidad, $stockAnterior, $stockNuevo, $comentario);
    $stmtMov->execute();

    // Obtener descripción formateada para la tabla de recientes
    $resDesc = $conn->query("SELECT mar.nombre as marca, mat.nombre as material, t.nombre as tratamiento, g.esf, g.cil, g.eje, g.adi as grad_adi 
                             FROM micas m 
                             JOIN marcas mar ON m.id_marca = mar.id_marca 
                             JOIN materiales mat ON m.id_material = mat.id_material 
                             JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento 
                             JOIN graduaciones g ON m.id_grad = g.id_grad 
                             WHERE m.id_mica = $id_mica");
    $d = $resDesc->fetch_assoc();
    $esfStr = ((float)$d['esf'] >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$d['esf']));
    $cilStr = '-' . sprintf("%0.2f", abs((float)$d['cil']));
    $gradText = "{$esfStr} / {$cilStr}";
    $adiVal = $requiereAdi ? (((float)$adi != 0.00) ? $adi : $d['grad_adi']) : 0.00;
    if ((float)$adiVal != 0.00) $gradText .= " Add +" . sprintf("%0.2f", abs((float)$adiVal));

    $descripcionCompleta = "{$d['marca']} | {$serie} | {$gradText} | {$d['material']} | {$d['tratamiento']} | {$vision} | Ubic: {$ubicacion}";

    echo json_encode([
        'status' => 'OK',
        'id_mica' => $id_mica,
        'descripcion' => $descripcionCompleta,
        'cantidad' => $cantidad,
        'stock_anterior' => $stockAnterior,
        'stock_nuevo' => $stockNuevo,
        'accion' => $esNuevo ? 'Nuevo Creado' : 'Stock Sumado',
        'hora' => date('H:i:s')
    ]);
    exit;
}

include 'header.php';
?>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <h4 class="mb-3 text-primary">📦 Alta y Recepción de Material por Lotes</h4>
            <p class="text-muted small">Mantén fijos los datos comunes (Marca, Material, Tratamiento, Serie, Ubicación, Visión) y registra ingresos rápidos cambiando solo Graduación y Cantidad. El sistema sumará automáticamente al stock existente.</p>
            
            <div id="alertFeedback" class="alert alert-success d-none" role="alert"></div>

            <form id="formInventario">
                <div class="row g-3">
                    <div class="col-md-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="small fw-bold mb-0">Graduación</label>
                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 fw-bold" id="btnToggleNuevaGrad" title="Agregar graduación inexistente">+ Nueva</button>
                        </div>
                        <select name="id_grad" id="selGraduacionAlta" class="select-filtrable form-select" required>
                            <?php
                            $res = $conn->query("SELECT MIN(id_grad) AS id_grad, esf, cil, adi FROM graduaciones GROUP BY esf, cil, adi ORDER BY esf DESC, cil DESC");
                            while ($r = $res->fetch_assoc()) {
                                $esfStr = ((float)$r['esf'] >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$r['esf']));
                                $cilStr = '-' . sprintf("%0.2f", abs((float)$r['cil']));
                                $gradLabel = "{$esfStr} / {$cilStr}";
                                if ((float)$r['adi'] != 0.00) {
                                    $gradLabel .= " Add +" . sprintf("%0.2f", abs((float)$r['adi']));
                                }
                                echo "<option value='{$r['id_grad']}'>{$gradLabel}</option>";
                            }
                            ?>
                        </select>
                        <div id="boxNuevaGrad" class="card p-2 mt-2 border-primary bg-light shadow-sm" style="display:none;">
                            <div class="small fw-bold text-primary mb-1">Nueva Graduación (pasos 0.25)</div>
                            <div class="row g-1 align-items-end">
                                <div class="col-5">
                                    <label class="small text-muted" style="font-size:0.75rem;">Esfera (+/-)</label>
                                    <input type="number" step="0.25" id="inpNuevaEsf" class="form-control form-control-sm text-center" placeholder="0.00" value="0.00">
                                </div>
                                <div class="col-4">
                                    <label class="small text-muted" style="font-size:0.75rem;">Cilindro (-)</label>
                                    <input type="number" step="0.25" max="0" id="inpNuevoCil" class="form-control form-control-sm text-center" placeholder="-0.00" value="0.00">
                                </div>
                                <div class="col-3">
                                    <button type="button" id="btnCrearGradAjax" class="btn btn-sm btn-success w-100 fw-bold">Crear</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Visión</label>
                        <select name="vision" id="vision" class="select-filtrable form-select" onchange="toggleAdi(this.value)">
                            <?php
                            $res = $conn->query("SELECT * FROM visiones");
                            if ($res && $res->num_rows > 0) {
                                while ($r = $res->fetch_assoc()) {
                                    echo "<option value='{$r['nombre']}'>{$r['nombre']}</option>";
                                }
                            } else {
                                echo '<option value="Monofocal">Monofocal</option><option value="Bifocal">Bifocal</option><option value="Progresivo">Progresivo</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2" id="divAdi" style="display:none;">
                        <label class="small fw-bold">Adición</label>
                        <select name="adiccion" class="select-filtrable form-select">
                            <?php for($a=0.75; $a<=3.75; $a+=0.25) echo "<option value='".sprintf("%+0.2f", $a)."'>+".sprintf("%0.2f", $a)."</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Marca</label>
                        <select name="id_marca" class="select-filtrable form-select">
                            <?php $res = $conn->query("SELECT * FROM marcas"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_marca']}'>{$r['nombre']}</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Material</label>
                        <select name="id_material" class="select-filtrable form-select">
                            <?php $res = $conn->query("SELECT * FROM materiales"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_material']}'>{$r['nombre']}</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Tratamiento</label>
                        <select name="id_tratamiento" class="select-filtrable form-select">
                            <?php $res = $conn->query("SELECT * FROM tratamientos"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_tratamiento']}'>{$r['nombre']}</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Serie</label>
                        <select name="serie" class="select-filtrable form-select">
                            <?php $res = $conn->query("SELECT * FROM series"); while($r=$res->fetch_assoc()) echo "<option value='{$r['nombre']}'>{$r['nombre']}</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Ubicación</label>
                        <select name="ubicacion" class="select-filtrable form-select">
                            <?php $res = $conn->query("SELECT * FROM ubicaciones"); while($r=$res->fetch_assoc()) echo "<option value='{$r['nombre']}'>{$r['nombre']}</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold">Cantidad a Ingresar</label>
                        <input type="number" name="cantidad" id="cantidad" class="form-control fw-bold text-center text-primary" value="1" min="1" required>
                    </div>
                    <div class="col-md-2 align-self-end">
                        <button type="button" id="btnGuardar" class="btn btn-primary w-100 fw-bold">Guardar Lote (+)</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Carga Masiva / Lote por Códigos de Barras -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm border-primary">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h4 class="mb-0 text-primary">📊 Carga Automática por Lotes (Códigos de Barras Multi-Marca)</h4>
                <span class="badge bg-primary">Soporta: VisionPlus | Optiview | Seto | Julios | MiaVision</span>
            </div>
            <p class="text-muted small mb-3">Pega o escanea tu lista de códigos de barras (uno por renglón o separados por espacio). El sistema decodifica automáticamente Marca, Tratamiento y Graduación, sumariza las micas iguales en lotes y las sube al inventario en una sola operación.</p>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="small fw-bold mb-1">Lista de Códigos de Barras:</label>
                    <textarea id="txtCodigosBarras" class="form-control font-monospace" rows="7" placeholder="Ejemplo:
0020100650
0020100100
0013100200..."></textarea>
                    <div class="d-flex gap-2 mt-2">
                        <button type="button" id="btnAnalizarCB" class="btn btn-outline-primary fw-bold flex-grow-1">🔍 Sumarizar y Previsualizar Lote</button>
                        <button type="button" id="btnLimpiarCB" class="btn btn-outline-secondary">Limpiar</button>
                    </div>
                </div>

                <div class="col-md-8">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="small fw-bold mb-0">Resumen del Lote Sumarizado:</label>
                        <div id="resumenContadoresCB" class="small fw-bold text-secondary">0 códigos leídos | 0 grupos</div>
                    </div>
                    <div id="erroresCB" class="alert alert-warning py-2 px-3 small d-none mb-2"></div>
                    <div class="table-responsive" style="max-height: 230px; overflow-y: auto;">
                        <table class="table table-sm table-bordered table-hover align-middle mb-0">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Marca</th>
                                    <th>Material</th>
                                    <th>Tratamiento</th>
                                    <th>Visión / Serie</th>
                                    <th class="text-center">Graduación (Esf / Cil)</th>
                                    <th class="text-center">Cantidad (Lote)</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyPreviewCB">
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Pega los códigos de barras a la izquierda para ver el resumen sumarizado.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-end mt-2">
                        <button type="button" id="btnGuardarLoteCB" class="btn btn-success fw-bold px-4" disabled>🚀 Subir Lote Sumarizado al Inventario</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tabla de Ingresos Recientes en la Sesión / Actual -->
<div class="row">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <h5 class="mb-3">📋 Ingresos Recientes (Esta Sesión)</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="tablaRecientes">
                    <thead class="table-dark">
                        <tr>
                            <th>Hora</th>
                            <th>Descripción Completa</th>
                            <th class="text-center">Cant. Ingresada</th>
                            <th class="text-center">Stock Anterior</th>
                            <th class="text-center">Stock Resultante</th>
                            <th class="text-center">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyRecientes">
                        <tr id="trVacio">
                            <td colspan="6" class="text-center text-muted py-4">No se han registrado ingresos en esta sesión aún.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function toggleAdi(val) {
    var v = (val || '').toLowerCase();
    var mostrar = (v.indexOf('bifocal') !== -1 || v.indexOf('progresivo') !== -1);
    document.getElementById('divAdi').style.display = mostrar ? 'block' : 'none';
}

$(document).ready(function() {
    // Asegurar que al iniciar y al cambiar en Select2 se actualice la visibilidad de Adición
    toggleAdi($('#vision').val());
    $('#vision').on('change', function() {
        toggleAdi($(this).val());
    });

    function enviarFormulario() {
        var data = [];
        var visionActual = ($('#vision').val() || '').toLowerCase();
        var llevaAdi = (visionActual.indexOf('bifocal') !== -1 || visionActual.indexOf('progresivo') !== -1) && $('#divAdi').is(':visible');

        // Captura limpia basada estrictamente en lo visible en pantalla
        $('.select-filtrable').each(function() {
            var name = $(this).attr('name');
            if (name === 'adiccion' && !llevaAdi) {
                return; // No enviar adición si está oculta o es Monofocal
            }
            data.push({name: name, value: $(this).val()});
        });
        if (!llevaAdi) {
            data.push({name: 'adiccion', value: '0.00'});
        }
        data.push({name: 'cantidad', value: $('#cantidad').val()});

        data.push({name: 'ajax', value: 1});

        $.post('alta_material.php', data, function(res) {
            try {
                var json = typeof res === 'object' ? res : JSON.parse(res);
                if(json.status === 'OK') {
                    // Quitar mensaje vacío si existe
                    $('#trVacio').remove();

                    // Mostrar feedback superior
                    $('#alertFeedback')
                        .removeClass('d-none alert-danger')
                        .addClass('alert-success')
                        .html(`✅ <strong>¡Ingreso Exitoso!</strong> (${json.accion}) -> Cantidad: +${json.cantidad} | Stock Anterior: ${json.stock_anterior} ➔ <strong>Nuevo Stock: ${json.stock_nuevo}</strong>`);

                    // Agregar fila arriba en la tabla de recientes
                    var nuevaFila = `
                        <tr class="table-success animate-fade">
                            <td>${json.hora}</td>
                            <td>${json.descripcion}</td>
                            <td class="text-center fw-bold text-success">+${json.cantidad}</td>
                            <td class="text-center">${json.stock_anterior}</td>
                            <td class="text-center fw-bold">${json.stock_nuevo}</td>
                            <td class="text-center"><span class="badge bg-secondary">${json.accion}</span></td>
                        </tr>
                    `;
                    $('#tbodyRecientes').prepend(nuevaFila);

                    // Resetear solo cantidad y enfocar
                    $('#cantidad').val(1).focus();
                    setTimeout(() => { $('#alertFeedback').addClass('d-none'); }, 5000);
                } else {
                    alert('Error al guardar: ' + (json.message || 'Desconocido'));
                }
            } catch(e) {
                alert('Respuesta inesperada del servidor: ' + res);
            }
        });
    }

    $('#btnToggleNuevaGrad').on('click', function() {
        $('#boxNuevaGrad').slideToggle(150, function() {
            if ($(this).is(':visible')) {
                $('#inpNuevaEsf').focus().select();
            }
        });
    });

    $('#btnCrearGradAjax').on('click', function() {
        var esf = $('#inpNuevaEsf').val();
        var cil = $('#inpNuevoCil').val();
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.post('alta_material.php', {
            ajax_add_grad: 1,
            nueva_esf: esf,
            nuevo_cil: cil
        }, function(res) {
            $btn.prop('disabled', false);
            if (res && res.status === 'OK') {
                var $sel = $('#selGraduacionAlta');
                if ($sel.find("option[value='" + res.id_grad + "']").length === 0) {
                    var newOpt = new Option(res.label, res.id_grad, true, true);
                    $sel.append(newOpt).trigger('change');
                } else {
                    $sel.val(res.id_grad).trigger('change');
                }
                $('#boxNuevaGrad').slideUp(150);
                $('#alertFeedback')
                    .removeClass('d-none alert-danger')
                    .addClass('alert-info')
                    .html('👓 Graduación <strong>' + res.label + '</strong> ' + (res.ya_existia ? 'seleccionada (ya existía).' : 'creada y seleccionada.'));
                setTimeout(function() { $('#alertFeedback').addClass('d-none'); }, 3500);
            } else {
                alert((res && res.message) ? res.message : 'Error al crear graduación');
            }
        }, 'json');
    });

    $('#btnGuardar').click(function() {
        enviarFormulario();
    });

    // Permitir Enter en el input de cantidad para guardar directamente
    $('#cantidad').keypress(function(e) {
        if(e.which == 13) {
            e.preventDefault();
            enviarFormulario();
        }
    });

    // ============================================================
    // SUMARIZADOR DE LOTES POR CÓDIGO DE BARRAS (USA MOTOR UNIVERSAL EN scripts.js + cb_lotes.php)
    // ============================================================
    var lotesSumarizadosCB = [];

    function procesarTextoCodigosBarras() {
        var rawText = $('#txtCodigosBarras').val() || '';
        var tokens = typeof window.extraerTokensCB === 'function' ? window.extraerTokensCB(rawText) : [];

        var mapaGrupos = {};
        var errores = [];
        var totalValidos = 0;

        tokens.forEach(function(token) {
            var res = window.decodificarCBUniversal(token);
            if (!res.ok) {
                errores.push(res.error);
                return;
            }
            totalValidos++;
            var key = [res.id_marca, res.id_material, res.id_tratamiento, res.vision, res.serie, res.esfStr, res.cilStr].join('|');
            if (!mapaGrupos[key]) {
                mapaGrupos[key] = {
                    id_marca: res.id_marca,
                    marca_nombre: res.marca_nombre,
                    id_material: res.id_material,
                    material_nombre: res.material_nombre,
                    id_tratamiento: res.id_tratamiento,
                    tratamiento_nombre: res.tratamiento_nombre,
                    vision: res.vision,
                    serie: res.serie,
                    esf: res.esf,
                    cil: res.cil,
                    adi: res.adi || 0.00,
                    esfStr: res.esfStr,
                    cilStr: res.cilStr,
                    gradLabel: res.gradLabel,
                    cantidad: 0,
                    codigo_ejemplo: res.codigo
                };
            }
            mapaGrupos[key].cantidad++;
        });

        lotesSumarizadosCB = Object.values(mapaGrupos);
        lotesSumarizadosCB.sort(function(a, b) {
            if (a.marca_nombre !== b.marca_nombre) return a.marca_nombre.localeCompare(b.marca_nombre);
            if (a.tratamiento_nombre !== b.tratamiento_nombre) return a.tratamiento_nombre.localeCompare(b.tratamiento_nombre);
            if (b.esf !== a.esf) return b.esf - a.esf;
            return b.cil - a.cil;
        });

        if (errores.length > 0) {
            $('#erroresCB').removeClass('d-none').html('⚠️ <strong>Códigos omitidos (' + errores.length + '):</strong><br>' + errores.slice(0, 5).join('<br>'));
        } else {
            $('#erroresCB').addClass('d-none').html('');
        }

        $('#resumenContadoresCB').text(totalValidos + ' micas válidas | ' + lotesSumarizadosCB.length + ' lotes sumarizados');

        var $tbody = $('#tbodyPreviewCB');
        $tbody.empty();

        if (lotesSumarizadosCB.length === 0) {
            $tbody.html('<tr><td colspan="6" class="text-center text-muted py-4">No hay códigos válidos para mostrar.</td></tr>');
            $('#btnGuardarLoteCB').prop('disabled', true);
            return;
        }

        lotesSumarizadosCB.forEach(function(item) {
            var tr = `<tr>
                <td class="fw-bold">${item.marca_nombre}</td>
                <td>${item.material_nombre}</td>
                <td><span class="badge bg-info text-dark">${item.tratamiento_nombre}</span></td>
                <td>${item.vision} (${item.serie})</td>
                <td class="text-center font-monospace fw-bold">${item.gradLabel}</td>
                <td class="text-center fw-bold text-primary fs-6">${item.cantidad}</td>
            </tr>`;
            $tbody.append(tr);
        });

        $('#btnGuardarLoteCB').prop('disabled', false);
    }

    $('#btnAnalizarCB').on('click', function() {
        procesarTextoCodigosBarras();
    });

    $('#txtCodigosBarras').on('input paste', function() {
        setTimeout(procesarTextoCodigosBarras, 50);
    });

    $('#btnLimpiarCB').on('click', function() {
        $('#txtCodigosBarras').val('');
        procesarTextoCodigosBarras();
        $('#txtCodigosBarras').focus();
    });

    $('#btnGuardarLoteCB').on('click', function() {
        if (lotesSumarizadosCB.length === 0) return;
        var $btn = $(this);
        var ubicacionActual = $('select[name="ubicacion"]').val() || 'Alm01';
        $btn.prop('disabled', true).text('⏳ Guardando lotes...');

        $.post('cb_lotes.php', {
            ajax_procesar_lote_cb: 1,
            origen: 'alta',
            ubicacion: ubicacionActual,
            lotes: JSON.stringify(lotesSumarizadosCB)
        }, function(res) {
            $btn.text('🚀 Subir Lote Sumarizado al Inventario');
            if (res && res.status === 'OK') {
                $('#trVacio').remove();
                $('#alertFeedback')
                    .removeClass('d-none alert-danger alert-info')
                    .addClass('alert-success')
                    .html(`✅ <strong>¡Carga por Lotes Exitosa!</strong> Se ingresaron <strong>${res.total_micas} micas</strong> agrupadas en <strong>${res.total_grupos} lotes</strong>.`);

                if (Array.isArray(res.items)) {
                    res.items.forEach(function(item) {
                        var nuevaFila = `
                            <tr class="table-success animate-fade">
                                <td>${item.hora}</td>
                                <td>${item.descripcion}</td>
                                <td class="text-center fw-bold text-success">+${item.cantidad}</td>
                                <td class="text-center">${item.stock_anterior}</td>
                                <td class="text-center fw-bold">${item.stock_nuevo}</td>
                                <td class="text-center"><span class="badge bg-primary">Lote CB (${item.accion})</span></td>
                            </tr>
                        `;
                        $('#tbodyRecientes').prepend(nuevaFila);
                    });
                }
                $('#txtCodigosBarras').val('');
                procesarTextoCodigosBarras();
                setTimeout(function() { $('#alertFeedback').addClass('d-none'); }, 6000);
            } else {
                $btn.prop('disabled', false);
                alert('Error al subir el lote: ' + ((res && res.message) ? res.message : 'Error desconocido'));
            }
        }, 'json').fail(function(xhr) {
            $btn.prop('disabled', false).text('🚀 Subir Lote Sumarizado al Inventario');
            alert('Error de conexión al guardar lote: ' + xhr.responseText);
        });
    });
});
</script>
<?php include 'footer.php'; ?>
