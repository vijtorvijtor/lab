<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'helpers.php';

header('Content-Type: application/json; charset=utf-8');

// Asegurar que la marca MiaVision exista también en el servidor remoto si aún no se ha creado
function resolverIdMarca($conn, $id_marca, $marca_nombre) {
    $id_marca = (int)$id_marca;
    $nombreEsc = $conn->real_escape_string(trim($marca_nombre));
    if ($nombreEsc !== '') {
        $res = $conn->query("SELECT id_marca FROM marcas WHERE LOWER(nombre) = LOWER('$nombreEsc') LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            return (int)$row['id_marca'];
        }
        $conn->query("INSERT INTO marcas (nombre) VALUES ('$nombreEsc')");
        if ($conn->insert_id > 0) {
            return (int)$conn->insert_id;
        }
    }
    return $id_marca;
}

// 1. DESHACER LA ÚLTIMA OPERACIÓN DE CONTEO / LOTE
if (isset($_POST['ajax_deshacer_ultimo_conteo'])) {
    $historial = isset($_SESSION['historial_conteo']) && is_array($_SESSION['historial_conteo']) ? $_SESSION['historial_conteo'] : [];

    if (empty($historial)) {
        exit(json_encode(['status' => 'error', 'message' => 'No hay ninguna operación reciente en esta sesión para deshacer.']));
    }

    $ultimaOp = array_pop($_SESSION['historial_conteo']);
    $cambios = isset($ultimaOp['cambios']) ? $ultimaOp['cambios'] : [];
    $descripcionOp = isset($ultimaOp['descripcion']) ? $ultimaOp['descripcion'] : 'Operación anterior';

    if (empty($cambios)) {
        exit(json_encode(['status' => 'error', 'message' => 'La última operación no tuvo cambios de stock para revertir.']));
    }

    $conn->begin_transaction();
    try {
        $revertidos = 0;
        $stmtUp = $conn->prepare("UPDATE micas SET stock_actual = ? WHERE id_mica = ?");
        $stmtMov = $conn->prepare("INSERT INTO movimientos_inventario (id_mica, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, fecha, comentarios) VALUES (?, 'ajuste_fisico', ?, ?, ?, NOW(), ?)");

        foreach ($cambios as $c) {
            $idM = (int)$c['id_mica'];
            $stRestaurar = (int)$c['stock_anterior'];
            $stActual = (int)$c['stock_nuevo'];
            $dif = abs($stRestaurar - $stActual);

            $stmtUp->bind_param("ii", $stRestaurar, $idM);
            $stmtUp->execute();

            $comentario = "DESHACER: " . $descripcionOp;
            $stmtMov->bind_param("iiiis", $idM, $dif, $stActual, $stRestaurar, $comentario);
            $stmtMov->execute();
            $revertidos++;
        }
        $conn->commit();
        echo json_encode([
            'status' => 'OK',
            'revertidos' => $revertidos,
            'descripcion' => $descripcionOp,
            'quedan_acciones' => count($_SESSION['historial_conteo'])
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Error al deshacer: ' . $e->getMessage()]);
    }
    exit;
}

// 1.5 TOMAR O LIMPIAR FOTO INICIAL (SNAPSHOT) PARA AUDITORÍA DE DISCREPANCIAS EN CONTEO POR ETAPAS
if (isset($_POST['ajax_snapshot_conteo'])) {
    $accionSnap = $_POST['accion_snap'] ?? 'tomar';
    if ($accionSnap === 'limpiar') {
        unset($_SESSION['snapshot_conteo'], $_SESSION['snapshot_fecha']);
        responderJSON(['status' => 'OK', 'message' => 'Foto base de auditoría reiniciada.']);
    }
    $snap = [];
    $resS = $conn->query("SELECT id_mica, stock_actual FROM micas");
    while ($rS = $resS->fetch_assoc()) {
        $snap[(int)$rS['id_mica']] = (int)$rS['stock_actual'];
    }
    $_SESSION['snapshot_conteo'] = $snap;
    $_SESSION['snapshot_fecha'] = date('d/m/Y H:i:s');
    responderJSON(['status' => 'OK', 'fecha' => $_SESSION['snapshot_fecha'], 'total' => count($snap)]);
}

// 2. PONER EN 0 UN GRUPO (MARCA + TRATAMIENTO + UBICACIÓN) PARA CONTEO DESDE CERO
if (isset($_POST['ajax_reset_grupo_conteo'])) {
    $id_marca = (int)$_POST['id_marca'];
    $id_tratamiento = (int)$_POST['id_tratamiento'];
    $ubicacion = isset($_POST['ubicacion']) && trim($_POST['ubicacion']) !== '' ? $conn->real_escape_string(trim($_POST['ubicacion'])) : 'Alm01';

    if ($id_marca <= 0) {
        exit(json_encode(['status' => 'error', 'message' => 'Seleccione una marca válida para poner en 0.']));
    }

    $conn->begin_transaction();
    try {
        // Guardar foto inicial (snapshot) antes de poner en 0 si aún no existía para estas micas
        if (!isset($_SESSION['snapshot_conteo']) || !is_array($_SESSION['snapshot_conteo'])) {
            $_SESSION['snapshot_conteo'] = [];
            $_SESSION['snapshot_fecha'] = date('d/m/Y H:i:s');
        }
        $whereTrat = ($id_tratamiento > 0) ? " AND id_tratamiento = $id_tratamiento " : "";
        $resM = $conn->query("SELECT id_mica, stock_actual FROM micas WHERE id_marca = $id_marca $whereTrat AND ubicacion = '$ubicacion' AND stock_actual > 0");
        $afectados = 0;
        $cambiosHist = [];
        $stmtUp = $conn->prepare("UPDATE micas SET stock_actual = 0 WHERE id_mica = ?");
        $stmtMov = $conn->prepare("INSERT INTO movimientos_inventario (id_mica, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, fecha, comentarios) VALUES (?, 'ajuste_fisico', ?, ?, 0, NOW(), 'Reinicio a 0 para inicio de conteo físico por etapas')");

        while ($row = $resM->fetch_assoc()) {
            $idM = (int)$row['id_mica'];
            $stAnt = (int)$row['stock_actual'];
            if (!isset($_SESSION['snapshot_conteo'][$idM])) {
                $_SESSION['snapshot_conteo'][$idM] = $stAnt;
            }
            $stmtUp->bind_param("i", $idM);
            $stmtUp->execute();
            $stmtMov->bind_param("iii", $idM, $stAnt, $stAnt);
            $stmtMov->execute();
            $cambiosHist[] = ['id_mica' => $idM, 'stock_anterior' => $stAnt, 'stock_nuevo' => 0];
            $afectados++;
        }
        $conn->commit();
        if (!empty($cambiosHist)) {
            if (!isset($_SESSION['historial_conteo']) || !is_array($_SESSION['historial_conteo'])) $_SESSION['historial_conteo'] = [];
            $_SESSION['historial_conteo'][] = [
                'descripcion' => "Poner en 0 ($afectados graduaciones en $ubicacion)",
                'hora' => date('H:i:s'),
                'cambios' => $cambiosHist
            ];
        }
        echo json_encode(['status' => 'OK', 'afectados' => $afectados]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// 3. PROCESAR LOTE SUMARIZADO DE CÓDIGOS DE BARRAS (TANTO PARA ALTA DE MATERIAL COMO PARA CONTEO FÍSICO)
if (isset($_POST['ajax_procesar_lote_cb'])) {
    $lotesJson = isset($_POST['lotes']) ? $_POST['lotes'] : '[]';
    $lotes = json_decode($lotesJson, true);
    $ubicacion = isset($_POST['ubicacion']) && trim($_POST['ubicacion']) !== '' ? $conn->real_escape_string(trim($_POST['ubicacion'])) : 'Alm01';
    $origen = isset($_POST['origen']) ? $_POST['origen'] : 'alta'; // 'alta' o 'conteo'
    $modoConteo = isset($_POST['modo_conteo']) ? $_POST['modo_conteo'] : 'acumular'; // 'acumular' o 'reemplazar'

    if (!is_array($lotes) || empty($lotes)) {
        exit(json_encode(['status' => 'error', 'message' => 'No hay lotes válidos para procesar.']));
    }

    $resultados = [];
    $totalMicas = 0;

    $conn->begin_transaction();
    try {
        foreach ($lotes as $item) {
            $marca_nombre = isset($item['marca_nombre']) ? trim($item['marca_nombre']) : '';
            $id_marca = resolverIdMarca($conn, $item['id_marca'] ?? 0, $marca_nombre);
            $id_material = (int)$item['id_material'];
            $id_tratamiento = (int)$item['id_tratamiento'];
            $vision = $conn->real_escape_string($item['vision'] ?? 'Monofocal');
            $serie = $conn->real_escape_string($item['serie'] ?? '1a');
            $cantidad = (int)$item['cantidad'];
            if ($cantidad < 0 || ($origen === 'alta' && $cantidad <= 0)) continue;

            // 1. Buscar o crear graduación con helper unificado
            $gradInfo = obtenerOCrearGraduacion($conn, $item['esf'] ?? 0, $item['cil'] ?? 0, $item['adi'] ?? 0);
            $id_grad = $gradInfo['id_grad'];
            $esf = $gradInfo['esf'];
            $cil = $gradInfo['cil'];
            $adi = $gradInfo['adi'];

            // 2. Verificar o insertar mica
            $stmtCheck = $conn->prepare("SELECT id_mica, stock_actual FROM micas WHERE id_grad = ? AND id_marca = ? AND id_material = ? AND id_tratamiento = ? AND vision = ? AND serie = ? AND ubicacion = ? AND ABS(adi - ?) < 0.01 LIMIT 1");
            $stmtCheck->bind_param("iiiisssd", $id_grad, $id_marca, $id_material, $id_tratamiento, $vision, $serie, $ubicacion, $adi);
            $stmtCheck->execute();
            $resCheck = $stmtCheck->get_result();

            $esNuevo = false;
            if ($row = $resCheck->fetch_assoc()) {
                $id_mica = (int)$row['id_mica'];
                $stockAnterior = (int)$row['stock_actual'];
                if ($origen === 'alta' || $modoConteo === 'acumular') {
                    $stockNuevo = $stockAnterior + $cantidad;
                } else {
                    $stockNuevo = $cantidad;
                }
                $stmtUp = $conn->prepare("UPDATE micas SET stock_actual = ? WHERE id_mica = ?");
                $stmtUp->bind_param("ii", $stockNuevo, $id_mica);
                $stmtUp->execute();
            } else {
                $esNuevo = true;
                $stockAnterior = 0;
                $stockNuevo = $cantidad;
                $stmtIns = $conn->prepare("INSERT INTO micas (id_grad, id_marca, id_material, id_tratamiento, ubicacion, stock_actual, vision, serie, adi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtIns->bind_param("iiiisissd", $id_grad, $id_marca, $id_material, $id_tratamiento, $ubicacion, $stockNuevo, $vision, $serie, $adi);
                $stmtIns->execute();
                $id_mica = (int)$stmtIns->insert_id;
            }

            // 3. Registrar en movimientos_inventario (kardex)
            $diferencia = $stockNuevo - $stockAnterior;
            if ($origen === 'alta' || $diferencia != 0) {
                $tipoMov = ($origen === 'alta') ? 'entrada' : 'ajuste_fisico';
                $cantMov = ($origen === 'alta') ? $cantidad : abs($diferencia);
                if ($origen === 'alta') {
                    $comentario = "Alta por Lote CB (" . ($item['codigo_ejemplo'] ?? '') . ")";
                } else {
                    $etiquetaModo = ($modoConteo === 'acumular') ? 'Conteo CB Acumulado' : 'Conteo CB Reemplazo';
                    $comentario = "$etiquetaModo (" . ($item['codigo_ejemplo'] ?? '') . ") Dif: " . ($diferencia > 0 ? '+' . $diferencia : $diferencia);
                }
                registrarMovimientoKardex($conn, $id_mica, $tipoMov, $cantMov, $stockAnterior, $stockNuevo, $comentario);
            }

            $gradText = formatoGrad($esf, $cil, 0, $adi);
            $descripcionCompleta = "{$marca_nombre} | {$serie} | {$gradText} | {$item['material_nombre']} | {$item['tratamiento_nombre']} | {$vision} | Ubic: {$ubicacion}";

            $resultados[] = [
                'id_mica' => $id_mica,
                'descripcion' => $descripcionCompleta,
                'cantidad' => $cantidad,
                'stock_anterior' => $stockAnterior,
                'stock_sistema' => $stockAnterior,
                'stock_nuevo' => $stockNuevo,
                'stock_final' => $stockNuevo,
                'diferencia' => $diferencia,
                'accion' => $esNuevo ? 'Nuevo Creado' : 'Stock Sumado',
                'hora' => date('H:i:s')
            ];
            $totalMicas += $cantidad;
        }
        $conn->commit();

        // Guardar en historial de deshacer si hubo cambios
        $cambiosHistLote = [];
        foreach ($resultados as $rItem) {
            if ($rItem['stock_anterior'] != $rItem['stock_nuevo']) {
                $cambiosHistLote[] = [
                    'id_mica' => $rItem['id_mica'],
                    'stock_anterior' => $rItem['stock_anterior'],
                    'stock_nuevo' => $rItem['stock_nuevo']
                ];
            }
        }
        if (!empty($cambiosHistLote)) {
            if (!isset($_SESSION['historial_conteo']) || !is_array($_SESSION['historial_conteo'])) $_SESSION['historial_conteo'] = [];
            $etiquetaHist = ($origen === 'alta') ? 'Alta Lote CB' : ('Lote CB ' . ($modoConteo === 'acumular' ? 'Acumulativo' : 'Reemplazo'));
            $_SESSION['historial_conteo'][] = [
                'descripcion' => "$etiquetaHist (" . count($resultados) . " graduaciones, $totalMicas micas)",
                'hora' => date('H:i:s'),
                'cambios' => $cambiosHistLote
            ];
        }

        echo json_encode([
            'status' => 'OK',
            'modo' => $modoConteo,
            'total_grupos' => count($resultados),
            'total_micas' => $totalMicas,
            'items' => $resultados
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Error en BD: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Acción no reconocida en cb_lotes.php']);