<nav class="navbar navbar-expand-lg navbar-dark shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">ÓpticaLab</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="index.php">Ventas</a></li>
                <li class="nav-item"><a class="nav-link" href="alta_material.php">Alta de Material</a></li>
                <li class="nav-item"><a class="nav-link" href="conteo.php">Conteo Físico</a></li>
                <li class="nav-item"><a class="nav-link" href="catalogos.php">Catálogos</a></li>
                <li class="nav-item"><a class="nav-link" href="clientes.php">Clientes</a></li>
                <li class="nav-item"><a class="nav-link" href="reportes.php">Reportes</a></li>
            </ul>
            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <span class="text-white-50 small">👤 <?php echo htmlspecialchars($_SESSION['username'] ?? ($_SESSION['rol'] ?? 'Usuario')); ?></span>
                <a href="login.php?logout=1" class="btn btn-sm btn-outline-light fw-bold">Salir</a>
            </div>
        </div>
    </div>
</nav>