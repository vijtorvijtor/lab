<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';
include 'header.php';

// Manejo de catálogo de servicios (agregar / actualizar precio / eliminar)
if (isset($_POST['add_servicio_cat'])) {
    $nomServ = trim($_POST['nombre_servicio'] ?? '');
    $preServ = max(0, (float)($_POST['precio_base'] ?? 0));
    if ($nomServ !== '') {
        $stmt = $conn->prepare("INSERT INTO servicios_catalogo (nombre, precio_base) VALUES (?, ?) ON DUPLICATE KEY UPDATE precio_base = VALUES(precio_base)");
        $stmt->bind_param("sd", $nomServ, $preServ);
        $stmt->execute();
    }
}

if (isset($_POST['upd_servicio_cat'])) {
    $idServ = (int)($_POST['id_servicio'] ?? 0);
    $preServ = max(0, (float)($_POST['precio_base'] ?? 0));
    if ($idServ > 0) {
        $stmt = $conn->prepare("UPDATE servicios_catalogo SET precio_base = ? WHERE id_servicio = ?");
        $stmt->bind_param("di", $preServ, $idServ);
        $stmt->execute();
        echo "<div class='alert alert-success py-2 small'>Precio base actualizado correctamente.</div>";
    }
}

if (isset($_GET['del_serv'])) {
    $idServ = (int)$_GET['del_serv'];
    $stmt = $conn->prepare("DELETE FROM servicios_catalogo WHERE id_servicio = ?");
    $stmt->bind_param("i", $idServ);
    $stmt->execute();
}

// Actualizar precio_base de tratamientos y sincronizar en micas
if (isset($_POST['upd_precio_tratamiento'])) {
    $idTrat = (int)($_POST['id_tratamiento'] ?? 0);
    $precioTrat = max(0, (float)($_POST['precio_base'] ?? 0));
    if ($idTrat > 0) {
        $stmt = $conn->prepare("UPDATE tratamientos SET precio_base = ? WHERE id_tratamiento = ?");
        $stmt->bind_param("di", $precioTrat, $idTrat);
        $stmt->execute();
        $stmtM = $conn->prepare("UPDATE micas SET precio_venta = ? WHERE id_tratamiento = ?");
        $stmtM->bind_param("di", $precioTrat, $idTrat);
        $stmtM->execute();
        echo "<div class='alert alert-success py-2 small'>Precio de tratamiento actualizado correctamente.</div>";
    }
}

// Manejo de inserciones
foreach (['marcas', 'materiales', 'tratamientos', 'visiones', 'series', 'ubicaciones'] as $t) {
    if (isset($_POST['add_' . $t])) {
        if ($t === 'tratamientos' && isset($_POST['precio_base'])) {
            $preBase = max(0, (float)$_POST['precio_base']);
            $stmt = $conn->prepare("INSERT INTO tratamientos (nombre, precio_base) VALUES (?, ?)");
            $stmt->bind_param("sd", $_POST['nombre'], $preBase);
        } else {
            $stmt = $conn->prepare("INSERT INTO $t (nombre) VALUES (?)");
            $stmt->bind_param("s", $_POST['nombre']);
        }
        $stmt->execute();
    }
}

// Manejo de eliminaciones con validación segura (tanto por ID como por nombre en micas)
if (isset($_GET['del'])) {
    $id = (int)($_GET['id'] ?? 0);
    $tabla = $_GET['tabla'] ?? '';
    $map = [
        'marcas'       => ['pk' => 'id_marca',       'micas_col' => 'id_marca',       'tipo' => 'id'],
        'materiales'   => ['pk' => 'id_material',    'micas_col' => 'id_material',    'tipo' => 'id'],
        'tratamientos' => ['pk' => 'id_tratamiento', 'micas_col' => 'id_tratamiento', 'tipo' => 'id'],
        'visiones'     => ['pk' => 'id_vision',      'micas_col' => 'vision',         'tipo' => 'nombre'],
        'series'       => ['pk' => 'id_serie',       'micas_col' => 'serie',          'tipo' => 'nombre'],
        'ubicaciones'  => ['pk' => 'id_ubicacion',   'micas_col' => 'ubicacion',      'tipo' => 'nombre']
    ];
    if (isset($map[$tabla]) && $id > 0) {
        $cfg = $map[$tabla];
        $pk = $cfg['pk'];
        $mCol = $cfg['micas_col'];
        $enUso = 0;
        if ($cfg['tipo'] === 'id') {
            $chk = $conn->query("SELECT COUNT(*) as total FROM micas WHERE $mCol = $id");
            $enUso = $chk ? (int)$chk->fetch_assoc()['total'] : 0;
        } else {
            $resNom = $conn->query("SELECT nombre FROM $tabla WHERE $pk = $id LIMIT 1");
            if ($resNom && ($rN = $resNom->fetch_assoc())) {
                $nomEsc = $conn->real_escape_string($rN['nombre']);
                $chk = $conn->query("SELECT COUNT(*) as total FROM micas WHERE $mCol = '$nomEsc'");
                $enUso = $chk ? (int)$chk->fetch_assoc()['total'] : 0;
            }
        }
        if ($enUso === 0) {
            $stmt = $conn->prepare("DELETE FROM $tabla WHERE $pk = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
        } else {
            echo "<div class='alert alert-danger py-2 small'>No se puede eliminar: hay $enUso mica(s) vinculadas en inventario.</div>";
        }
    }
}
?>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card p-3 shadow-sm border-warning">
            <h5 class="fw-bold text-dark mb-3">💲 Catálogo de Precios Base de Servicios (Bisel, Taladro, etc.)</h5>
            <form method="POST" class="row g-2 mb-3 align-items-end">
                <div class="col-sm-5 col-md-4">
                    <label class="small text-muted">Servicio:</label>
                    <input type="text" name="nombre_servicio" class="form-control form-control-sm" placeholder="Ej. Bisel, Tintado..." required>
                </div>
                <div class="col-sm-4 col-md-3">
                    <label class="small text-muted">Precio Base ($):</label>
                    <input type="number" step="0.01" min="0" name="precio_base" class="form-control form-control-sm text-end" placeholder="0.00" value="0.00" required>
                </div>
                <div class="col-sm-3 col-md-2">
                    <button type="submit" name="add_servicio_cat" class="btn btn-sm btn-warning fw-bold w-100">+ Agregar</button>
                </div>
            </form>
            <div class="mb-2">
                <input type="text" class="form-control form-control-sm" data-filter-table="#tablaServiciosCat" placeholder="🔍 Filtrar servicio...">
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0" id="tablaServiciosCat">
                    <thead class="table-light">
                        <tr>
                            <th onclick="sortTable(0, 'tablaServiciosCat')">Servicio ↕</th>
                            <th style="width: 240px;" onclick="sortTable(1, 'tablaServiciosCat')">Precio Base ($) ↕</th>
                            <th class="text-center" style="width: 80px;">Eliminar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $resServ = $conn->query("SELECT * FROM servicios_catalogo ORDER BY id_servicio ASC");
                        if ($resServ) {
                            while ($s = $resServ->fetch_assoc()) { ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo htmlspecialchars($s['nombre']); ?></td>
                                    <td>
                                        <form method="POST" class="d-flex gap-1 m-0">
                                            <input type="hidden" name="id_servicio" value="<?php echo (int)$s['id_servicio']; ?>">
                                            <input type="number" step="0.01" min="0" name="precio_base" class="form-control form-control-sm text-end" value="<?php echo number_format((float)$s['precio_base'], 2, '.', ''); ?>" required>
                                            <button type="submit" name="upd_servicio_cat" class="btn btn-sm btn-success">💾</button>
                                        </form>
                                    </td>
                                    <td class="text-center">
                                        <a href="?del_serv=<?php echo (int)$s['id_servicio']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('¿Eliminar este servicio del catálogo?');">x</a>
                                    </td>
                                </tr>
                        <?php }
                        } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <?php 
    $catalogos = [['Marcas', 'marcas', 'id_marca'], ['Materiales', 'materiales', 'id_material'], ['Tratamientos', 'tratamientos', 'id_tratamiento'], ['Visiones', 'visiones', 'id_vision'], ['Series', 'series', 'id_serie'], ['Ubicaciones', 'ubicaciones', 'id_ubicacion']];
    foreach ($catalogos as $cat) { 
        [$titulo, $tabla, $idCol] = $cat; ?>
        <div class="col-md-4">
            <div class="card p-3 shadow-sm h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="fw-bold mb-0"><?php echo $titulo; ?></h5>
                    <input type="text" class="form-control form-control-sm w-50" data-filter-table="#tbl_<?php echo $tabla; ?>" placeholder="🔍 Filtrar...">
                </div>
                <form method="POST" class="mb-2 d-flex gap-1">
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Nuevo nombre" required>
                    <?php if ($tabla === 'tratamientos'): ?>
                        <input type="number" step="0.01" min="0" name="precio_base" class="form-control form-control-sm text-end" style="max-width:95px;" placeholder="$ Precio" value="0.00" required>
                    <?php endif; ?>
                    <button type="submit" name="add_<?php echo $tabla; ?>" class="btn btn-sm btn-primary fw-bold">+</button>
                </form>
                <table class="table table-sm table-hover align-middle mb-0" id="tbl_<?php echo $tabla; ?>">
                    <thead class="table-light">
                        <tr>
                            <th onclick="sortTable(0, 'tbl_<?php echo $tabla; ?>')">Nombre ↕</th>
                            <?php if ($tabla === 'tratamientos'): ?>
                                <th onclick="sortTable(1, 'tbl_<?php echo $tabla; ?>')">Precio ($) ↕</th>
                            <?php endif; ?>
                            <th class="text-end">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $res = $conn->query("SELECT * FROM $tabla");
                    while($r = $res->fetch_assoc()) {
                        if ($tabla === 'tratamientos') {
                            $pTrat = number_format((float)($r['precio_base'] ?? 0), 2, '.', '');
                            echo "<tr>
                                <td>" . htmlspecialchars($r['nombre']) . "</td>
                                <td style='width:145px;'>
                                    <form method='POST' class='d-flex gap-1 m-0'>
                                        <input type='hidden' name='id_tratamiento' value='{$r[$idCol]}'>
                                        <input type='number' step='0.01' min='0' name='precio_base' class='form-control form-control-sm text-end px-1' value='{$pTrat}' required>
                                        <button type='submit' name='upd_precio_tratamiento' class='btn btn-sm btn-success py-0 px-2' title='Guardar precio'>💾</button>
                                    </form>
                                </td>
                                <td class='text-end' style='width:35px;'><a href='?del=1&tabla=$tabla&id={$r[$idCol]}' class='btn btn-sm btn-outline-danger'>x</a></td>
                            </tr>";
                        } else {
                            echo "<tr><td>" . htmlspecialchars($r['nombre']) . "</td><td class='text-end'><a href='?del=1&tabla=$tabla&id={$r[$idCol]}' class='btn btn-sm btn-outline-danger' onclick=\"return confirm('¿Eliminar registro?');\">x</a></td></tr>";
                        }
                    } ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php } ?>
</div>

<?php include 'footer.php'; ?>

