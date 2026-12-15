$(document).ready(function() {
    $('.select-filtrable').select2({
        width: '100%',
        placeholder: 'Buscar...',
        allowClear: true,
        minimumResultsForSearch: 0,
        matcher: function(params, data) {
            if ($.trim(params.term) === '') return data;
            if (typeof data.text === 'undefined') return null;
            // Ignorar texto informativo de '(Stock...)' para que esos números no contaminen la búsqueda
            var cleanText = data.text.toLowerCase().replace(/\(stock[^)]*\)/g, '').trim();
            var terms = $.trim(params.term).toLowerCase().split(/\s+/).filter(Boolean);
            var searchPos = 0;

            for (var i = 0; i < terms.length; i++) {
                var term = terms[i];
                var foundIdx = cleanText.indexOf(term, searchPos);
                if (foundIdx === -1) {
                    return null;
                }
                // Avanzar el cursor hasta el final del token/bloque actual (separado por espacio, '/' o '|')
                // para que el siguiente término evalúe obligatoriamente el siguiente campo o valor de graduación
                var nextPos = foundIdx + term.length;
                while (nextPos < cleanText.length && !/[\s\/|]/.test(cleanText.charAt(nextPos))) {
                    nextPos++;
                }
                searchPos = nextPos;
            }
            return data;
        }
    });

    // Control global de inactividad de 10 minutos (600,000 ms) en cliente y respuestas AJAX
    var idleTimer = null;
    function resetIdleTimer() {
        if (idleTimer) clearTimeout(idleTimer);
        idleTimer = setTimeout(function() {
            window.location.href = 'login.php?timeout=1';
        }, 600000);
    }
    $(document).on('mousemove keydown click touchstart scroll', resetIdleTimer);
    resetIdleTimer();

    $(document).ajaxSuccess(function(event, xhr) {
        try {
            var res = typeof xhr.responseJSON !== 'undefined' ? xhr.responseJSON : JSON.parse(xhr.responseText);
            if (res && (res.status === 'timeout' || res.status === 'unauth') && res.redirect) {
                window.location.href = res.redirect;
            }
        } catch (e) {}
    });

    $(document).on('select2:open', function() {
        var searchField = document.querySelector('.select2-container--open .select2-search__field');
        if (searchField) {
            searchField.focus();
        }
    });

    // Motor Universal de Filtrado Multi-Término (lógica && sin importar el orden)
    $(document).on('input keyup', '[data-filter-table], #filtroNotas', function() {
        var $input = $(this);
        var targetSel = $input.attr('data-filter-table') || ($input.attr('id') === 'filtroNotas' ? '#tablaNotas' : '');
        if (!targetSel) return;
        window.filtrarTablaMultiTermino(targetSel, $input.val(), $input.attr('data-filter-count'));
    });
});

// ============================================================
// MOTOR UNIVERSAL DE FILTRADO Y ORDENAMIENTO DE TABLAS
// ============================================================
window.filtrarTablaMultiTermino = function(tableSelector, rawQuery, countSelector) {
    var $table = $(tableSelector);
    if ($table.length === 0) return 0;
    var $tbody = $table.find('tbody').first();
    var termVal = (rawQuery || '').toLowerCase().trim();
    var terms = termVal === '' ? [] : termVal.split(/\s+/);
    var visibles = 0;

    $tbody.find('tr').each(function() {
        var $tr = $(this);
        if ($tr.find('td[colspan]').length > 0 && $tr.attr('id') === 'trVacio') {
            return;
        }
        var searchSource = $tr.attr('data-search');
        if (typeof searchSource === 'undefined' || searchSource === '') {
            searchSource = ($tr.text() || '').toLowerCase();
        } else {
            searchSource = searchSource.toLowerCase();
        }
        var match = true;
        for (var i = 0; i < terms.length; i++) {
            if (searchSource.indexOf(terms[i]) === -1) {
                match = false;
                break;
            }
        }
        if (match) {
            $tr.show();
            visibles++;
        } else {
            $tr.hide();
        }
    });

    if (countSelector) {
        var $cnt = $(countSelector);
        if ($cnt.length > 0) {
            var sufijo = $cnt.attr('data-label') || 'registros';
            $cnt.text(visibles + ' ' + sufijo);
        }
    }
    return visibles;
};

window._sortDirs = window._sortDirs || {};
window.sortTable = function(colIdx, tableRef) {
    var table = null;
    if (typeof tableRef === 'string') {
        table = document.getElementById(tableRef.replace(/^#/, ''));
    } else if (tableRef && tableRef.nodeName) {
        table = tableRef.nodeName === 'TABLE' ? tableRef : tableRef.closest('table');
    }
    if (!table && typeof window.event !== 'undefined' && window.event && window.event.target) {
        var th = window.event.target.closest ? window.event.target.closest('table') : null;
        if (th) table = th;
    }
    if (!table) {
        table = document.getElementById('tablaConteo') || document.getElementById('tablaNotas') || document.getElementById('tablaPartidas') || document.querySelector('table');
    }
    if (!table) return;

    var tbody = table.tBodies && table.tBodies[0] ? table.tBodies[0] : table.querySelector('tbody');
    if (!tbody) return;

    var tableId = table.id || 'tbl_auto';
    var dirKey = tableId + '_' + colIdx;
    var dir = window._sortDirs[dirKey] === 'asc' ? 'desc' : 'asc';
    window._sortDirs[dirKey] = dir;

    var allRows = Array.prototype.slice.call(tbody.rows);
    var sortableRows = [];
    var emptyRows = [];

    for (var i = 0; i < allRows.length; i++) {
        var r = allRows[i];
        if (r.cells.length <= 1 && r.querySelector('td[colspan]')) {
            emptyRows.push(r);
        } else {
            sortableRows.push(r);
        }
    }

    function extraerValorCelda(row, idx) {
        var cell = row.cells[idx];
        if (!cell) return '';
        var dataVal = cell.getAttribute('data-sort');
        if (dataVal !== null && dataVal !== '') return dataVal.trim();
        var inp = cell.querySelector('input, select');
        if (inp && inp.value !== '') return inp.value.trim();
        return (cell.textContent || '').trim();
    }

    function parseNumeroOptico(str) {
        // Limpiar símbolos de moneda, comas y porcentajes si es un número o monto
        var limpio = str.replace(/[$,%\s]/g, '');
        if (/^[+-]?\d+(\.\d+)?$/.test(limpio)) {
            return parseFloat(limpio);
        }
        // Si es formato graduación "+1.25 / -0.50", ordenar por esfera primaria
        var mGrad = str.match(/^([+-]?\d+\.\d{2})\s*\//);
        if (mGrad) {
            return parseFloat(mGrad[1]);
        }
        return NaN;
    }

    sortableRows.sort(function(a, b) {
        var xRaw = extraerValorCelda(a, colIdx);
        var yRaw = extraerValorCelda(b, colIdx);
        var xNum = parseNumeroOptico(xRaw);
        var yNum = parseNumeroOptico(yRaw);
        var cmp = 0;
        if (!isNaN(xNum) && !isNaN(yNum)) {
            cmp = xNum - yNum;
        } else {
            cmp = xRaw.toLowerCase().localeCompare(yRaw.toLowerCase(), undefined, { numeric: true, sensitivity: 'base' });
        }
        return dir === 'asc' ? cmp : -cmp;
    });

    var frag = document.createDocumentFragment();
    for (var j = 0; j < sortableRows.length; j++) {
        frag.appendChild(sortableRows[j]);
    }
    for (var k = 0; k < emptyRows.length; k++) {
        frag.appendChild(emptyRows[k]);
    }
    tbody.appendChild(frag);
};

// ============================================================
// MOTOR CENTRAL UNIVERSAL DE CÓDIGOS DE BARRAS DE MICAS (CB)
// Reutilizable en alta_material.php y conteo.php
// ============================================================
window.decodificarCBUniversal = function(cbRaw) {
    var cb = (cbRaw || '').trim().toUpperCase();
    if (!cb) return { ok: false, error: 'Código vacío' };

    var id_marca = 0, marca_nombre = '';
    var id_material = 0, material_nombre = '';
    var id_tratamiento = 0, tratamiento_nombre = '';
    var vision = 'Monofocal', serie = '1a';
    var esf = 0.00, cil = 0.00, adi = 0.00;

    // ------------------------------------------------------------
    // 1. SETO MONOFOCAL Y BIFOCAL FLATTOP (16 caracteres)
    // Monofocal: 12200 + (HIAR|CRAR|6ABA) + P/N + ESF(3) + CIL(3)
    // Bifocal Flattop: 12000FTAR + P/N + ESF(3) + ADD(3)
    // ------------------------------------------------------------
    var mSeto = cb.match(/^12200(HIAR|CRAR|6ABA)([PN])(\d{3})(\d{3})$/);
    if (mSeto) {
        id_marca = 2; marca_nombre = 'Seto';
        var codMT = mSeto[1];
        var signoS = mSeto[2];
        var esfVal = parseInt(mSeto[3], 10) / 100.0;
        var cilVal = parseInt(mSeto[4], 10) / 100.0;

        if (codMT === 'HIAR') {
            id_material = 3; material_nombre = 'HiIndex 1.67';
            id_tratamiento = 2; tratamiento_nombre = 'AR';
        } else if (codMT === 'CRAR') {
            id_material = 1; material_nombre = 'CR 1.49';
            id_tratamiento = 2; tratamiento_nombre = 'AR';
        } else if (codMT === '6ABA') {
            id_material = 3; material_nombre = 'HiIndex 1.67';
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        }
        esf = (signoS === 'N') ? -esfVal : +esfVal;
        cil = -cilVal;
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    var mSetoFT = cb.match(/^12000FTAR([PN])(\d{3})(\d{3})$/);
    if (mSetoFT) {
        id_marca = 2; marca_nombre = 'Seto';
        id_material = 1; material_nombre = 'CR 1.49';
        id_tratamiento = 2; tratamiento_nombre = 'AR';
        vision = 'Bifocal';
        var esfFT = parseInt(mSetoFT[2], 10) / 100.0;
        adi = parseInt(mSetoFT[3], 10) / 100.0;
        esf = (mSetoFT[1] === 'N') ? -esfFT : +esfFT;
        cil = 0.00;
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    // ------------------------------------------------------------
    // 1.5 DEESIK MONOFOCAL (14 dígitos: 10000200 / 10000100 + ESF(3) + CIL(3))
    // Ej: 10000200125100 (-1.25 -1.00), 10000200350200 (-3.50 -2.00)
    // ------------------------------------------------------------
    var mDeesik = cb.match(/^10000([12])00(\d{3})(\d{3})$/);
    if (mDeesik) {
        id_marca = 7; marca_nombre = 'Deesik';
        id_material = 3; material_nombre = 'HiIndex 1.67';
        id_tratamiento = 2; tratamiento_nombre = 'AR';
        var esfD = parseInt(mDeesik[2], 10) / 100.0;
        var cilD = parseInt(mDeesik[3], 10) / 100.0;
        esf = (mDeesik[1] === '2') ? -esfD : +esfD;
        cil = -cilD;
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    // ------------------------------------------------------------
    // 2. MIA VISION (14 caracteres: (16213|10100) + P/N + ESF(3) + N + CIL(3) + 1)
    // Ej: 16213N200N0751 (HiIndex AntiBlue), 10100N150N0251 (CR Blanco)
    // ------------------------------------------------------------
    var mMia = cb.match(/^(16213|10100)([PN])(\d{3})N(\d{3})1$/);
    if (mMia) {
        id_marca = 9; marca_nombre = 'MiaVision';
        if (mMia[1] === '16213') {
            id_material = 3; material_nombre = 'HiIndex 1.67';
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        } else {
            id_material = 1; material_nombre = 'CR 1.49';
            id_tratamiento = 1; tratamiento_nombre = 'Blanco';
        }
        var esfM = parseInt(mMia[3], 10) / 100.0;
        var cilM = parseInt(mMia[4], 10) / 100.0;
        esf = (mMia[2] === 'N') ? -esfM : +esfM;
        cil = -cilM;
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    // ------------------------------------------------------------
    // 3. JULIOS ALFANUMÉRICO PUV (9 caracteres: PUV + ESF(3) + CIL(3))
    // Ej: PUV075100, PUV000050, PUV000225
    // ------------------------------------------------------------
    var mJulPuv = cb.match(/^PUV(\d{3})(\d{3})$/);
    if (mJulPuv) {
        id_marca = 4; marca_nombre = 'Julios';
        id_material = 3; material_nombre = 'HiIndex 1.67';
        id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        esf = -(parseInt(mJulPuv[1], 10) / 100.0);
        cil = -(parseInt(mJulPuv[2], 10) / 100.0);
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    // ------------------------------------------------------------
    // 4. JULIOS NUMÉRICO DE 8 DÍGITOS (16/17 + ESF(3) + CIL(3)) Y 7 DÍGITOS (1/2 + ESF(3) + CIL(3))
    // Ej 8 díg: 16200100 (-2.00 -1.00), 17175050 (+1.75 -0.50) -> HiIndex AntiBlue
    // Ej 7 díg: 1050000 (-0.50 0.00), 2175000 (+1.75 0.00) -> CR 1.49 Blanco
    // ------------------------------------------------------------
    var mJulNum = cb.match(/^(16|17)(\d{3})(\d{3})$/);
    if (mJulNum) {
        var esfJ = parseInt(mJulNum[2], 10) / 100.0;
        var cilJ = parseInt(mJulNum[3], 10) / 100.0;
        if (Math.abs(esfJ * 4 - Math.round(esfJ * 4)) < 0.01 && Math.abs(cilJ * 4 - Math.round(cilJ * 4)) < 0.01) {
            id_marca = 4; marca_nombre = 'Julios';
            id_material = 3; material_nombre = 'HiIndex 1.67';
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
            esf = (mJulNum[1] === '16') ? -esfJ : +esfJ;
            cil = -cilJ;
            serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
            return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
        }
    }

    if (cb === '2110336') {
        return armarResultadoCB(cb, 4, 'Julios', 3, 'HiIndex 1.67', 4, 'Foto', 'Monofocal', '1a', -0.25, -1.00, 0.00);
    }

    var mJul7 = cb.match(/^([12])(\d{3})(\d{3})$/);
    if (mJul7) {
        var esfJ7 = parseInt(mJul7[2], 10) / 100.0;
        var cilJ7 = parseInt(mJul7[3], 10) / 100.0;
        if (Math.abs(esfJ7 * 4 - Math.round(esfJ7 * 4)) < 0.01 && Math.abs(cilJ7 * 4 - Math.round(cilJ7 * 4)) < 0.01) {
            id_marca = 4; marca_nombre = 'Julios';
            id_material = 1; material_nombre = 'CR 1.49';
            id_tratamiento = 1; tratamiento_nombre = 'Blanco';
            esf = (mJul7[1] === '1') ? -esfJ7 : +esfJ7;
            cil = -cilJ7;
            serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
            return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
        }
    }

    // ------------------------------------------------------------
    // 5. VISION PLUS (10 dígitos: TTTT + SS(10/14) + III(3) + 0)
    // Prefijos: 0020 (CR AntiBlue), 0013 (CR Foto+Blue), 0005 (HiIndex AntiBlue)
    // ------------------------------------------------------------
    var mVP = cb.match(/^(0020|0013|0005)(10|14)(\d{3})0$/);
    if (mVP) {
        var prefVP = mVP[1];
        var sigVP = mVP[2];
        var idxVP = parseInt(mVP[3], 10);
        id_marca = 1; marca_nombre = 'VisionPlus';

        if (prefVP === '0020') {
            id_material = 1; material_nombre = 'CR 1.49';
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        } else if (prefVP === '0013') {
            id_material = 1; material_nombre = 'CR 1.49';
            id_tratamiento = 6; tratamiento_nombre = 'Foto+Blue';
        } else if (prefVP === '0005') {
            id_material = 3; material_nombre = 'HiIndex 1.67';
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        }

        if (sigVP === '10') {
            esf = -(Math.floor(idxVP / 9) * 0.25);
            cil = -((idxVP % 9) * 0.25);
        } else if (sigVP === '14') {
            if (idxVP < 1) return { ok: false, error: 'Índice positivo fuera de rango en VisionPlus: ' + cb };
            var idxAdj = idxVP - 1;
            esf = +((Math.floor(idxAdj / 9) + 1) * 0.25);
            cil = -((idxAdj % 9) * 0.25);
        }
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    if (cb === '0001210660') {
        return armarResultadoCB(cb, 1, 'VisionPlus', 3, 'HiIndex 1.67', 2, 'AR', 'Monofocal', '2a', -2.00, -2.50, 0.00);
    }

    // 5.5 VISION PLUS BIFOCAL Y PROGRESIVO (10 dígitos: 00021/00022/00028/00032 + S(1/2/3/4) + III(3) + 0)
    var mVPBi = cb.match(/^(00021|00022|00028|00032)([1234])(\d{3})0$/);
    if (mVPBi) {
        var prefVPB = mVPBi[1];
        var sigVPB = mVPBi[2];
        var idxVPB = parseInt(mVPBi[3], 10);
        if (idxVPB >= 1) {
            id_marca = 1; marca_nombre = 'VisionPlus';
            if (prefVPB === '00021') {
                id_material = 1; material_nombre = 'CR 1.49';
                id_tratamiento = 1; tratamiento_nombre = 'Blanco';
                vision = 'Bifocal';
            } else if (prefVPB === '00022') {
                id_material = 3; material_nombre = 'HiIndex 1.67';
                id_tratamiento = 2; tratamiento_nombre = 'AR';
                vision = 'Bifocal';
            } else if (prefVPB === '00028') {
                id_material = 3; material_nombre = 'HiIndex 1.67';
                id_tratamiento = 4; tratamiento_nombre = 'Foto';
                vision = 'Bifocal';
            } else if (prefVPB === '00032') {
                id_material = 1; material_nombre = 'CR 1.49';
                id_tratamiento = 2; tratamiento_nombre = 'AR';
                vision = 'Progresivo';
            }
            var remAdi = idxVPB % 9;
            if (remAdi === 0) remAdi = 9;
            adi = 0.75 + (remAdi * 0.25);
            cil = 0.00;
            if (sigVPB === '1' || sigVPB === '2') {
                esf = +(Math.floor((idxVPB - 1) / 9) * 0.25);
            } else {
                esf = -((Math.floor((idxVPB - 1) / 9) + 1) * 0.25);
            }
            return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
        }
    }

    // ------------------------------------------------------------
    // 6. OPTIVIEW MONOFOCAL (12 dígitos Base 17 y 13 dígitos Poly Blanco)
    // Prefijos: 0011 (HiIndex AR), 0041 (HiIndex AntiBlue), 0061 (HiIndex Foto), 00009 (Poly 1.59 Blanco)
    // ------------------------------------------------------------
    var mOpti = cb.match(/^(0011|0041|0061|00009)([01])(\d{3})000\d$/);
    if (mOpti) {
        var prefOp = mOpti[1];
        var sigOp = mOpti[2];
        var idxOp = parseInt(mOpti[3], 10);
        id_marca = 3; marca_nombre = 'Optiview';

        if (prefOp === '00009') {
            id_material = 2; material_nombre = 'Poly 1.59';
            id_tratamiento = 1; tratamiento_nombre = 'Blanco';
        } else {
            id_material = 3; material_nombre = 'HiIndex 1.67';
            if (prefOp === '0011') {
                id_tratamiento = 2; tratamiento_nombre = 'AR';
            } else if (prefOp === '0041') {
                id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
            } else if (prefOp === '0061') {
                id_tratamiento = 4; tratamiento_nombre = 'Foto';
            }
        }

        var pasosEsfOp = Math.floor(idxOp / 17);
        var pasosCilOp = idxOp % 17;
        esf = (sigOp === '0') ? -(pasosEsfOp * 0.25) : +(pasosEsfOp * 0.25);
        cil = -(pasosCilOp * 0.25);
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
    }

    if (cb === '004300770007') {
        return armarResultadoCB(cb, 3, 'Optiview', 3, 'HiIndex 1.67', 3, 'AntiBlue', 'Monofocal', '2a', -1.75, -3.50, 0.00);
    }
    if (cb === '003207080004') {
        return armarResultadoCB(cb, 3, 'Optiview', 3, 'HiIndex 1.67', 4, 'Foto', 'Bifocal', '1a', +1.00, 0.00, 2.00);
    }
    if (cb === '003217120004') {
        return armarResultadoCB(cb, 3, 'Optiview', 3, 'HiIndex 1.67', 4, 'Foto', 'Bifocal', '1a', +1.00, 0.00, 3.00);
    }

    return { ok: false, error: 'Código no reconocido o formato pendiente de confirmar: ' + cb };
};

function armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi) {
    if (Math.abs(esf) < 0.001) esf = 0.00;
    if (Math.abs(cil) < 0.001) cil = 0.00;
    if (Math.abs(adi) < 0.001) adi = 0.00;

    var esfStr = (esf >= 0 ? '+' : '-') + Math.abs(esf).toFixed(2);
    var cilStr = '-' + Math.abs(cil).toFixed(2);
    var gradLabel = esfStr + ' / ' + cilStr;
    if (adi > 0.001) {
        gradLabel += ' Add +' + Math.abs(adi).toFixed(2);
    }

    return {
        ok: true,
        codigo: cb,
        id_marca: id_marca,
        marca_nombre: marca_nombre,
        id_material: id_material,
        material_nombre: material_nombre,
        id_tratamiento: id_tratamiento,
        tratamiento_nombre: tratamiento_nombre,
        vision: vision,
        serie: serie,
        esf: esf,
        cil: cil,
        adi: adi,
        esfStr: esfStr,
        cilStr: cilStr,
        gradLabel: gradLabel
    };
}

// Extrae tokens de códigos de barras ignorando columnas de texto/graduaciones si pegan desde Excel
window.extraerTokensCB = function(rawText) {
    var lineas = (rawText || '').split(/[\r\n]+/);
    var tokens = [];
    var regexConocidos = /^(12200(HIAR|CRAR|6ABA)[PN]\d{6}|12000FTAR[PN]\d{6}|10000[12]00\d{6}|(16213|10100)[PN]\d{3}N\d{3}1|PUV\d{6}|(16|17)\d{6}|[12]\d{6}|(0020|0013|0005)(10|14)\d{3}0|(00021|00022|00028|00032)[1234]\d{3}0|(0011|0041|0061|00009)[01]\d{3}000\d)$/i;

    for (var i = 0; i < lineas.length; i++) {
        var linea = lineas[i].trim();
        if (!linea) continue;
        var partes = linea.split(/[\t,; ]+/);
        // Si la línea tiene varias columnas (ej. pegada de Excel), buscar la columna que parece código de barras
        if (partes.length > 1) {
            var encontradoEnLinea = false;
            for (var j = partes.length - 1; j >= 0; j--) {
                var p = partes[j].trim();
                if (regexConocidos.test(p) || /^[A-Z0-9]{7,18}$/i.test(p)) {
                    tokens.push(p);
                    encontradoEnLinea = true;
                    break;
                }
            }
            if (!encontradoEnLinea) {
                tokens.push(partes[partes.length - 1]);
            }
        } else {
            tokens.push(partes[0]);
        }
    }
    return tokens;
};

// Agrupa y sumariza una lista de códigos de barras para Alta o Conteo Físico
window.sumarizarTextoCB = function(rawText, ubicacionOpcional, stockLookupFn) {
    var tokens = window.extraerTokensCB(rawText);
    var mapa = {};
    var errores = [];
    var totalValidos = 0;

    tokens.forEach(function(token) {
        var res = window.decodificarCBUniversal(token);
        if (!res.ok) {
            errores.push(res.error);
            return;
        }
        totalValidos++;
        var adiStr = (res.adi && res.adi > 0.001) ? ('+' + Math.abs(res.adi).toFixed(2)) : '';
        var parts = [res.id_marca, res.id_material, res.id_tratamiento, res.vision, res.serie, res.esfStr, res.cilStr];
        if (adiStr) parts.push(adiStr);
        if (ubicacionOpcional) parts.push(ubicacionOpcional);
        var key = parts.join('|');

        if (!mapa[key]) {
            var stockSis = typeof stockLookupFn === 'function' ? (stockLookupFn(key) || 0) : 0;
            mapa[key] = {
                key: key,
                id_marca: res.id_marca,
                marca_nombre: res.marca_nombre,
                id_material: res.id_material,
                material_nombre: res.material_nombre,
                id_tratamiento: res.id_tratamiento,
                tratamiento_nombre: res.tratamiento_nombre,
                vision: res.vision,
                serie: res.serie,
                esf: res.esf,
                cil: res.cil,
                adi: res.adi || 0.00,
                esfStr: res.esfStr,
                cilStr: res.cilStr,
                gradLabel: res.gradLabel,
                stock_sistema: stockSis,
                cantidad: 0,
                codigo_ejemplo: res.codigo
            };
        }
        mapa[key].cantidad++;
    });

    var lotes = Object.values(mapa);
    lotes.sort(function(a, b) {
        if (a.marca_nombre !== b.marca_nombre) return a.marca_nombre.localeCompare(b.marca_nombre);
        if (a.tratamiento_nombre !== b.tratamiento_nombre) return a.tratamiento_nombre.localeCompare(b.tratamiento_nombre);
        if (b.esf !== a.esf) return b.esf - a.esf;
        return b.cil - a.cil;
    });

    return {
        lotes: lotes,
        errores: errores,
        totalValidos: totalValidos
    };
};
