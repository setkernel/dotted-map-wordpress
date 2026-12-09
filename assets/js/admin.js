jQuery(document).ready(function($) {
    'use strict';
    
    // Initialize color pickers
    $('.color-picker').wpColorPicker();
    
    // Form handling
    $('#dotted-map-form').on('submit', function(e) {
        e.preventDefault();
        saveMap();
    });
    
    // Preview map
    $('#preview-map').on('click', function() {
        previewMap();
    });
    
    // Delete map
    $('.delete-map').on('click', function() {
        var mapId = $(this).data('id');
        if (confirm(dottedMapAdmin.strings.confirm_delete)) {
            deleteMap(mapId);
        }
    });
    
    // Copy shortcode
    $('.copy-shortcode').on('click', function() {
        var shortcode = $(this).data('shortcode');
        copyToClipboard(shortcode);
        
        var $button = $(this);
        $button.addClass('copied');
        setTimeout(function() {
            $button.removeClass('copied');
        }, 2000);
    });
    
    // Auto-preview when settings change
    var previewTimeout;
    $('#dotted-map-form input, #dotted-map-form select').on('change input', function() {
        clearTimeout(previewTimeout);
        previewTimeout = setTimeout(function() {
            if ($('#map-preview svg').length > 0) {
                previewMap();
            }
        }, 500);
    });
    
    // Save map function
    function saveMap() {
        var $form = $('#dotted-map-form');
        var $submitButton = $('#save_map');
        
        // Validate form
        if (!validateForm()) {
            return;
        }
        
        // Show loading state
        $submitButton.prop('disabled', true).val(dottedMapAdmin.strings.loading);
        
        // Prepare data
        var formData = {
            action: 'dotted_map_save',
            nonce: dottedMapAdmin.nonce,
            map_id: $('input[name="map_id"]').val(),
            name: $('#map_name').val(),
            description: $('#map_description').val(),
            width: $('#map_width').val(),
            height: $('#map_height').val(),
            grid: $('#map_grid').val(),
            shape: $('#map_shape').val(),
            color: $('#map_color').val(),
            backgroundColor: $('#map_background_color').val(),
            radius: $('#map_radius').val(),
            countries: $('#map_countries').val()
        };
        
        // Send AJAX request
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    showNotice(dottedMapAdmin.strings.success, 'success');
                    
                    // Update form if new map
                    if (response.data.id && !formData.map_id) {
                        $('input[name="map_id"]').val(response.data.id);
                        // Update URL
                        var newUrl = window.location.href.split('?')[0] + '?page=dotted-maps-add&id=' + response.data.id;
                        window.history.replaceState({}, '', newUrl);
                    }
                } else {
                    showNotice(response.data || dottedMapAdmin.strings.error, 'error');
                }
            },
            error: function() {
                showNotice(dottedMapAdmin.strings.error, 'error');
            },
            complete: function() {
                $submitButton.prop('disabled', false).val($submitButton.data('original-value') || 'Save Map');
            }
        });
    }
    
    // Preview map function
    function previewMap() {
        var $previewButton = $('#preview-map');
        var $previewContainer = $('#map-preview');
        
        // Show loading state
        $previewButton.prop('disabled', true).text(dottedMapAdmin.strings.loading);
        $previewContainer.addClass('dotted-map-loading');
        
        // Prepare data
        var formData = {
            action: 'dotted_map_preview',
            nonce: dottedMapAdmin.nonce,
            width: $('#map_width').val(),
            height: $('#map_height').val(),
            grid: $('#map_grid').val(),
            shape: $('#map_shape').val(),
            color: $('#map_color').val(),
            backgroundColor: $('#map_background_color').val(),
            radius: $('#map_radius').val(),
            countries: $('#map_countries').val()
        };
        
        // Send AJAX request
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    $previewContainer.html(response.data.svg);
                } else {
                    $previewContainer.empty().append($('<p class="error">').text(response.data || dottedMapAdmin.strings.error));
                }
            },
            error: function() {
                $previewContainer.empty().append($('<p class="error">').text(dottedMapAdmin.strings.error));
            },
            complete: function() {
                $previewButton.prop('disabled', false).text('Preview Map');
                $previewContainer.removeClass('dotted-map-loading');
            }
        });
    }
    
    // Delete map function
    function deleteMap(mapId) {
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'dotted_map_delete',
                nonce: dottedMapAdmin.nonce,
                map_id: mapId
            },
            success: function(response) {
                if (response.success) {
                    // Remove card from DOM
                    $('.dotted-map-card').has('[data-id="' + mapId + '"]').fadeOut(300, function() {
                        $(this).remove();
                    });
                    showNotice('Map deleted successfully', 'success');
                } else {
                    showNotice(response.data || dottedMapAdmin.strings.error, 'error');
                }
            },
            error: function() {
                showNotice(dottedMapAdmin.strings.error, 'error');
            }
        });
    }
    
    // Form validation
    function validateForm() {
        var isValid = true;
        
        // Clear previous errors
        $('.dotted-map-form-error').removeClass('dotted-map-form-error');
        $('.dotted-map-error-message').remove();
        
        // Validate required fields
        var requiredFields = ['map_name', 'map_width', 'map_height'];
        requiredFields.forEach(function(fieldName) {
            var $field = $('#' + fieldName);
            if (!$field.val().trim()) {
                addFieldError($field, 'This field is required');
                isValid = false;
            }
        });
        
        // Validate numeric fields
        var numericFields = {
            'map_width': {min: 100, max: 2000},
            'map_height': {min: 100, max: 2000},
            'map_radius': {min: 0.1, max: 10}
        };
        
        Object.keys(numericFields).forEach(function(fieldName) {
            var $field = $('#' + fieldName);
            var value = parseFloat($field.val());
            var constraints = numericFields[fieldName];
            
            if (isNaN(value) || value < constraints.min || value > constraints.max) {
                addFieldError($field, 'Value must be between ' + constraints.min + ' and ' + constraints.max);
                isValid = false;
            }
        });
        
        // Validate color fields
        var colorFields = ['map_color', 'map_background_color'];
        colorFields.forEach(function(fieldName) {
            var $field = $('#' + fieldName);
            var value = $field.val();
            if (!/^#[0-9A-Fa-f]{6}$/.test(value)) {
                addFieldError($field, 'Please enter a valid hex color code');
                isValid = false;
            }
        });
        
        return isValid;
    }
    
    // Add field error
    function addFieldError($field, message) {
        $field.addClass('dotted-map-form-error');
        $field.after('<span class="dotted-map-error-message">' + message + '</span>');
    }
    
    // Show notice
    function showNotice(message, type) {
        var $notice = $('<div class="dotted-map-notice">').addClass(type).text(message);
        $('.wrap > h1').after($notice);
        
        // Auto-remove after 5 seconds
        setTimeout(function() {
            $notice.fadeOut(300, function() {
                $(this).remove();
            });
        }, 5000);
    }
    
    // Copy to clipboard
    function copyToClipboard(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text);
        } else {
            // Fallback for older browsers
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
        }
    }
    
    // Load map previews on the main page
    if ($('.dotted-map-card').length > 0) {
        $('.dotted-map-card').each(function() {
            var $card = $(this);
            var $preview = $card.find('.dotted-map-preview');
            var mapId = $card.find('.delete-map').data('id');
            
            if (mapId && $preview.length > 0) {
                loadMapPreview(mapId, $preview);
            }
        });
    }
    
    // Load map preview
    function loadMapPreview(mapId, $container) {
        $container.addClass('dotted-map-loading');
        
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'dotted_map_get',
                nonce: dottedMapAdmin.nonce,
                map_id: mapId
            },
            success: function(response) {
                if (response.success && response.data) {
                    // Generate a smaller preview
                    var config = response.data.config;
                    config.width = 200;
                    config.height = 120;
                    
                    $.ajax({
                        url: dottedMapAdmin.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'dotted_map_preview',
                            nonce: dottedMapAdmin.nonce,
                            width: config.width,
                            height: config.height,
                            grid: config.grid,
                            shape: config.shape,
                            color: config.color,
                            backgroundColor: config.backgroundColor,
                            radius: config.radius,
                            countries: config.countries ? config.countries.join(', ') : ''
                        },
                        success: function(previewResponse) {
                            if (previewResponse.success) {
                                $container.html(previewResponse.data.svg);
                            } else {
                                $container.html('<p>Preview unavailable</p>');
                            }
                        },
                        error: function() {
                            $container.html('<p>Preview unavailable</p>');
                        },
                        complete: function() {
                            $container.removeClass('dotted-map-loading');
                        }
                    });
                } else {
                    $container.html('<p>Preview unavailable</p>');
                    $container.removeClass('dotted-map-loading');
                }
            },
            error: function() {
                $container.html('<p>Preview unavailable</p>');
                $container.removeClass('dotted-map-loading');
            }
        });
    }
    
    // Store original button value
    $('#save_map').data('original-value', $('#save_map').val());
    
    // Tooltips
    $('.dotted-map-tooltip').hover(
        function() {
            var tooltip = $(this).attr('data-tooltip');
            if (tooltip) {
                $(this).attr('title', tooltip);
            }
        }
    );
    
    // Handle escape key
    $(document).on('keydown', function(e) {
        if (e.keyCode === 27) { // Escape key
            $('.dotted-map-notice').fadeOut(300, function() {
                $(this).remove();
            });
        }
    });
});