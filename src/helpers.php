<?php
/**
 * Núcleo de Funciones Unificadas y Optimización de Base de Datos - ÓpticaLab
 * Centraliza formato de graduaciones, Kardex, UPSERT de micas/graduaciones y esquema de BD.
 */

if (!defined('OPTICALAB_HELPERS_LOADED')) {
    define('OPTICALAB_HELPERS_LOADED', true);

    /**
     * Asegura tablas auxiliares e índices de alto rendimiento una sola vez por sesión
     */
    function asegurarEsquemaOptica(mysqli $conn): void {
        if (!empty($_SESSION['esquema_optica_verificado'])) {
            return;
        }

        // 1. Tabla de catálogo de servicios y precios base
        $conn->query("CREATE TABLE IF NOT EXISTS servicios_catalogo (
            id_servicio INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL UNIQUE,
            precio_base DECIMAL(10,2) NOT NULL DEFAULT 0.00
        )");

        $resCountServ = $conn->query("SELECT COUNT(*) as total FROM servicios_catalogo");
        if ($resCountServ && (int)$resCountServ->fetch_assoc()['total'] === 0) {
            $conn->query("INSERT IGNORE INTO servicios_catalogo (nombre, precio_base) VALUES 
                ('Bisel', 0.00),
                ('Reparacion', 0.00),
                ('Taladro', 0.00),
                ('Facetado', 0.00),
                ('Ranurado', 0.00)");
        }

        // 2. Asegurar índices clave si no existen para acelerar búsquedas en micas, graduaciones y notas
        $indicesDeseados = [
            ['tabla' => 'graduaciones', 'nombre' => 'idx_grad_esf_cil_adi', 'cols' => '(esf, cil, adi)'],
            ['tabla' => 'micas', 'nombre' => 'idx_micas_busqueda', 'cols' => '(id_marca, id_tratamiento, id_grad, ubicacion)'],
            ['tabla' => 'partidas', 'nombre' => 'idx_partidas_nota', 'cols' => '(id_nota)'],
            ['tabla' => 'abonos', 'nombre' => 'idx_abonos_nota', 'cols' => '(id_nota)']
        ];

        foreach ($indicesDeseados as $idx) {
            $t = $idx['tabla'];
            $n = $idx['nombre'];
            $c = $idx['cols'];
            $checkIdx = $conn->query("SHOW INDEX FROM `$t` WHERE Key_name = '$n'");
            if ($checkIdx && $checkIdx->num_rows === 0) {
                @$conn->query("ALTER TABLE `$t` ADD INDEX `$n` $c");
            }
        }

        $_SESSION['esquema_optica_verificado'] = true;
    }

    /**
     * Formatea esfera con signo obligatorio (+0.00 / -0.00)
     */
    function formatoEsf($esf): string {
        $v = (float)$esf;
        return ($v >= 0 ? '+' : '-') . sprintf('%0.2f', abs($v));
    }

    /**
     * Formatea cilindro siempre negativo (-0.00)
     */
    function formatoCil($cil): string {
        $v = (float)$cil;
        return '-' . sprintf('%0.2f', abs($v));
    }

    /**
     * Resuelve el valor de adición unificado entre micas.adi y graduaciones.adi
     */
    function resolverAdiVal($micaAdi, $gradAdi = 0.00): float {
        $m = (float)$micaAdi;
        $g = (float)$gradAdi;
        return (abs($m) > 0.001) ? $m : $g;
    }

    /**
     * Formato estándar de graduación sin eje: +0.00 / -0.00 [Add +0.00]
     */
    function formatoGrad($esf, $cil, $eje = 0, $adi = 0.00): string {
        $g = formatoEsf($esf) . ' / ' . formatoCil($cil);
        if (abs((float)$adi) > 0.001) {
            $g .= ' Add +' . sprintf('%0.2f', abs((float)$adi));
        }
        return $g;
    }

    /**
     * Normaliza Esfera, Cilindro (siempre <= 0) y Adición a múltiplos exactos de 0.25
     */
    function normalizarValoresGrad($esfRaw, $cilRaw, $adiRaw = 0.00): array {
        $esf = round(((float)$esfRaw) * 4) / 4;
        if (abs($esf) < 0.001) $esf = 0.00;

        $cil = -abs(round(((float)$cilRaw) * 4) / 4);
        if (abs($cil) < 0.001) $cil = 0.00;

        $adi = abs(round(((float)$adiRaw) * 4) / 4);
        if (abs($adi) < 0.001) $adi = 0.00;

        return [$esf, $cil, $adi];
    }

    /**
     * Busca o crea una graduación en la tabla `graduaciones` y devuelve [id_grad, ya_existia, esf, cil, adi, label]
     */
    function obtenerOCrearGraduacion(mysqli $conn, $esfRaw, $cilRaw, $adiRaw = 0.00): array {
        [$esf, $cil, $adi] = normalizarValoresGrad($esfRaw, $cilRaw, $adiRaw);

        $stmtG = $conn->prepare("SELECT id_grad FROM graduaciones WHERE ABS(esf - ?) < 0.01 AND ABS(cil - ?) < 0.01 AND ABS(adi - ?) < 0.01 LIMIT 1");
        $stmtG->bind_param("ddd", $esf, $cil, $adi);
        $stmtG->execute();
        $resG = $stmtG->get_result();

        if ($rowG = $resG->fetch_assoc()) {
            $idGrad = (int)$rowG['id_grad'];
            $yaExistia = true;
        } else {
            $stmtInsG = $conn->prepare("INSERT INTO graduaciones (esf, cil, eje, adi) VALUES (?, ?, 0, ?)");
            $stmtInsG->bind_param("ddd", $esf, $cil, $adi);
            $stmtInsG->execute();
            $idGrad = (int)$stmtInsG->insert_id;
            $yaExistia = false;
        }

        return [
            'id_grad'    => $idGrad,
            'ya_existia' => $yaExistia,
            'esf'        => $esf,
            'cil'        => $cil,
            'adi'        => $adi,
            'label'      => formatoGrad($esf, $cil, 0, $adi)
        ];
    }

    /**
     * Registra un movimiento en `movimientos_inventario` (Kardex)
     */
    function registrarMovimientoKardex(mysqli $conn, int $idMica, string $tipoMovimiento, int $cantidad, int $stockAnterior, int $stockNuevo, string $comentarios): void {
        if ($idMica <= 0 || $cantidad <= 0) return;
        $stmtMov = $conn->prepare("INSERT INTO movimientos_inventario (id_mica, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, fecha, comentarios) VALUES (?, ?, ?, ?, ?, NOW(), ?)");
        $stmtMov->bind_param("isiiis", $idMica, $tipoMovimiento, $cantidad, $stockAnterior, $stockNuevo, $comentarios);
        $stmtMov->execute();
    }

    /**
     * Formatea el nombre del cliente con su óptica: "Óptica - Nombre" o "Nombre"
     */
    function formatoClienteLabel(?string $optica, ?string $nombre, bool $htmlStrong = false): string {
        $opt = trim((string)$optica);
        $nom = trim((string)$nombre);
        if ($opt !== '') {
            return $htmlStrong
                ? '<strong>' . htmlspecialchars($opt) . '</strong> - ' . htmlspecialchars($nom)
                : htmlspecialchars($opt . ' - ' . $nom);
        }
        return htmlspecialchars($nom);
    }

    /**
     * Verifica si el usuario en sesión tiene rol de Administrador
     */
    function usuarioEsAdmin(): bool {
        return isset($_SESSION['rol']) && in_array(strtolower(trim($_SESSION['rol'])), ['administrador', 'admin'], true);
    }

    /**
     * Envía respuesta JSON limpia y termina ejecución
     */
    function responderJSON(array $payload): void {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
?>