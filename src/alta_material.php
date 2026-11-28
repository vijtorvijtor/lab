<?php
require_once 'auth.php';
require_once 'db.php';

// Manejo AJAX
if (isset($_POST['ajax'])) {
    $adi = isset($_POST['adiccion']) ? (float)$_POST['adiccion'] : 0.00;
    $stmt = $conn->prepare("INSERT INTO micas (id_grad, id_marca, id_material, id_tratamiento, ubicacion, stock_actual, vision, serie, adi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiiisissd", $_POST['id_grad'], $_POST['id_marca'], $_POST['id_material'], $_POST['id_tratamiento'], $_POST['ubicacion'], $_POST['cantidad'], $_POST['vision'], $_POST['serie'], $adi);
    $stmt->execute();
    exit('OK');
}

include 'header.php';
?>

<form id="formInventario" class="card p-4 shadow-sm mb-4">
    <div class="row g-3">
        <div class="col-md-3">
            <label class="small">Graduación</label>
            <select name="id_grad" class="select-filtrable form-select">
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
            <label class="small">Visión</label>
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
            <label class="small">Adición</label>
            <select name="adiccion" class="select-filtrable form-select">
                <?php for($a=0.75; $a<=3.75; $a+=0.25) echo "<option value='".sprintf("%+0.2f", $a)."'>+".sprintf("%0.2f", $a)."</option>"; ?>
            </select>
        </div>
        <div class="col-md-2"><label class="small">Marca</label><select name="id_marca" class="select-filtrable form-select"><?php $res = $conn->query("SELECT * FROM marcas"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_marca']}'>{$r['nombre']}</option>"; ?></select></div>
        <div class="col-md-2"><label class="small">Material</label><select name="id_material" class="select-filtrable form-select"><?php $res = $conn->query("SELECT * FROM materiales"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_material']}'>{$r['nombre']}</option>"; ?></select></div>
        <div class="col-md-2"><label class="small">Tratamiento</label><select name="id_tratamiento" class="select-filtrable form-select"><?php $res = $conn->query("SELECT * FROM tratamientos"); while($r=$res->fetch_assoc()) echo "<option value='{$r['id_tratamiento']}'>{$r['nombre']}</option>"; ?></select></div>
        <div class="col-md-2"><label class="small">Serie</label><select name="serie" class="select-filtrable form-select"><?php $res = $conn->query("SELECT * FROM series"); while($r=$res->fetch_assoc()) echo "<option value='{$r['nombre']}'>{$r['nombre']}</option>"; ?></select></div>
        <div class="col-md-2"><label class="small">Ubicación</label><select name="ubicacion" class="select-filtrable form-select"><?php $res = $conn->query("SELECT * FROM ubicaciones"); while($r=$res->fetch_assoc()) echo "<option value='{$r['nombre']}'>{$r['nombre']}</option>"; ?></select></div>
        <div class="col-md-2"><label class="small">Cantidad</label><input type="number" name="cantidad" id="cantidad" class="form-control" value="1"></div>
        <div class="col-md-2 align-self-end"><button type="button" id="btnGuardar" class="btn btn-primary w-100">Guardar</button></div>
    </div>
</form>

<script>
function toggleAdi(val) {
    document.getElementById('divAdi').style.display = (val === 'Bifocal' || val === 'Progresivo') ? 'block' : 'none';
}
$(document).ready(function() {
    $('#btnGuardar').click(function() {
        var data = $('#formInventario').serializeArray();

        // Forzar captura de Select2
        $('.select-filtrable').each(function() {
            var name = $(this).attr('name');
            var val = $(this).val();
            data = data.filter(item => item.name !== name);
            data.push({name: name, value: val});
        });

        data.push({name: 'ajax', value: 1});
        $.post('alta_material.php', data, function(res) {
            if(res.trim() === 'OK') {
                $('#cantidad').val(1).focus();
            } else {
                alert('Error al guardar: ' + res);
            }
        });
    });
});
</script>
<?php include 'footer.php'; ?>
