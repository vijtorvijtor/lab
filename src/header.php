<?php
require_once 'auth.php';
require_once 'helpers.php';
if (isset($conn) && $conn instanceof mysqli) {
    asegurarEsquemaOptica($conn);
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>ÓpticaLab - Sistema de Gestión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Carga global y unificada de jQuery 3.6 y dependencias en header -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        body { background-color: #f0f4f8; font-family: 'Segoe UI', Tahoma, sans-serif; color: #1e293b; }
        .navbar { background: linear-gradient(135deg, #4f46e5 0%, #1d4ed8 100%); }
        .navbar .nav-link { border-radius: 8px; padding: 0.45rem 0.85rem !important; font-weight: 500; transition: all 0.15s ease; }
        .navbar .nav-link:hover { background: rgba(255, 255, 255, 0.14); color: #fff; }
        .navbar .nav-link.active { background: rgba(255, 255, 255, 0.22); color: #fff !important; font-weight: 700; box-shadow: inset 0 -2px 0 #fbbf24; }
        .card { border-radius: 14px; border: none; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06); }
        .btn-primary { background-color: #ff5e62; border: none; }
        .btn-primary:hover, .btn-primary:focus { background-color: #ff7b54; }
        th[onclick], .sortable-th { cursor: pointer; user-select: none; position: relative; transition: background-color 0.15s ease; }
        th[onclick]:hover, .sortable-th:hover { filter: brightness(0.93); }
        .select2-container .select2-selection--single { height: 38px !important; border-radius: 0.375rem !important; border-color: #dee2e6 !important; display: flex; align-items: center; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; }
    </style>
</head>
<body>
<?php include 'menu.php'; ?>
<div class="container mt-4">