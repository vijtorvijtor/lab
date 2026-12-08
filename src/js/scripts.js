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

    $(document).on('keypress', '.cantidad-input', function(e) {
        if (e.which == 13) {
            e.preventDefault();
            var $this = $(this);
            var id_grad = $this.data('id');
            var cantidad = $this.val();
            if (cantidad > 0) {
                var formData = $('#formInventario').serializeArray();
                formData.push({name: 'id_grad', value: id_grad});
                formData.push({name: 'cantidad', value: cantidad});
                formData.push({name: 'ajax', value: 1});
                $.post('alta_material.php', formData, function(res) {
                    $this.addClass('border-success');
                    $this.closest('tr').next().find('.cantidad-input').focus();
                });
            }
        }
    });
});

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
    // 1. SETO (16 caracteres: 12200 + MAT/TRAT(4) + P/N + ESF(3) + CIL(3))
    // Ej: 12200HIARN000200, 12200CRARP100000, 122006ABAN225200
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

    // ------------------------------------------------------------
    // 2. MIA VISION (14 caracteres: 16213 + P/N + ESF(3) + N + CIL(3) + 1)
    // Ej: 16213N200N0751
    // ------------------------------------------------------------
    var mMia = cb.match(/^16213([PN])(\d{3})N(\d{3})1$/);
    if (mMia) {
        id_marca = 9; marca_nombre = 'MiaVision';
        id_material = 3; material_nombre = 'HiIndex 1.67';
        id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        var esfM = parseInt(mMia[2], 10) / 100.0;
        var cilM = parseInt(mMia[3], 10) / 100.0;
        esf = (mMia[1] === 'N') ? -esfM : +esfM;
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
    // 4. JULIOS NUMÉRICO DE 8 DÍGITOS (16/17 + ESF(3) + CIL(3))
    // Ej: 16200100 (-2.00 -1.00), 17175050 (+1.75 -0.50)
    // ------------------------------------------------------------
    var mJulNum = cb.match(/^(16|17)(\d{3})(\d{3})$/);
    if (mJulNum) {
        var esfJ = parseInt(mJulNum[2], 10) / 100.0;
        var cilJ = parseInt(mJulNum[3], 10) / 100.0;
        // Validar que sean múltiplos de 0.25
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

    // ------------------------------------------------------------
    // 6. OPTIVIEW MONOFOCAL (12 dígitos Base 17: TTTT + S(0/1) + III(3) + 000 + C)
    // Prefijos: 0011 (HiIndex AR), 0041 (HiIndex AntiBlue), 0061 (HiIndex Foto)
    // ------------------------------------------------------------
    var mOpti = cb.match(/^(0011|0041|0061)([01])(\d{3})000\d$/);
    if (mOpti) {
        var prefOp = mOpti[1];
        var sigOp = mOpti[2];
        var idxOp = parseInt(mOpti[3], 10);
        id_marca = 3; marca_nombre = 'Optiview';
        id_material = 3; material_nombre = 'HiIndex 1.67';

        if (prefOp === '0011') {
            id_tratamiento = 2; tratamiento_nombre = 'AR';
        } else if (prefOp === '0041') {
            id_tratamiento = 3; tratamiento_nombre = 'AntiBlue';
        } else if (prefOp === '0061') {
            id_tratamiento = 4; tratamiento_nombre = 'Foto';
        }

        var pasosEsfOp = Math.floor(idxOp / 17);
        var pasosCilOp = idxOp % 17;
        esf = (sigOp === '0') ? -(pasosEsfOp * 0.25) : +(pasosEsfOp * 0.25);
        cil = -(pasosCilOp * 0.25);
        serie = (Math.abs(cil) > 2.001) ? '2a' : '1a';
        return armarResultadoCB(cb, id_marca, marca_nombre, id_material, material_nombre, id_tratamiento, tratamiento_nombre, vision, serie, esf, cil, adi);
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
    var regexConocidos = /^(12200(HIAR|CRAR|6ABA)[PN]\d{6}|16213[PN]\d{3}N\d{3}1|PUV\d{6}|(16|17)\d{6}|(0020|0013|0005)(10|14)\d{3}0|(0011|0041|0061)[01]\d{3}000\d)$/i;

    for (var i = 0; i < lineas.length; i++) {
        var linea = lineas[i].trim();
        if (!linea) continue;
        var partes = linea.split(/[\t,; ]+/);
        // Si la línea tiene varias columnas (ej. pegada de Excel), buscar la columna que parece código de barras
        if (partes.length > 1) {
            var encontradoEnLinea = false;
            for (var j = partes.length - 1; j >= 0; j--) {
                var p = partes[j].trim();
                if (regexConocidos.test(p) || /^[A-Z0-9]{8,18}$/i.test(p)) {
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
