jQuery(function ($) {
    let syncing = false;
    const delayAfterEachBatch = 20; // Seconds delay between batches

    function startCountdown(seconds, callback) {
        let remaining = seconds;
        $('#zoho-sync-status').html(`<strong>Waiting ${remaining}s before next batch...</strong>`);
        const countdownTimer = setInterval(function () {
            remaining--;
            if (remaining <= 0) {
                clearInterval(countdownTimer);
                callback();
            } else {
                $('#zoho-sync-status').html(`<strong>Waiting ${remaining}s before next batch...</strong>`);
            }
        }, 1000);
    }

    function runImageBatchSync(forceRefresh = 0, page = 1, batchSize = 8) {
        if (syncing) return;
        syncing = true;
        $('#zoho-sync-status').html(`<strong>Syncing Images...</strong>`);

        $.post(syncZoho.ajax_url, {
            action: 'sync_zoho_images_batch',
            nonce: syncZoho.nonce,
            force_refresh: forceRefresh,
            page: page,
            batch_size: batchSize
        }, function (response) {
            if (response.success) {
                $('#zoho-sync-status').html(`<strong>${response.data.message}</strong>`);
                if (response.data.completed) {
                    $('#zoho-sync-status').append('<br><strong>✅ All products have been synced!</strong>');
                    syncing = false;
                } else {
                    syncing = false;
                    const nextPage = response.data.next_page || (page + 1);
                    startCountdown(delayAfterEachBatch, function () {
                        runImageBatchSync(forceRefresh, nextPage, batchSize);
                    });
                }
            } else if (response.data && response.data.code === 43) {
                alert("⚠️ Zoho API rate limit hit. Sync paused.");
                $('#zoho-sync-status').html('<strong style="color:orange;">Rate limit hit. Sync paused.</strong>');
                syncing = false;
            } else {
                alert("❌ Sync failed unexpectedly.");
                $('#zoho-sync-status').text('Sync failed.');
                console.error(response);
                syncing = false;
            }
        }).fail(function (xhr, status, error) {
            alert("AJAX error: " + error);
            $('#zoho-sync-status').text('AJAX request failed.');
            console.error(error);
            syncing = false;
        });
    }

    $('#sync-zoho-images').on('click', function () {
        if (syncing) return;

        const force = $('#force-refresh-images').is(':checked') ? 1 : 0;
        const startPage = parseInt($('#start-batch-number').val()) || 1;
        const batchSize = parseInt($('#batch-size').val()) || 8;

        $('#zoho-sync-status').text('Starting image sync from Zoho...');
        runImageBatchSync(force, startPage, batchSize);
    });
});


jQuery(function($) {
    $('#view-failed-skus').on('click', function(e) {
        e.preventDefault();
        $('#failed-skus-modal').dialog({
            modal: true,
            width: 600,
            height: 400,
            buttons: { Close: function() { $(this).dialog("close"); } }
        });
    });

    $('#view-no-image-skus').on('click', function(e) {
        e.preventDefault();
        $('#no-image-skus-modal').dialog({
            modal: true,
            width: 600,
            height: 400,
            buttons: { Close: function() { $(this).dialog("close"); } }
        });
    });
});
