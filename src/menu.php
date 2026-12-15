<?php
$paginaActual = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$esVentas = in_array($paginaActual, ['index.php', 'nota.php'], true);
?>
<nav class="navbar navbar-expand-lg navbar-dark shadow-sm sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-1" href="index.php">👓 ÓpticaLab</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto gap-1">
                <li class="nav-item"><a class="nav-link <?php echo $esVentas ? 'active' : ''; ?>" href="index.php">🧾 Ventas</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">🏠 Dashboard</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'alta_material.php' ? 'active' : ''; ?>" href="alta_material.php">📦 Alta de Material</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'conteo.php' ? 'active' : ''; ?>" href="conteo.php">🔍 Conteo Físico</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'catalogos.php' ? 'active' : ''; ?>" href="catalogos.php">⚙️ Catálogos</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'clientes.php' ? 'active' : ''; ?>" href="clientes.php">👥 Clientes</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $paginaActual === 'reportes.php' ? 'active' : ''; ?>" href="reportes.php">📊 Reportes</a></li>
            </ul>
            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <span class="badge bg-light text-dark fw-semibold px-2 py-1">👤 <?php echo htmlspecialchars($_SESSION['username'] ?? ($_SESSION['rol'] ?? 'Usuario')); ?></span>
                <a href="login.php?logout=1" class="btn btn-sm btn-outline-light fw-bold">Salir</a>
            </div>
        </div>
    </div>
</nav>