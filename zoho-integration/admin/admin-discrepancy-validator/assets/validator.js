jQuery(document).ready(function($) {
    $('#dv_run_check').on('click', function() {
        var fileInput = $('#dv_csv_file')[0].files[0];
        if (!fileInput) {
            alert('Please select a CSV file.');
            return;
        }

        var data = new FormData();
        data.append('action', 'dv_check_discrepancies');
        data.append('csv_file', fileInput);
        data.append('nonce', DV_Ajax.nonce);

        $('#dv_loader').show();
        $('#dv_results').hide().empty();

        $.ajax({
            url: DV_Ajax.ajax_url,
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            success: function(response) {
                $('#dv_loader').hide();
                if (response.success) {
                    $('#dv_results').html(response.data).show();
                } else {
                    $('#dv_results').text('Error: ' + response.data).show();
                }
            },
            error: function() {
                $('#dv_loader').hide();
                $('#dv_results').text('AJAX error occurred.').show();
            }
        });
    });
});
