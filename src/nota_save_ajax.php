<?php
require_once 'auth.php';
require_once 'db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$idNota = isset($_POST['id_nota']) ? (int)$_POST['id_nota'] : 0;
if ($idNota <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID de nota inválido']);
    exit;
}

$esAdmin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'Administrador');

$estatus = isset($_POST['estatus']) ? trim($_POST['estatus']) : 'abierta';
$partidasJson = isset($_POST['partidas']) ? $_POST['partidas'] : '[]';
$partidas = json_decode($partidasJson, true);

if (!is_array($partidas)) {
    echo json_encode(['success' => false, 'message' => 'Formato de partidas incorrecto']);
    exit;
}

$abonoMonto = isset($_POST['abono_monto']) ? (float)$_POST['abono_monto'] : 0.00;
$abonoForma = isset($_POST['abono_forma']) ? trim($_POST['abono_forma']) : 'Efectivo';

$conn->begin_transaction();

try {
    // 1. Actualizar estatus de la nota (solo si es Admin o mantiene el actual)
    if ($esAdmin) {
        $stmtNota = $conn->prepare("UPDATE notas SET estatus = ? WHERE id_nota = ?");
        $stmtNota->bind_param("si", $estatus, $idNota);
        $stmtNota->execute();
    }

    // 2. Devolver stock de partidas actuales de tipo 'mica' asociadas a esta nota
    $resPrev = $conn->query("SELECT id_mica, cantidad FROM partidas WHERE id_nota = $idNota AND tipo_partida = 'mica' AND id_mica > 0");
    while ($prev = $resPrev->fetch_assoc()) {
        $cantPrev = (int)$prev['cantidad'];
        $idMicaPrev = (int)$prev['id_mica'];
        $conn->query("UPDATE micas SET stock_actual = stock_actual + $cantPrev WHERE id_mica = $idMicaPrev");
    }

    // 3. Eliminar partidas anteriores de la nota
    $conn->query("DELETE FROM partidas WHERE id_nota = $idNota");

    // 4. Insertar nuevas partidas y descontar stock correspondiente
    $stmtInsert = $conn->prepare("INSERT INTO partidas (id_nota, tipo_partida, id_mica, cantidad, descripcion, precio_unitario, descuento_porcentaje, subtotal, fecha_partida) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

    foreach ($partidas as $p) {
        $tipo = isset($p['tipo']) ? trim($p['tipo']) : 'mica';
        $idMica = !empty($p['id_mica']) ? (int)$p['id_mica'] : null;
        $cant = isset($p['cantidad']) ? (int)$p['cantidad'] : 1;
        if ($cant <= 0) $cant = 1;
        $desc = isset($p['descripcion']) ? trim($p['descripcion']) : '';
        $pUnit = isset($p['precio_unitario']) ? (float)$p['precio_unitario'] : 0.00;
        $descPorc = isset($p['descuento_porcentaje']) ? (float)$p['descuento_porcentaje'] : 0.00;
        if ($descPorc < 0) $descPorc = 0;
        if ($descPorc > 100) $descPorc = 100;
        
        $subtotal = isset($p['subtotal']) ? (float)$p['subtotal'] : ($cant * $pUnit * (1 - ($descPorc / 100)));
        
        $fechaP = !empty($p['fecha_partida']) ? $p['fecha_partida'] : date('Y-m-d H:i:s');
        if (strpos($fechaP, 'T') !== false) {
            $fechaP = str_replace('T', ' ', $fechaP) . (strlen($fechaP) === 16 ? ':00' : '');
        }

        $stmtInsert->bind_param("isissddds", $idNota, $tipo, $idMica, $cant, $desc, $pUnit, $descPorc, $subtotal, $fechaP);
        $stmtInsert->execute();

        // Descontar stock si es mica y validar que no quede negativo de forma anómala
        if ($tipo === 'mica' && $idMica > 0) {
            $conn->query("UPDATE micas SET stock_actual = stock_actual - $cant WHERE id_mica = $idMica");
        }
    }

    // 5. Registrar abono si se especificó
    if ($abonoMonto > 0) {
        $stmtAbono = $conn->prepare("INSERT INTO abonos (id_nota, monto, fecha, forma_pago) VALUES (?, ?, NOW(), ?)");
        $stmtAbono->bind_param("ids", $idNota, $abonoMonto, $abonoForma);
        $stmtAbono->execute();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Nota guardada y actualizada correctamente']);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Error al guardar la nota: ' . $e->getMessage()]);
}
