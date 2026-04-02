jQuery(document).ready(function ($) {
  $('#csv-upload-form').on('submit', function (e) {
    e.preventDefault();

    const formData = new FormData(this);
    formData.append('action', 'upload_product_specs_csv');

    const ajaxurl = window.ajax_obj?.ajax_url || document.location.origin + '/wp-admin/admin-ajax.php';

    // Show full-screen overlay loader
    $('#csv-upload-overlay').show();

    $.ajax({
      url: ajaxurl,
      method: 'POST',
      data: formData,
      dataType: 'json',
      processData: false, // REQUIRED
      contentType: false, // REQUIRED
      success: function (res) {
        if (res.success && res.data?.message) {
          $('#csv-upload-result').html('<p style="color:green;">' + res.data.message + '</p>');
        } else if (res.data?.message) {
          $('#csv-upload-result').html('<p style="color:red;">' + res.data.message + '</p>');
        } else {
          $('#csv-upload-result').html('<p style="color:red;">Unexpected error. Please check the file format.</p>');
        }
      },
      error: function (xhr, status, error) {
        $('#csv-upload-result').html('<p style="color:red;">AJAX error: ' + error + '</p>');
      },
      complete: function () {
        // Hide overlay loader after request is complete
        $('#csv-upload-overlay').hide();
      }
    });
  });
});
