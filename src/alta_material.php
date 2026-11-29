<?php
require_once 'auth.php';
require_once 'db.php';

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
    $adi = isset($_POST['adiccion']) ? (float)$_POST['adiccion'] : 0.00;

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
    $gradText = "{$esfStr} / {$cilStr} x " . (int)$d['eje'];
    $adiVal = ((float)$adi != 0.00) ? $adi : $d['grad_adi'];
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
                        <label class="small fw-bold">Graduación</label>
                        <select name="id_grad" class="select-filtrable form-select" required>
                            <?php
                            $res = $conn->query("SELECT id_grad, esf, cil, eje, adi FROM graduaciones");
                            while ($r = $res->fetch_assoc()) {
                                $esfStr = ((float)$r['esf'] >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$r['esf']));
                                $cilStr = '-' . sprintf("%0.2f", abs((float)$r['cil']));
                                $gradLabel = "{$esfStr} / {$cilStr} x " . (int)$r['eje'];
                                if ((float)$r['adi'] != 0.00) {
                                    $gradLabel .= " Add +" . sprintf("%0.2f", abs((float)$r['adi']));
                                }
                                echo "<option value='{$r['id_grad']}'>{$gradLabel}</option>";
                            }
                            ?>
                        </select>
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
    document.getElementById('divAdi').style.display = (val === 'Bifocal' || val === 'Progresivo') ? 'block' : 'none';
}

$(document).ready(function() {
    function enviarFormulario() {
        var data = $('#formInventario').serializeArray();

        // Forzar captura limpia de Select2
        $('.select-filtrable').each(function() {
            var name = $(this).attr('name');
            var val = $(this).val();
            data = data.filter(item => item.name !== name);
            data.push({name: name, value: val});
        });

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
});
</script>
<?php include 'footer.php'; ?>
