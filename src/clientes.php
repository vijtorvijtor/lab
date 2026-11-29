<?php
require_once 'auth.php';
require_once 'db.php';
include 'header.php';

if (isset($_POST['add_cliente'])) {
    $stmt = $conn->prepare("INSERT INTO clientes (optica, nombre, telefono) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $_POST['optica'], $_POST['nombre'], $_POST['telefono']);
    $stmt->execute();
}
?>

<div class="row g-4">
    <div class="col-md-4">
        <div class="card p-4 shadow-sm">
            <h5>Nuevo Cliente [+]</h5>
            <form method="POST">
                <input type="text" name="optica" class="form-control mb-2" placeholder="Óptica (ej. Luxor)">
                <input type="text" name="nombre" class="form-control mb-2" placeholder="Nombre completo" required>
                <input type="text" name="telefono" class="form-control mb-2" placeholder="Teléfono">
                <button type="submit" name="add_cliente" class="btn btn-primary w-100">Registrar</button>
            </form>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card p-4 shadow-sm">
            <h5>Directorio de Clientes</h5>
            <input type="text" id="filtroNotas" class="form-control mb-3" placeholder="Buscar cliente u óptica...">
            <table class="table table-hover" id="tablaNotas">
                <thead>
                    <tr>
                        <th onclick="sortTable(0)">Óptica</th>
                        <th onclick="sortTable(1)">Nombre</th>
                        <th onclick="sortTable(2)">Teléfono</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $res = $conn->query("SELECT optica, nombre, telefono FROM clientes ORDER BY optica ASC, nombre ASC");
                    while($r = $res->fetch_assoc()) {
                        echo "<tr><td><strong>{$r['optica']}</strong></td><td>{$r['nombre']}</td><td>{$r['telefono']}</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
