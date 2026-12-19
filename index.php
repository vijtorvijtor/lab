<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';

// Crear cliente rápido y abrir nota directamente si se solicita
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_cliente_y_nota'])) {
    $optica = trim($_POST['optica'] ?? '');
    $nombre = trim($_POST['nombre'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    if ($nombre !== '') {
        $stmtC = $conn->prepare("INSERT INTO clientes (optica, nombre, telefono) VALUES (?, ?, ?)");
        $stmtC->bind_param("sss", $optica, $nombre, $telefono);
        $stmtC->execute();
        $idNuevoCli = (int)$stmtC->insert_id;
        if ($idNuevoCli > 0) {
            $stmtN = $conn->prepare("INSERT INTO notas (fecha_apertura, id_cliente, estatus) VALUES (NOW(), ?, 'abierta')");
            $stmtN->bind_param("i", $idNuevoCli);
            $stmtN->execute();
            header("Location: nota.php?id=" . $stmtN->insert_id);
            exit;
        }
    }
}

// Abrir nueva nota para cliente existente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nueva_nota'])) {
    $idCliente = (int)($_POST['id_cliente'] ?? 0);
    if ($idCliente > 0) {
        $stmt = $conn->prepare("INSERT INTO notas (fecha_apertura, id_cliente, estatus) VALUES (NOW(), ?, 'abierta')");
        $stmt->bind_param("i", $idCliente);
        $stmt->execute();
        header("Location: nota.php?id=" . $stmt->insert_id);
        exit;
    }
}

$verEstatus = isset($_GET['estatus']) && in_array($_GET['estatus'], ['abierta', 'cerrada', 'todas'], true) ? $_GET['estatus'] : 'abierta';

include 'header.php';
?>

<?php
        $whereSql = "WHERE n.estatus = 'abierta'";
        if ($verEstatus === 'cerrada') {
            $whereSql = "WHERE n.estatus = 'cerrada'";
        } elseif ($verEstatus === 'todas') {
            $whereSql = "";
        }

        $sqlNotas = "SELECT n.id_nota, n.fecha_apertura, n.estatus, c.nombre, c.optica,
                     COALESCE(p_tot.total_venta, 0) AS total_venta,
                     COALESCE(a_tot.total_abonos, 0) AS total_abonos
                     FROM notas n
                     JOIN clientes c ON n.id_cliente = c.id_cliente
                     LEFT JOIN (
                         SELECT id_nota, SUM(IF(subtotal > 0, subtotal, (precio_unitario * cantidad * (1 - (descuento_porcentaje / 100))))) AS total_venta
                         FROM partidas GROUP BY id_nota
                     ) p_tot ON n.id_nota = p_tot.id_nota
                     LEFT JOIN (
                         SELECT id_nota, SUM(monto) AS total_abonos
                         FROM abonos GROUP BY id_nota
                     ) a_tot ON n.id_nota = a_tot.id_nota
                     $whereSql
                     ORDER BY n.id_nota DESC
                     LIMIT 300";
        $resNotas = $conn->query($sqlNotas);
        $listaNotas = [];
        $sumaSaldoVista = 0.0;
        if ($resNotas) {
            while ($r = $resNotas->fetch_assoc()) {
                $r['saldo'] = round((float)$r['total_venta'] - (float)$r['total_abonos'], 2);
                $sumaSaldoVista += max(0, $r['saldo']);
                $listaNotas[] = $r;
            }
        }
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-success text-white">
                <h5 class="fw-bold mb-0">🧾 Abrir Nueva Nota</h5>
            </div>
            <div class="card-body">
                <form method="POST" id="formNuevaNota">
                    <label class="small fw-bold text-secondary mb-1">Cliente / Óptica:</label>
                    <select name="id_cliente" class="form-select select-filtrable mb-3" required>
                        <option value="">Seleccione cliente...</option>
                        <?php 
                        $res = $conn->query("SELECT id_cliente, optica, nombre FROM clientes ORDER BY optica ASC, nombre ASC");
                        while ($row = $res->fetch_assoc()) {
                            $label = formatoClienteLabel($row['optica'], $row['nombre'], false);
                            echo "<option value='{$row['id_cliente']}'>{$label}</option>";
                        }
                        ?>
                    </select>
                    <button type="submit" name="nueva_nota" id="btnSubmitNota" class="btn btn-success w-100 fw-bold shadow-sm">🚀 Abrir Nueva Nota</button>
                </form>

                <div class="mt-4 pt-3 border-top">
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold w-100" data-bs-toggle="collapse" data-bs-target="#boxClienteRapido">
                        + Nuevo Cliente Rápido
                    </button>
                    <div class="collapse mt-3" id="boxClienteRapido">
                        <div class="card card-body bg-light border-0 p-3">
                            <h6 class="fw-bold text-primary mb-2 small">👤 Alta Rápida de Cliente</h6>
                            <form method="POST" id="formClienteRapido">
                                <input type="text" name="optica" class="form-control form-control-sm mb-2" placeholder="Óptica">
                                <input type="text" name="nombre" class="form-control form-control-sm mb-2" placeholder="Nombre completo *" required>
                                <input type="text" name="telefono" class="form-control form-control-sm mb-2" placeholder="Teléfono">
                                <button type="submit" name="crear_cliente_y_nota" id="btnSubmitClienteRapido" class="btn btn-sm btn-primary w-100 fw-bold">Guardar y Abrir Nota</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <?php echo $verEstatus === 'abierta' ? '📂 Notas Abiertas' : ($verEstatus === 'cerrada' ? '✅ Notas Cerradas' : '📚 Historial de Notas'); ?>
                        </h5>
                        <small class="text-muted">Saldo pendiente: <strong class="text-danger">$<?php echo number_format($sumaSaldoVista, 2); ?></strong></small>
                    </div>
                    <div class="btn-group btn-group-sm" role="group">
                        <a href="?estatus=abierta" class="btn <?php echo $verEstatus === 'abierta' ? 'btn-primary fw-bold' : 'btn-outline-secondary'; ?>">Abiertas</a>
                        <a href="?estatus=cerrada" class="btn <?php echo $verEstatus === 'cerrada' ? 'btn-primary fw-bold' : 'btn-outline-secondary'; ?>">Cerradas</a>
                        <a href="?estatus=todas" class="btn <?php echo $verEstatus === 'todas' ? 'btn-primary fw-bold' : 'btn-outline-secondary'; ?>">Todas</a>
                    </div>
                </div>

                <div class="mb-3">
                    <input type="text" class="form-control" data-filter-table="#tablaNotasIndex" data-filter-count="#contadorNotasIndex" placeholder="🔍 Filtrar notas (id, óptica, cliente, fecha o monto)...">
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tablaNotasIndex">
                        <thead class="table-dark">
                            <tr>
                                <th>ID ↕</th>
                                <th>Óptica - Cliente ↕</th>
                                <th>Fecha ↕</th>
                                <th class="text-end">Total ↕</th>
                                <th class="text-end">Saldo ↕</th>
                                <th class="text-center">Acción</th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php if (empty($listaNotas)): ?>
                            <tr id="trVacio"><td colspan="6" class="text-center text-muted py-4">No hay notas para mostrar en esta vista.</td></tr>
                        <?php else: ?>
                            <?php foreach ($listaNotas as $row): 
                                $cliHtml = formatoClienteLabel($row['optica'], $row['nombre'], true);
                                $cliSearch = strtolower(($row['id_nota'] ?? '') . ' ' . ($row['optica'] ?? '') . ' ' . ($row['nombre'] ?? '') . ' ' . ($row['fecha_apertura'] ?? '') . ' ' . ($row['estatus'] ?? ''));
                                $fechaFmt = !empty($row['fecha_apertura']) ? date('d/m/Y H:i', strtotime($row['fecha_apertura'])) : '-';
                                $saldo = (float)$row['saldo'];
                                $badgeEst = $row['estatus'] === 'abierta' ? 'bg-warning text-dark' : ($row['estatus'] === 'cerrada' ? 'bg-success' : 'bg-secondary');
                            ?>
                                <tr data-search="<?php echo htmlspecialchars($cliSearch, ENT_QUOTES); ?>">
                                    <td class="fw-bold" data-sort="<?php echo (int)$row['id_nota']; ?>">
                                        #<?php echo (int)$row['id_nota']; ?>
                                        <?php if ($verEstatus === 'todas'): ?>
                                            <span class="badge <?php echo $badgeEst; ?> ms-1"><?php echo ucfirst($row['estatus']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $cliHtml; ?></td>
                                    <td class="small text-muted" data-sort="<?php echo htmlspecialchars($row['fecha_apertura'] ?? ''); ?>"><?php echo $fechaFmt; ?></td>
                                    <td class="text-end fw-semibold" data-sort="<?php echo (float)$row['total_venta']; ?>">$<?php echo number_format((float)$row['total_venta'], 2); ?></td>
                                    <td class="text-end fw-bold <?php echo $saldo > 0.009 ? 'text-danger' : 'text-success'; ?>" data-sort="<?php echo $saldo; ?>">
                                        $<?php echo number_format($saldo, 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="nota.php?id=<?php echo (int)$row['id_nota']; ?>" class="btn btn-sm btn-primary fw-bold px-3">
                                            <?php echo $row['estatus'] === 'abierta' ? 'Continuar ➔' : 'Ver Nota'; ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#formNuevaNota').on('submit', function() {
        $('#btnSubmitNota').prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Abriendo...');
    });
    $('#formClienteRapido').on('submit', function() {
        $('#btnSubmitClienteRapido').prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...');
    });
});
</script>
<?php include 'footer.php'; ?>
