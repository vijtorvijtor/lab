<?php
require_once 'auth.php';
require_once 'db.php';

// Manejo de actualización rápida de stock vía AJAX (Conteo Físico)
if (isset($_POST['ajax_conteo'])) {
    $id_mica = (int)$_POST['id_mica'];
    $nuevoStock = (int)$_POST['nuevo_stock'];

    if ($nuevoStock < 0) {
        exit(json_encode(['status' => 'error', 'message' => 'Stock no puede ser negativo']));
    }

    // Obtener stock actual
    $res = $conn->query("SELECT stock_actual FROM micas WHERE id_mica = $id_mica");
    if ($row = $res->fetch_assoc()) {
        $stockAnterior = (int)$row['stock_actual'];
        $diferencia = $nuevoStock - $stockAnterior;

        // Actualizar stock
        $conn->query("UPDATE micas SET stock_actual = $nuevoStock WHERE id_mica = $id_mica");

        // Registrar movimiento en kardex
        if ($diferencia != 0) {
            $tipoMov = 'ajuste_fisico';
            $comentario = "Ajuste por Conteo Físico (Dif: " . ($diferencia > 0 ? '+' . $diferencia : $diferencia) . ")";
            $stmtMov = $conn->prepare("INSERT INTO movimientos_inventario (id_mica, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, fecha, comentarios) VALUES (?, ?, ?, ?, ?, NOW(), ?)");
            $absDif = abs($diferencia);
            $stmtMov->bind_param("isiiis", $id_mica, $tipoMov, $absDif, $stockAnterior, $nuevoStock, $comentario);
            $stmtMov->execute();
        }

        exit(json_encode([
            'status' => 'OK',
            'id_mica' => $id_mica,
            'stock_nuevo' => $nuevoStock,
            'stock_anterior' => $stockAnterior,
            'diferencia' => $diferencia
        ]));
    }
    exit(json_encode(['status' => 'error', 'message' => 'Mica no encontrada']));
}

include 'header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <h4 class="mb-3 text-primary">🔍 Conteo Físico y Auditoría de Inventario de Micas</h4>
            <p class="text-muted small mb-3">
                Usa el buscador general para escribir fragmentos sin importar el orden (ej. <strong>"blue seto -3"</strong> o <strong>"vitrina 1 bifocal"</strong>). Los filtros aplicarán la lógica <code>&&</code> (todos los términos deben coincidir). Puedes editar el conteo físico directamente en la celda y presionar <strong>Enter</strong> para guardar al instante.
            </p>
            
            <div class="row g-3">
                <div class="col-md-9">
                    <input type="text" id="buscadorConteo" class="form-control form-control-lg" placeholder="Escribe términos de búsqueda (ej. seto -2.00 bifocal vitrina)...">
                </div>
                <div class="col-md-3 d-flex align-items-center">
                    <span id="contadorResultados" class="badge bg-secondary p-2 w-100 fs-6">Cargando registros...</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card p-4 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="tablaConteo">
                    <thead class="table-dark">
                        <tr>
                            <th style="cursor:pointer;" onclick="sortTable(0)">Ubicación ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(1)">Marca ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(2)">Serie ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(3)">Graduación ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(4)">Material ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(5)">Tratamiento ↕</th>
                            <th style="cursor:pointer;" onclick="sortTable(6)">Visión ↕</th>
                            <th class="text-center">Stock Sistema</th>
                            <th class="text-center">Conteo Físico (Editar)</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyConteo">
                        <?php
                        $query = "SELECT m.*, mar.nombre as marca_nombre, mat.nombre as material_nombre, t.nombre as tratamiento_nombre, 
                                  g.esf, g.cil, g.eje, g.adi as grad_adi
                                  FROM micas m
                                  JOIN marcas mar ON m.id_marca = mar.id_marca
                                  JOIN materiales mat ON m.id_material = mat.id_material
                                  JOIN tratamientos t ON m.id_tratamiento = t.id_tratamiento
                                  JOIN graduaciones g ON m.id_grad = g.id_grad
                                  ORDER BY m.ubicacion ASC, mar.nombre ASC";
                        $res = $conn->query($query);
                        while ($r = $res->fetch_assoc()) {
                            $esfStr = ((float)$r['esf'] >= 0 ? '+' : '-') . sprintf("%0.2f", abs((float)$r['esf']));
                            $cilStr = '-' . sprintf("%0.2f", abs((float)$r['cil']));
                            $gradText = "{$esfStr} / {$cilStr} x " . (int)$r['eje'];
                            $adiVal = ((float)$r['adi'] != 0.00) ? $r['adi'] : $r['grad_adi'];
                            if ((float)$adiVal != 0.00) {
                                $gradText .= " Add +" . sprintf("%0.2f", abs((float)$adiVal));
                            }

                            $stockClass = ($r['stock_actual'] <= 1) ? 'table-danger fw-bold' : '';
                            $badgeCritico = ($r['stock_actual'] <= 1) ? '<span class="badge bg-danger ms-1">Crítico</span>' : '';

                            echo "<tr class='{$stockClass}' data-search='" . strtolower("{$r['ubicacion']} {$r['marca_nombre']} {$r['serie']} {$gradText} {$r['material_nombre']} {$r['tratamiento_nombre']} {$r['vision']}") . "'>";
                            echo "<td><span class='badge bg-info text-dark'>{$r['ubicacion']}</span></td>";
                            echo "<td><strong>{$r['marca_nombre']}</strong></td>";
                            echo "<td>{$r['serie']}</td>";
                            echo "<td><code>{$gradText}</code></td>";
                            echo "<td>{$r['material_nombre']}</td>";
                            echo "<td>{$r['tratamiento_nombre']}</td>";
                            echo "<td>{$r['vision']}</td>";
                            echo "<td class='text-center fs-6'>{$r['stock_actual']} {$badgeCritico}</td>";
                            echo "<td class='text-center' style='width: 150px;'>
                                    <input type='number' class='form-control form-control-sm text-center input-conteo fw-bold' data-id='{$r['id_mica']}' value='{$r['stock_actual']}' min='0'>
                                  </td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Búsqueda instantánea con múltiples fragmentos (unión lógica && sin importar orden)
    $('#buscadorConteo').on('keyup', function() {
        var termVal = $(this).val().toLowerCase().trim();
        var terms = termVal === '' ? [] : termVal.split(/\s+/);
        var visibles = 0;

        $('#tbodyConteo tr').each(function() {
            var searchText = $(this).data('search');
            var match = true;

            for (var i = 0; i < terms.length; i++) {
                if (searchText.indexOf(terms[i]) === -1) {
                    match = false;
                    break;
                }
            }

            if (match) {
                $(this).show();
                visibles++;
            } else {
                $(this).hide();
            }
        });

        $('#contadorResultados').text(visibles + ' registros encontrados');
    });

    // Inicializar contador
    $('#contadorResultados').text($('#tbodyConteo tr').length + ' registros encontrados');

    // Guardar al presionar Enter en el input de conteo físico
    $(document).on('keypress', '.input-conteo', function(e) {
        if (e.which == 13) {
            e.preventDefault();
            var $input = $(this);
            var id_mica = $input.data('id');
            var nuevo_stock = $input.val();

            if (nuevo_stock < 0) {
                alert('El stock no puede ser negativo');
                return;
            }

            $.post('conteo.php', { ajax_conteo: 1, id_mica: id_mica, nuevo_stock: nuevo_stock }, function(res) {
                try {
                    var json = typeof res === 'object' ? res : JSON.parse(res);
                    if (json.status === 'OK') {
                        $input.addClass('border-success bg-light text-success');
                        setTimeout(function() {
                            $input.removeClass('border-success bg-light text-success');
                        }, 1500);

                        // Salto automático de foco al siguiente input de conteo
                        var $inputs = $('.input-conteo');
                        var index = $inputs.index($input);
                        if (index + 1 < $inputs.length) {
                            $inputs.eq(index + 1).focus().select();
                        }
                    } else {
                        alert('Error: ' + json.message);
                    }
                } catch(err) {
                    alert('Error en respuesta del servidor');
                }
            });
        }
    });
});

// Función de ordenamiento para tablas
function sortTable(n) {
  var table = document.getElementById("tablaConteo");
  var rows, switching, i, x, y, shouldSwitch, dir, switchcount = 0;
  switching = true;
  dir = "asc";
  while (switching) {
    switching = false;
    rows = table.rows;
    for (i = 1; i < (rows.length - 1); i++) {
      shouldSwitch = false;
      x = rows[i].getElementsByTagName("TD")[n];
      y = rows[i + 1].getElementsByTagName("TD")[n];
      if (dir == "asc") {
        if (x.innerHTML.toLowerCase() > y.innerHTML.toLowerCase()) { shouldSwitch = true; break; }
      } else if (dir == "desc") {
        if (x.innerHTML.toLowerCase() < y.innerHTML.toLowerCase()) { shouldSwitch = true; break; }
      }
    }
    if (shouldSwitch) {
      rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
      switching = true;
      switchcount ++;
    } else {
      if (switchcount == 0 && dir == "asc") { dir = "desc"; switching = true; }
    }
  }
}
</script>
<?php include 'footer.php'; ?>
