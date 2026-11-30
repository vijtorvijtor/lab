$(document).ready(function() {
    $('.select-filtrable').select2({
        width: '100%',
        placeholder: 'Buscar...',
        allowClear: true,
        minimumResultsForSearch: 0,
        matcher: function(params, data) {
            if ($.trim(params.term) === '') return data;
            if (typeof data.text === 'undefined') return null;
            // Soporta filtro multi-términos con lógica && (sin importar orden de palabras)
            var terms = $.trim(params.term).toLowerCase().split(/\s+/).filter(Boolean);
            var text = data.text.toLowerCase();
            for (var i = 0; i < terms.length; i++) {
                if (text.indexOf(terms[i]) === -1) {
                    return null;
                }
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
