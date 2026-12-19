<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', 600);
    session_start();
}

$tiempoMaximoInactividad = 600; // 10 minutos (600 segundos)

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $tiempoMaximoInactividad) {
    session_unset();
    session_destroy();
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || isset($_POST['ajax']) || isset($_POST['ajax_action']) || isset($_POST['ajax_conteo']) || isset($_POST['ajax_add_grad'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'status' => 'timeout', 'msg' => 'Sesión expirada por inactividad.', 'redirect' => 'login.php?timeout=1']);
        exit();
    }
    header("Location: login.php?timeout=1");
    exit();
}

if (!isset($_SESSION['usuario_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || isset($_POST['ajax']) || isset($_POST['ajax_action']) || isset($_POST['ajax_conteo']) || isset($_POST['ajax_add_grad'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'status' => 'unauth', 'msg' => 'Sesión no iniciada.', 'redirect' => 'login.php']);
        exit();
    }
    header("Location: login.php");
    exit();
}

$_SESSION['last_activity'] = time();