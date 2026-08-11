jQuery(document).ready(function($) {

    // --- Toast Notification Helper ---
    function showToast(message, type) {
        type = type || 'info';
        var $container = $('#syndicore-toast-container');
        if (!$container.length) {
            $container = $('<div id="syndicore-toast-container"></div>').appendTo('body');
        }

        var $toast = $('<div class="syndicore-toast ' + type + '"><span>' + message + '</span></div>');
        $container.append($toast);

        setTimeout(function() {
            $toast.fadeOut(300, function() {
                $(this).remove();
            });
        }, 4000);
    }

    // --- Tab Switching Logic (Options Page) ---
    $('.syndicore-tab-btn').on('click', function(e) {
        e.preventDefault();
        var targetTab = $(this).data('tab');

        $('.syndicore-tab-btn').removeClass('active');
        $(this).addClass('active');

        $('.syndicore-tab-content').removeClass('active');
        $('#tab-' + targetTab).addClass('active');
    });

    // --- Template Tag Click-to-Insert Helper ---
    var $activeFocusInput = null;

    $('.syndicore-modern-input, .syndicore-form-group input, .syndicore-form-group textarea').on('focus', function() {
        $activeFocusInput = $(this);
    });

    $('.syndicore-tag-pill').on('click', function(e) {
        e.preventDefault();
        var tag = $(this).data('tag');

        if ($activeFocusInput && $activeFocusInput.length) {
            var el = $activeFocusInput[0];
            var start = el.selectionStart || 0;
            var end = el.selectionEnd || 0;
            var val = $activeFocusInput.val();

            $activeFocusInput.val(val.substring(0, start) + tag + val.substring(end));
            el.selectionStart = el.selectionEnd = start + tag.length;
            $activeFocusInput.focus();
            showToast('Inserted ' + tag + ' into active field', 'info');
        } else {
            showToast('Click an input field first, then click a tag pill to insert!', 'warning');
        }
    });

    // --- Copy to Clipboard Helper ---
    $('.syndicore-copy-btn').on('click', function(e) {
        e.preventDefault();
        var targetId = $(this).data('target');
        var textToCopy = $('#' + targetId).val();

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(textToCopy).then(function() {
                showToast('Webhook URL copied to clipboard!', 'success');
            });
        } else {
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(textToCopy).select();
            document.execCommand('copy');
            $temp.remove();
            showToast('Webhook URL copied to clipboard!', 'success');
        }
    });

    // --- Live Search & Filter for Integrations List ---
    $('#syndicore-search-input').on('keyup', function() {
        var query = $(this).val().toLowerCase();
        filterCards(query, $('.syndicore-filter-btn.active').data('filter'));
    });

    $('.syndicore-filter-btn').on('click', function() {
        $('.syndicore-filter-btn').removeClass('active');
        $(this).addClass('active');
        var filter = $(this).data('filter');
        var query = $('#syndicore-search-input').val().toLowerCase();
        filterCards(query, filter);
    });

    function filterCards(query, filter) {
        $('.syndicore-card').each(function() {
            var $card = $(this);
            var title = $card.find('.syndicore-card-title').text().toLowerCase();
            var isActive = $card.hasClass('is-active');

            var matchesSearch = title.indexOf(query) !== -1;
            var matchesFilter = true;

            if (filter === 'active') matchesFilter = isActive;
            if (filter === 'inactive') matchesFilter = !isActive;

            if (matchesSearch && matchesFilter) {
                $card.fadeIn(200);
            } else {
                $card.fadeOut(200);
            }
        });
    }

    // --- AJAX Toggle Integration Status ---
    $('.syn-toggle-integration').on('change', function() {
        var $checkbox = $(this);
        var integrationId = $checkbox.data('id');
        var active = $checkbox.is(':checked') ? 1 : 0;
        var $card = $checkbox.closest('.syndicore-card');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'syndicore_toggle_integration',
                id: integrationId,
                active: active,
                nonce: SyndicoreAdmin.nonce
            },
            success: function(res) {
                if (res.success) {
                    if (active) {
                        $card.addClass('is-active');
                    } else {
                        $card.removeClass('is-active');
                    }
                    showToast(res.data.message, 'success');
                } else {
                    $checkbox.prop('checked', !active);
                    showToast(res.data || 'Failed to toggle status.', 'error');
                }
            },
            error: function() {
                $checkbox.prop('checked', !active);
                showToast('Network error while toggling status.', 'error');
            }
        });
    });

    // --- AJAX Force Sync Now ---
    $('.syndicore-sync-now-btn').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var integrationId = $btn.data('id');
        var $card = $btn.closest('.syndicore-card');
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<svg class="syndicore-spin" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4m0 12v4M4.93 4.93l2.83 2.83m8.48 8.48l2.83 2.83M2 12h4m12 0h4M4.93 19.07l2.83-2.83m8.48-8.48l2.83-2.83"/></svg> Syncing...');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'syndicore_force_sync_now',
                id: integrationId,
                nonce: SyndicoreAdmin.nonce
            },
            success: function(res) {
                $btn.prop('disabled', false).html(originalHtml);
                if (res.success) {
                    $card.find('.stat-integrated').text(res.data.integrated);
                    $card.find('.stat-found').text(res.data.found);
                    $card.find('.stat-last-fetch').text(res.data.last_fetch);
                    showToast(res.data.message, 'success');
                } else {
                    showToast(res.data || 'Sync failed.', 'error');
                }
            },
            error: function() {
                $btn.prop('disabled', false).html(originalHtml);
                showToast('Error executing force sync.', 'error');
            }
        });
    });

    // --- AJAX Validate & Preview URL ---
    $('#syndicore-validate-btn').on('click', function(e) {
        e.preventDefault();
        
        var url = $('#syndicore-url').val();
        if (!url) {
            showToast('Please enter a feed URL first.', 'error');
            return;
        }

        var $btn = $(this);
        var $previewContainer = $('.syndicore-preview-container');
        var $previewContent = $('#syndicore-preview-content');

        $btn.prop('disabled', true).html('<svg class="syndicore-spin" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4m0 12v4M4.93 4.93l2.83 2.83m8.48 8.48l2.83 2.83M2 12h4m12 0h4M4.93 19.07l2.83-2.83m8.48-8.48l2.83-2.83"/></svg> Validating...');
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
                $btn.prop('disabled', false).html('Validate & Preview');

                if (response.success) {
                    var data = response.data;
                    
                    if (data.converted_url) {
                        $('#syndicore-url').val(data.converted_url);
                        showToast('URL automatically converted to feed link!', 'info');
                    }

                    var html = '<h3 style="font-size: 15px; font-weight: 700; margin-bottom: 14px; color: var(--syn-text-main);">Live Feed Preview (' + data.items.length + ' items)</h3>';
                    
                    $.each(data.items, function(i, item) {
                        html += '<div class="syndicore-preview-item">';
                        html += '<h4>' + item.title + '</h4>';
                        html += '<p class="preview-date">' + item.date + '</p>';
                        if (item.image) {
                            html += item.image;
                        }
                        html += '</div>';
                    });
                    
                    $previewContent.html(html);
                    $previewContainer.fadeIn(300);
                    showToast('Feed fetched successfully!', 'success');
                } else {
                    showToast('Validation Error: ' + response.data, 'error');
                }
            },
            error: function() {
                $btn.prop('disabled', false).html('Validate & Preview');
                showToast('An error occurred while validating the feed URL.', 'error');
            }
        });
    });

});
