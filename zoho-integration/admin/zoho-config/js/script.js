jQuery(document).ready(function($) {
    
	var page_num = 1;
	var per_page = 60;
	/*
			var page_num = 29;
	var per_page = 5;*/
	//var page_num = 206;
	//var per_page = 1;
    var total_synced = 0;
	var is_cancelled = false;

	/*$('#sync-zoho-products').on('click', function() {
        var button = $(this);
        synchronize_zoho_products_to_store(button);
    });*/
	
	$('#sync-zoho-products').on('click', function() {
		var category = jQuery('#zoho_parent_category').val();
		if(category == '986'){
			per_page = 10;
			//page_num = 87;
		}
		
		if(category == '1132'){
			per_page = 30;
			//page_num = 12;
		}
		
		if(category == '13864'){
			per_page = 30;
			//page_num = 12;
		}
		
		if(category == '13882'){
			per_page = 5;
			//page_num = 12;
		}
		
		
		/*if(category == '13849'){
			per_page = 20;
			//page_num = 79;
		}*/
		
		if (!category) {
            alert('Please Select Category to Sync Products!');
            return;
        }
        var button = $(this);
        is_cancelled = false;
        synchronize_zoho_products_to_store(button);
        $('#cancel-sync').show();
    });

    $('#cancel-sync').on('click', function() {
        is_cancelled = true;
        $(this).hide();
    });
			
	function synchronize_zoho_products_to_store(button){
		
		if (is_cancelled) {
            button.prop('disabled', false);
            alert('Synchronization cancelled.');
            return;
        }
		var category = jQuery('#zoho_parent_category').val();
		if (!category) {
            alert('Please Select Category to Sync Products!');
            return;
        }
		
		button.prop('disabled', true);
        var icon = button.find('.dashicons');
        icon.addClass('rotating');
        $.ajax({
            url: syncZoho.ajax_url,
            type: 'POST',
            data: {
                action: 'sync_zoho_products',
                category: category,
                per_page: per_page,
                page_num: page_num,
                nonce: syncZoho.nonce
            },
            success: function(response) {
				
				console.log('page num :-'+page_num);
				console.log(response);
                if (response.success) {
					console.log('items synced..00 -> '+response.data.items_synced);
					total_synced += parseInt(response.data.items_synced); // update the total synced count
                    $('#sync-count').text('Total Synced: ' + total_synced +' items');

                    if (response.data.has_more_page && !is_cancelled && page_num < 90) {
						page_num++;
						setTimeout(function(){
							synchronize_zoho_products_to_store(button);
						},1000);
					}else{
						page_num = 1;
						button.prop('disabled', false);
                        icon.removeClass('rotating');
                        $('#cancel-sync').hide();
                        alert('Products imported successfully!');
					}
                } else {
                    button.prop('disabled', false);
                    icon.removeClass('rotating');
                    $('#cancel-sync').hide();
                    alert('Error: ' + response.data.message);
                }
				
            },
            error: function() {
                button.prop('disabled', false);
                icon.removeClass('rotating');
                $('#cancel-sync').hide();
                alert('An unexpected error occurred.');
            }
        });
	}
	
	
	// Check if access token is expired
    var accessToken = $('#zoho_access_token').val();
    if (accessToken === 'expired') {
        $('.expired-token-message').text('Token expired. Please refresh.');
        $('.refresh-access-token').show();
    } else {
        $('.expired-token-message').text('');
        $('.refresh-access-token').hide();
    }	

    // CSS to rotate the icon
    $('<style>')
        .prop('type', 'text/css')
        .html('@keyframes rotating { from { transform: rotate(0deg); } to { transform: rotate(360deg); } } .rotating { animation: rotating 1s linear infinite; }')
        .appendTo('head');
		
	// Add a container for the sync count
    $('<span id="sync-count" style="margin-left: 10px; font-weight: bold;"></span>').insertAfter('#sync-zoho-products');
	$('<button id="cancel-sync" class="button action" style="margin-left: 10px; display: none;">Cancel Sync</button>').insertAfter('#sync-zoho-products');
});
