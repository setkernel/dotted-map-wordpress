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
    
    // Pins: add a row from the template, remove a row
    $('#add-pin').on('click', function() {
        var template = document.getElementById('dotted-map-pin-template');
        if (!template) {
            return;
        }
        var $row = $(template.content.cloneNode(true)).find('tr');
        $('#dotted-map-pins-rows').append($row);
        $row.find('.pin-lat').trigger('focus');
    });

    $('#dotted-map-form').on('click', '.remove-pin', function() {
        $(this).closest('tr').remove();
        $('#add-pin').trigger('focus');
        schedulePreview();
    });

    // The pins in the form, as the JSON array the server reads
    function collectPins() {
        return JSON.stringify(formPins());
    }

    function formPins() {
        var pins = [];
        $('#dotted-map-pins-rows .dotted-map-pin-row').each(function() {
            var $row = $(this);
            pins.push({
                lat: $row.find('.pin-lat').val(),
                lng: $row.find('.pin-lng').val(),
                label: $row.find('.pin-label').val(),
                url: $row.find('.pin-url').val(),
                color: $row.find('.pin-color').val()
            });
        });
        return pins;
    }

    // The map in the form, in the shape the server saves it
    // (Dotted_Map_WP_Admin::config_from_request and pins_from_request)
    function formConfig() {
        var countries = $('#map_countries').val().split(',').map(function(code) {
            return code.trim().toUpperCase();
        }).filter(function(code) {
            return code !== '';
        });
        return {
            width: parseInt($('#map_width').val(), 10),
            height: parseInt($('#map_height').val(), 10),
            grid: $('#map_grid').val(),
            shape: $('#map_shape').val(),
            color: $('#map_color').val(),
            backgroundColor: $('#map_background_color').val(),
            radius: parseFloat($('#map_radius').val()),
            countries: countries.length ? countries : null,
            region: null
        };
    }

    function savedPins() {
        return formPins().map(function(pin) {
            return {
                lat: parseFloat(pin.lat),
                lng: parseFloat(pin.lng),
                svgOptions: { color: pin.color.trim() || '#d63638' },
                data: { label: pin.label.trim(), url: pin.url.trim() }
            };
        });
    }

    // Render a map in this browser with the bundled renderer
    // (assets/js/dotted-map-render.min.js): the SVG, or throws why it could not
    function renderSvg(config, pins) {
        if (!window.DottedMapRenderer) {
            throw new Error(dottedMapAdmin.strings.error);
        }
        return window.DottedMapRenderer.renderMap(config, pins);
    }

    function renderError(error) {
        return dottedMapAdmin.strings.render_failed + ' ' + (error && error.message ? error.message : dottedMapAdmin.strings.error);
    }

    // Auto-preview when settings change
    var previewTimeout;
    function schedulePreview() {
        clearTimeout(previewTimeout);
        previewTimeout = setTimeout(function() {
            if ($('#map-preview svg').length > 0) {
                previewMap();
            }
        }, 500);
    }

    $('#dotted-map-form').on('change input', 'input, select', schedulePreview);
    
    // Save map function
    function saveMap() {
        var $form = $('#dotted-map-form');
        var $submitButton = $('#save_map');
        
        // Validate form
        if (!validateForm()) {
            return;
        }
        
        // Draw the map here: the server saves this SVG and serves it, rendering nothing
        var svg;
        try {
            svg = renderSvg(formConfig(), savedPins());
        } catch (error) {
            showNotice(renderError(error), 'error');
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
            countries: $('#map_countries').val(),
            pins: collectPins(),
            svg: svg
        };

        // Send AJAX request
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    showNotice(dottedMapAdmin.strings.success, 'success');
                    showPreview(svg);
                    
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
                $submitButton.prop('disabled', false).val($submitButton.data('original-value') || dottedMapAdmin.strings.save_map);
            }
        });
    }
    
    // Preview map function: drawn in this browser, nothing is sent
    function previewMap() {
        var svg;
        try {
            svg = renderSvg(formConfig(), savedPins());
        } catch (error) {
            $('#map-preview').empty().append($('<p class="error" role="alert">').text(renderError(error)));
            return;
        }
        showPreview(svg);
    }

    function showPreview(svg) {
        var $previewContainer = $('#map-preview');
        $previewContainer.html(svg);
        $previewContainer.find('svg').first().attr({ role: 'img', 'aria-label': dottedMapAdmin.strings.preview });
    }

    // The edit form shows its map from the start
    if ($('#dotted-map-form').length > 0) {
        previewMap();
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
                    showNotice(dottedMapAdmin.strings.deleted, 'success');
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
        $('.dotted-map-form-error').each(function() {
            var $field = $(this);
            $field.removeClass('dotted-map-form-error').removeAttr('aria-invalid');
            var describedBy = ($field.attr('aria-describedby') || '').split(' ').filter(function(id) {
                return id && id.indexOf('dotted-map-error-') !== 0;
            }).join(' ');
            if (describedBy) {
                $field.attr('aria-describedby', describedBy);
            } else {
                $field.removeAttr('aria-describedby');
            }
        });
        $('.dotted-map-error-message').remove();
        
        // Validate required fields
        var requiredFields = ['map_name', 'map_width', 'map_height'];
        requiredFields.forEach(function(fieldName) {
            var $field = $('#' + fieldName);
            if (!$field.val().trim()) {
                addFieldError($field, dottedMapAdmin.strings.required);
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
                addFieldError($field, dottedMapAdmin.strings.out_of_range
                    .replace('%1$s', constraints.min)
                    .replace('%2$s', constraints.max));
                isValid = false;
            }
        });
        
        // Validate color fields
        var colorFields = ['map_color', 'map_background_color'];
        colorFields.forEach(function(fieldName) {
            var $field = $('#' + fieldName);
            var value = $field.val();
            if (!/^#[0-9A-Fa-f]{6}$/.test(value)) {
                addFieldError($field, dottedMapAdmin.strings.invalid_color);
                isValid = false;
            }
        });
        
        // Validate pins (the server checks them again)
        $('#dotted-map-pins-rows .dotted-map-pin-row').each(function() {
            var $row = $(this);
            var checks = [
                ['.pin-lat', -90, 90, dottedMapAdmin.strings.invalid_latitude],
                ['.pin-lng', -180, 180, dottedMapAdmin.strings.invalid_longitude]
            ];
            checks.forEach(function(check) {
                var $field = $row.find(check[0]);
                var value = $field.val().trim();
                var number = Number(value);
                if (value === '' || !isFinite(number) || number < check[1] || number > check[2]) {
                    addFieldError($field, check[3]);
                    isValid = false;
                }
            });

            var $url = $row.find('.pin-url');
            var url = $url.val().trim();
            if (url && !isHttpUrl(url)) {
                addFieldError($url, dottedMapAdmin.strings.invalid_url);
                isValid = false;
            } else if (url && !$row.find('.pin-label').val().trim()) {
                addFieldError($row.find('.pin-label'), dottedMapAdmin.strings.pin_label_required);
                isValid = false;
            }

            var $color = $row.find('.pin-color');
            if ($color.val().trim() && !/^#[0-9A-Fa-f]{6}$/.test($color.val().trim())) {
                addFieldError($color, dottedMapAdmin.strings.invalid_color);
                isValid = false;
            }
        });

        // Move focus to the first field to fix
        $('.dotted-map-form-error').first().trigger('focus');

        return isValid;
    }
    
    function isHttpUrl(value) {
        try {
            var url = new URL(value);
            return (url.protocol === 'http:' || url.protocol === 'https:') && url.hostname !== '';
        } catch (e) {
            return false;
        }
    }

    // Add field error: the message is linked to the field, which is marked invalid
    var errorCount = 0;
    function addFieldError($field, message) {
        var id = 'dotted-map-error-' + (++errorCount);
        var describedBy = $field.attr('aria-describedby');
        $field.addClass('dotted-map-form-error')
            .attr('aria-invalid', 'true')
            .attr('aria-describedby', describedBy ? describedBy + ' ' + id : id);
        $field.after($('<span class="dotted-map-error-message">').attr('id', id).text(message));
    }
    
    // Show notice in a live region that is on the page before it changes, so screen
    // readers announce it: politely, or at once (role="alert") for errors
    function showNotice(message, type) {
        var $region = $('#dotted-map-notices');
        if ($region.length === 0) {
            $region = $('<div id="dotted-map-notices" role="status" aria-live="polite">');
            $('.wrap > h1').first().after($region);
        }
        var $notice = $('<div class="dotted-map-notice">')
            .addClass(type)
            .text(message);
        if (type === 'error') {
            $notice.attr('role', 'alert');
        }
        $region.append($notice);
        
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
    
    // Load map preview: one request per card, for the saved SVG. A map saved before
    // the SVG was saved with it comes as config and pins: draw it here and save it
    function loadMapPreview(mapId, $container) {
        $container.addClass('dotted-map-loading');

        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'dotted_map_card_preview',
                nonce: dottedMapAdmin.nonce,
                map_id: mapId
            },
            success: function(response) {
                if (response.success && response.data && response.data.svg) {
                    $container.html(response.data.svg);
                } else if (response.success && response.data && response.data.config) {
                    try {
                        var svg = renderSvg(response.data.config, response.data.pins || []);
                        $container.html(svg);
                        storeSvg(mapId, svg);
                    } catch (error) {
                        $container.html($('<p>').text(renderError(error)));
                    }
                } else {
                    $container.html($('<p>').text(dottedMapAdmin.strings.preview_unavailable));
                }
            },
            error: function() {
                $container.html($('<p>').text(dottedMapAdmin.strings.preview_unavailable));
            },
            complete: function() {
                $container.removeClass('dotted-map-loading');
            }
        });
    }

    // Save the SVG drawn for a map that had none, so the site can show it
    function storeSvg(mapId, svg) {
        $.ajax({
            url: dottedMapAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'dotted_map_store_svg',
                nonce: dottedMapAdmin.nonce,
                map_id: mapId,
                svg: svg
            },
            success: function(response) {
                if (!response.success) {
                    showNotice(response.data || dottedMapAdmin.strings.error, 'error');
                }
            },
            error: function() {
                showNotice(dottedMapAdmin.strings.error, 'error');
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