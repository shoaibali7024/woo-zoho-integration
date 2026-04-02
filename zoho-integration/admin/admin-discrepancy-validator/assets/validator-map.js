jQuery(document).ready(function($) {
    $('#dv_map_button').on('click', function() {
        const file = $('#dv_csv_file')[0].files[0];
        if (!file) return alert('Please select a CSV file.');

        const reader = new FileReader();
        reader.onload = function(e) {
            const text = e.target.result;
            const lines = text.split('\n');
            const headers = lines[0].split(',');
            // AJAX retrieve attributes for category
            const formData = new FormData();
            formData.append('action', 'dv_get_attributes');
            formData.append('filename', file.name);
            formData.append('headers', JSON.stringify(headers));
            formData.append('nonce', DV_Ajax.nonce);

            $.ajax({
                url: DV_Ajax.ajax_url,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (!response.success) return alert('Error: ' + response.data);
                    $('#dv_mapping_section').html(response.data).show();
                }
            });
        };
        reader.readAsText(file);
    });

    $('#dv_mapping_section').on('click', '#dv_validate_button', function() {
        const mapping = {};
        $('#dv_mapping_section .attribute-row').each(function() {
            const attr = $(this).data('attribute');
            const column = $(this).find('select').val();
            if (column) mapping[attr] = column;
        });

        const file = $('#dv_csv_file')[0].files[0];
        const formData = new FormData();
        formData.append('action', 'dv_check_discrepancies');
        formData.append('csv_file', file);
        formData.append('mapping', JSON.stringify(mapping));
        formData.append('nonce', DV_Ajax.nonce);

        $('#dv_loader').show();
        $('#dv_results').hide().empty();

        $.ajax({
            url: DV_Ajax.ajax_url,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success(resp) {
                $('#dv_loader').hide();
                if (resp.success) $('#dv_results').html(resp.data).show();
                else $('#dv_results').text('Error: ' + resp.data).show();
            },
            error() {
                $('#dv_loader').hide();
                $('#dv_results').text('AJAX error.').show();
            }
        });
    });
});
