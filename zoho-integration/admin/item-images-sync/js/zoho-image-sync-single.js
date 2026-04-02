jQuery(function($) {
    $('#jma-sync-zoho-single').on('click', function() {
        const $btn = $(this);
        const $spinner = $btn.find('.spinner');
        const productId = $btn.data('product-id');

        // Show spinner
        $spinner.css('visibility', 'visible');

        $.post(jmaZohoSingle.ajax_url, {
            action: 'jma_sync_single_zoho_image',
            nonce: jmaZohoSingle.nonce,
            product_id: productId
        }, function(response) {
            $spinner.css('visibility', 'hidden'); // Hide spinner when done
            if (response.success) {
                alert(response.data.message);
                location.reload(); // reload page on OK
            } else {
                alert(response.data.message || '❌ Sync failed unexpectedly.');
                location.reload();
            }
        }).fail(function(xhr, status, error) {
            $spinner.css('visibility', 'hidden'); // Hide spinner on error
            alert("AJAX error: " + error);
            location.reload();
        });
    });
});
