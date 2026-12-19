<?php
$conn = new mysqli("localhost", "u947744031_lab", "1Abejash(*@", "u947744031_lab");
if ($conn->connect_error) {
    die("Conexión fallida a la base de datos.");
}
$conn->set_charset("utf8mb4");

