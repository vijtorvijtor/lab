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
