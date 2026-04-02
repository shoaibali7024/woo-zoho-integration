jQuery(document).ready(function($) {
	console.log('assign-brands-models-form');	
	let selectedCategory;   
	$('#assign-brands-models-form').on('submit', function(e) {      
		e.preventDefault();       
		var category_id = $('#product_category').val();		
		selectedCategory = $('#product_category option:selected').text();        
		if (category_id == '-1') {            
		alert('Please select a category');           
		return;        
		}		       
		processBatch(category_id, 1);  
	});    
	
	function processBatch(category_id, paged) {
			console.log(paged);       						$("#assign-brand-loader").show();
			$.ajax({            
				url: ajax_object.ajax_url,            
				method: 'POST',            
				dataType: 'json',            
				data: {                
					action: 'assign_brands_models',                
					category_id: category_id,                
					paged: paged            
				},			
				beforeSend: function(){				
					$('#result').html('');
				},
				success: function(response) {
					if (response.remaining_products > 0) {
						paged++;
						processBatch(category_id, paged);
					} else { 											$("#assign-brand-loader").hide();
						paged = 1; 
						$('#result').html('<span style="margin-top:20px;">Brands and Models have been assigned successfully for the category <h3>'+selectedCategory+'</h3>.</span>');
					}
				},
				error: function(error) {					$("#assign-brand-loader").hide();
					$('#result').html('An error occurred.');
				}
		});	}	$('#update-meta-form').on('submit', function(e) {        e.preventDefault();        var category_id = $("#update_product_category").val();        if (!category_id) {            alert("Please select a category.");            return;        }        $("#update-meta-loader").show();        $("#update-meta-result").html("");        var totalUpdated = 0; /* Initialize count */        function processBatch(paged) {            $.ajax({                type: "POST",                url: ajax_object.ajax_url,                data: {                    action: "update_brands_and_models_to_product_meta",                    category_id: category_id,                    paged: paged,                    nonce: ajax_object.update_meta_nonce                },                success: function (response) {                    if (response.success) {                        totalUpdated += response.data.updated_count; /* Add batch count to total */                        $("#update-meta-result").html('<div class="updated"><p>' + totalUpdated + ' products updated.</p></div>');                        if (response.data.has_more) {                            processBatch(paged + 1); /* Continue to next batch */                        } else {                            $("#update-meta-loader").hide();                        }                    } else {                        $("#update-meta-result").html('<div class="error"><p>' + response.data.message + '</p></div>');                        $("#update-meta-loader").hide();                    }                },                error: function () {                    $("#update-meta-result").html('<div class="error"><p>An error occurred. Please try again.</p></div>');                    $("#update-meta-loader").hide();                }            });        }        processBatch(1);    });});	