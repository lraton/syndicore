jQuery(document).ready(function($) {
    $('#syndicore-validate-btn').on('click', function(e) {
        e.preventDefault();
        
        var url = $('#syndicore-url').val();
        if (!url) {
            alert('Please enter a URL first.');
            return;
        }

        var $btn = $(this);
        var $spinner = $('.syndicore-spinner');
        var $previewContainer = $('.syndicore-preview-container');
        var $previewContent = $('#syndicore-preview-content');

        $btn.prop('disabled', true);
        $spinner.addClass('active');
        $previewContainer.hide();
        $previewContent.empty();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'syndicore_validate_url',
                url: url,
                nonce: SyndicoreAdmin.nonce
            },
            success: function(response) {
                $btn.prop('disabled', false);
                $spinner.removeClass('active');

                if (response.success) {
                    var data = response.data;
                    
                    if (data.converted_url) {
                        $('#syndicore-url').val(data.converted_url);
                        alert('URL converted to RSS feed automatically: ' + data.converted_url);
                    }

                    var html = '<h3>Preview (' + data.items.length + ' items found)</h3>';
                    
                    $.each(data.items, function(i, item) {
                        html += '<div class="syndicore-preview-item">';
                        html += '<h4>' + item.title + '</h4>';
                        html += '<p><em>' + item.date + '</em></p>';
                        if (item.image) {
                            html += item.image;
                        }
                        html += '</div>';
                    });
                    
                    $previewContent.html(html);
                    $previewContainer.fadeIn();
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function() {
                $btn.prop('disabled', false);
                $spinner.removeClass('active');
                alert('An unexpected error occurred while validating the URL.');
            }
        });
    });
});
