<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';

$msgAlerta = '';
$tipoAlerta = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_cliente'])) {
        $optica = trim($_POST['optica'] ?? '');
        $nombre = trim($_POST['nombre'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        if ($nombre !== '') {
            $stmt = $conn->prepare("INSERT INTO clientes (optica, nombre, telefono) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $optica, $nombre, $telefono);
            $stmt->execute();
            $msgAlerta = "Cliente registrado correctamente.";
        }
    } elseif (isset($_POST['upd_cliente'])) {
        $idCli = (int)($_POST['id_cliente'] ?? 0);
        $optica = trim($_POST['optica'] ?? '');
        $nombre = trim($_POST['nombre'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        if ($idCli > 0 && $nombre !== '') {
            $stmt = $conn->prepare("UPDATE clientes SET optica = ?, nombre = ?, telefono = ? WHERE id_cliente = ?");
            $stmt->bind_param("sssi", $optica, $nombre, $telefono, $idCli);
            $stmt->execute();
            $msgAlerta = "Datos del cliente actualizados correctamente.";
        }
    }
}

include 'header.php';

$sqlClientes = "SELECT c.id_cliente, c.optica, c.nombre, c.telefono,
                COUNT(CASE WHEN n.estatus = 'abierta' THEN 1 END) AS notas_abiertas,
                COUNT(n.id_nota) AS total_notas
                FROM clientes c
                LEFT JOIN notas n ON c.id_cliente = n.id_cliente
                GROUP BY c.id_cliente, c.optica, c.nombre, c.telefono
                ORDER BY c.optica ASC, c.nombre ASC";
$resCli = $conn->query($sqlClientes);
$clientesLista = [];
if ($resCli) {
    while ($r = $resCli->fetch_assoc()) {
        $clientesLista[] = $r;
    }
}
?>

<?php if ($msgAlerta !== ''): ?>
    <div class="alert alert-<?php echo $tipoAlerta; ?> py-2 small shadow-sm mb-3">✅ <?php echo htmlspecialchars($msgAlerta); ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-primary text-white">
                <h5 class="fw-bold mb-0" id="tituloFormCliente">👤 Nuevo Cliente [+]</h5>
            </div>
            <div class="card-body">
                <form method="POST" id="formCliente">
                    <input type="hidden" name="id_cliente" id="inpIdCliente" value="">
                    <div class="mb-3">
                        <label class="small fw-bold text-secondary">Óptica / Negocio:</label>
                        <input type="text" name="optica" id="inpOptica" class="form-control" placeholder="Ej. Óptica Luxor">
                    </div>
                    <div class="mb-3">
                        <label class="small fw-bold text-secondary">Nombre Completo *:</label>
                        <input type="text" name="nombre" id="inpNombre" class="form-control" placeholder="Nombre del cliente" required>
                    </div>
                    <div class="mb-3">
                        <label class="small fw-bold text-secondary">Teléfono:</label>
                        <input type="text" name="telefono" id="inpTelefono" class="form-control" placeholder="Teléfono o WhatsApp">
                    </div>
                    <div class="d-grid gap-2">
                        <button type="submit" name="add_cliente" id="btnSubmitCliente" class="btn btn-primary fw-bold">Registrar Cliente</button>
                        <button type="button" id="btnCancelarEdicion" class="btn btn-outline-secondary d-none">Cancelar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-person-lines-fill"></i> 📒 Directorio de Clientes</h5>
                    <span id="contadorClientes" class="badge bg-secondary py-2 px-3"><?php echo count($clientesLista); ?> clientes</span>
                </div>

                <div class="mb-3">
                    <input type="text" id="filtroNotas" data-filter-table="#tablaNotas" data-filter-count="#contadorClientes" class="form-control" placeholder="🔍 Buscar clientes (nombre, óptica, teléfono)...">
                </div>

                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0" id="tablaNotas">
                        <thead class="table-dark">
                            <tr>
                                <th>Óptica ↕</th>
                                <th>Nombre ↕</th>
                                <th>Teléfono ↕</th>
                                <th class="text-center">Notas ↕</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php if (empty($clientesLista)): ?>
                            <tr id="trVacio"><td colspan="5" class="text-center text-muted py-4">No hay clientes registrados.</td></tr>
                        <?php else: ?>
                            <?php foreach ($clientesLista as $r): 
                                $searchStr = strtolower(($r['optica'] ?? '') . ' ' . ($r['nombre'] ?? '') . ' ' . ($r['telefono'] ?? ''));
                            ?>
                                <tr data-search="<?php echo htmlspecialchars($searchStr, ENT_QUOTES); ?>">
                                    <td><strong><?php echo htmlspecialchars($r['optica'] ?: '-'); ?></strong></td>
                                    <td><?php echo htmlspecialchars($r['nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($r['telefono'] ?: '-'); ?></td>
                                    <td class="text-center" data-sort="<?php echo (int)$r['notas_abiertas']; ?>">
                                        <?php if ((int)$r['notas_abiertas'] > 0): ?>
                                            <span class="badge bg-warning text-dark"><?php echo (int)$r['notas_abiertas']; ?> abierta(s)</span>
                                        <?php else: ?>
                                            <span class="text-muted small"><?php echo (int)$r['total_notas']; ?> hist.</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-secondary me-1 btn-editar-cli"
                                            data-id="<?php echo (int)$r['id_cliente']; ?>"
                                            data-optica="<?php echo htmlspecialchars($r['optica'] ?? '', ENT_QUOTES); ?>"
                                            data-nombre="<?php echo htmlspecialchars($r['nombre'] ?? '', ENT_QUOTES); ?>"
                                            data-telefono="<?php echo htmlspecialchars($r['telefono'] ?? '', ENT_QUOTES); ?>"
                                            title="Editar datos del cliente">✏️</button>
                                        <form method="POST" action="index.php" class="d-inline m-0">
                                            <input type="hidden" name="id_cliente" value="<?php echo (int)$r['id_cliente']; ?>">
                                            <button type="submit" name="nueva_nota" class="btn btn-sm btn-success fw-bold" title="Abrir nueva nota a este cliente">+ Nota</button>
                                        </form>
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
    // Añadir spinner al enviar formulario
    $('#formCliente').on('submit', function() {
        var $btn = $('#btnSubmitCliente');
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Procesando...');
    });

    $(document).on('click', '.btn-editar-cli', function() {
        var $b = $(this);
        $('#inpIdCliente').val($b.data('id'));
        $('#inpOptica').val($b.data('optica'));
        $('#inpNombre').val($b.data('nombre')).focus();
        $('#inpTelefono').val($b.data('telefono'));
        $('#tituloFormCliente').text('✏️ Editar Cliente #' + $b.data('id'));
        $('#btnSubmitCliente').attr('name', 'upd_cliente').text('💾 Guardar Cambios').removeClass('btn-primary').addClass('btn-warning');
        $('#btnCancelarEdicion').removeClass('d-none');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    $('#btnCancelarEdicion').on('click', function() {
        $('#inpIdCliente').val('');
        $('#inpOptica, #inpNombre, #inpTelefono').val('');
        $('#tituloFormCliente').text('👤 Nuevo Cliente [+]');
        $('#btnSubmitCliente').attr('name', 'add_cliente').text('Registrar Cliente').removeClass('btn-warning').addClass('btn-primary').prop('disabled', false);
        $(this).addClass('d-none');
    });
});
</script>

<?php include 'footer.php'; ?>
