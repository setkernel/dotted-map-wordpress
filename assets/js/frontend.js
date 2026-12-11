jQuery(document).ready(function($) {
    'use strict';
    
    // Set before initializeMaps() runs below
    var strings = $.extend({
        error: 'Map unavailable',
        close: 'Close',
        reset: 'Reset view'
    }, (window.dottedMapFrontend && dottedMapFrontend.strings) || {});

    // A map another request was still rendering is fetched again, a few times
    var PENDING_RETRY_DELAY = 3000;
    var PENDING_RETRIES = 5;

    // Initialize maps
    initializeMaps();
    
    // Handle dynamic content loading
    $(document).on('content-updated', function() {
        initializeMaps();
    });
    
    function initializeMaps() {
        $('.dotted-map-container').each(function() {
            var $container = $(this);
            var mapId = $container.data('map-id');
            
            if (mapId && !$container.hasClass('initialized')) {
                $container.addClass('initialized');
                loadMap(mapId, $container);
            }
        });
    }
    
    function loadMap(mapId, $container) {
        // Check if map already has SVG content
        if ($container.find('svg').length > 0 && $container.attr('data-pending') !== 'true') {
            processMapInteractivity($container);
            return;
        }
        if ($container.attr('data-pending') === 'true') {
            schedulePendingRetry(mapId, $container);
            return;
        }
        fetchMap(mapId, $container);
    }

    function schedulePendingRetry(mapId, $container) {
        var attempts = $container.data('dotted-map-retries') || 0;
        if (attempts >= PENDING_RETRIES) {
            return;
        }
        $container.data('dotted-map-retries', attempts + 1);
        setTimeout(function() {
            fetchMap(mapId, $container);
        }, PENDING_RETRY_DELAY);
    }

    function fetchMap(mapId, $container) {
        // Show loading state
        $container.addClass('dotted-map-loading').attr('aria-busy', 'true');
        
        // Load map via AJAX
        $.ajax({
            url: dottedMapFrontend.ajax_url,
            type: 'POST',
            data: {
                action: 'dotted_map_render',
                nonce: dottedMapFrontend.nonce,
                map_id: mapId
            },
            success: function(response) {
                if (response.success && response.data && typeof response.data.svg === 'string') {
                    // The server's own SVG: rendered by generate-map.js, labels escaped
                    $container.html(response.data.svg);
                    if (response.data.pending) {
                        $container.attr({ 'data-pending': 'true', role: 'status' });
                        schedulePendingRetry(mapId, $container);
                        return;
                    }
                    $container.removeAttr('data-pending');
                    if (response.data.status === 'failed') {
                        $container.attr('role', 'status');
                    } else {
                        $container.removeAttr('role');
                    }
                    processMapInteractivity($container);
                    $container.addClass('fade-in');
                } else {
                    showError($container, typeof response.data === 'string' && response.data ? response.data : strings.error);
                }
            },
            error: function() {
                showError($container, strings.error);
            },
            complete: function() {
                $container.removeClass('dotted-map-loading').removeAttr('aria-busy');
            }
        });
    }
    
    function processMapInteractivity($container) {
        var $svg = $container.find('svg');
        if ($svg.length === 0) return;
        
        // The server names the map from its name and description; only fill in a
        // name when an SVG arrives without one
        if (!$svg.attr('role')) {
            $svg.attr('role', 'img');
        }
        if (!$svg.attr('aria-label') && !$svg.attr('aria-labelledby')) {
            $svg.attr('aria-label', 'Map');
        }
        
        // Handle pin interactions
        $svg.find('.dotted-map-pin').each(function() {
            var $pin = $(this);
            // attr(), not data(): data() turns JSON-like text into objects
            var tooltip = $pin.attr('data-tooltip');
            var click = $pin.attr('data-click');
            
            if (tooltip) {
                setupTooltip($pin, tooltip);
            }
            
            if (click) {
                setupClickHandler($pin, $container, click);
            }
        });
        
        // Handle zoom and pan if enabled
        if ($container.data('zoom-enabled')) {
            setupZoomPan($container);
        }
        
        // Handle responsive behavior
        if ($container.hasClass('responsive')) {
            setupResponsive($container);
        }
        
        // Trigger custom event
        $container.trigger('dotted-map-loaded', [$svg]);
    }
    
    // The tooltip shows the pin's label as text, on hover and on keyboard focus
    function setupTooltip($pin, tooltipText) {
        var $tooltip = $('<div class="dotted-map-tooltip" role="tooltip">').text(String(tooltipText));
        $('body').append($tooltip);
        
        function showAt(left, top) {
            $tooltip.css({
                left: left - ($tooltip.outerWidth() / 2),
                top: top - $tooltip.outerHeight() - 10
            }).addClass('show');
        }
        
        function showOverPin() {
            var rect = $pin[0].getBoundingClientRect();
            showAt(rect.left + window.pageXOffset + rect.width / 2, rect.top + window.pageYOffset);
        }

        $pin.on('mouseenter focus', showOverPin);

        $pin.on('mouseleave blur', function() {
            $tooltip.removeClass('show');
        });
        
        $pin.on('mousemove', function(e) {
            showAt(e.pageX, e.pageY);
        });
    }
    
    // An absolute http(s) URL, or null: never javascript:, data: or other schemes
    function safeUrl(value) {
        if (typeof value !== 'string' || !value.trim()) {
            return null;
        }
        try {
            var url = new URL(value.trim(), window.location.href);
            return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null;
        } catch (e) {
            return null;
        }
    }

    function parseClickAction(clickAction) {
        if (clickAction && typeof clickAction === 'object') {
            return clickAction;
        }
        try {
            var action = JSON.parse(clickAction);
            return action && typeof action === 'object' ? action : null;
        } catch (e) {
            return null;
        }
    }

    function setupClickHandler($pin, $container, clickAction) {
        var action = parseClickAction(clickAction);
        if (!action) {
            console.error('Invalid click action data:', clickAction);
            return;
        }

        $pin.on('click', function(e) {
            e.preventDefault();
            
            switch (action.type) {
                case 'url':
                    var url = safeUrl(action.url);
                    if (!url) {
                        console.warn('Pin link is not an http(s) URL; not opened');
                        break;
                    }
                    if (action.target === '_blank') {
                        window.open(url, '_blank', 'noopener,noreferrer');
                    } else {
                        window.location.href = url;
                    }
                    break;

                case 'modal':
                    // Shown as text, never as HTML
                    showModal(action.content, $pin);
                    break;

                case 'custom':
                    // No longer calls window[action.function]: the page listens instead, as
                    // $(document).on('dotted-map-pin-action', function (e, action, pin) { ... })
                    $container.trigger('dotted-map-pin-action', [action, $pin[0]]);
                    break;

                default:
                    console.warn('Unknown click action type:', action.type);
            }
        });
        
        // Add keyboard support
        $pin.attr({ tabindex: '0', role: action.type === 'url' ? 'link' : 'button' });
        $pin.on('keydown', function(e) {
            if (e.keyCode === 13 || e.keyCode === 32) { // Enter or Space
                e.preventDefault();
                $pin.trigger('click');
            }
        });
    }
    
    function setupZoomPan($container) {
        var $svg = $container.find('svg');
        var initialTransform = $svg.find('g').attr('transform') || '';
        var scale = 1;
        var translateX = 0;
        var translateY = 0;
        
        // Mouse wheel zoom
        $container.on('wheel', function(e) {
            e.preventDefault();
            
            var delta = e.originalEvent.deltaY;
            var scaleChange = delta > 0 ? 0.9 : 1.1;
            
            scale *= scaleChange;
            scale = Math.max(0.5, Math.min(3, scale)); // Limit scale
            
            updateTransform();
        });
        
        // Click and drag pan
        var isDragging = false;
        var startX, startY;
        
        $container.on('mousedown', function(e) {
            isDragging = true;
            startX = e.pageX - translateX;
            startY = e.pageY - translateY;
            $container.css('cursor', 'grabbing');
        });
        
        $(document).on('mousemove', function(e) {
            if (!isDragging) return;
            
            translateX = e.pageX - startX;
            translateY = e.pageY - startY;
            
            updateTransform();
        });
        
        $(document).on('mouseup', function() {
            isDragging = false;
            $container.css('cursor', '');
        });
        
        function updateTransform() {
            var transform = 'translate(' + translateX + 'px, ' + translateY + 'px) scale(' + scale + ')';
            $svg.find('g').attr('transform', transform);
        }
        
        // Reset button
        var $resetButton = $('<button type="button" class="dotted-map-reset">').text(strings.reset);
        $container.append($resetButton);
        
        $resetButton.on('click', function() {
            scale = 1;
            translateX = 0;
            translateY = 0;
            $svg.find('g').attr('transform', initialTransform);
        });
    }
    
    function setupResponsive($container) {
        var $svg = $container.find('svg');
        var originalWidth = $svg.attr('width');
        var originalHeight = $svg.attr('height');
        var aspectRatio = originalHeight / originalWidth;
        
        function updateSize() {
            var containerWidth = $container.width();
            var newHeight = containerWidth * aspectRatio;
            
            $container.css('padding-bottom', (aspectRatio * 100) + '%');
        }
        
        // Initial size
        updateSize();
        
        // Update on window resize
        $(window).on('resize', debounce(updateSize, 250));
    }
    
    // A dialog with the pin's content as text; it takes focus and gives it back on close
    var modalCount = 0;
    function showModal(content, $opener) {
        var contentId = 'dotted-map-modal-content-' + (++modalCount);
        var $close = $('<button type="button" class="dotted-map-modal-close">')
            .attr('aria-label', strings.close)
            .append($('<span aria-hidden="true">').text('×'));
        var $dialog = $('<div class="dotted-map-modal" role="dialog" aria-modal="true" tabindex="-1">')
            .attr('aria-describedby', contentId)
            .append($('<div class="dotted-map-modal-header">').append($close))
            .append($('<div class="dotted-map-modal-content" tabindex="0">').attr('id', contentId).text(content == null ? '' : String(content)));
        if ($opener && $opener.attr('data-tooltip')) {
            $dialog.attr('aria-label', $opener.attr('data-tooltip'));
        }
        var $modal = $('<div class="dotted-map-modal-overlay">').append($dialog);
        
        $('body').append($modal);
        
        function close() {
            $(document).off('keydown.dottedMapModal');
            $modal.fadeOut(300, function() {
                $modal.remove();
            });
            if ($opener && $opener.length) {
                $opener.trigger('focus');
            }
        }
        
        // Close modal handlers
        $close.on('click', close);

        $modal.on('click', function(e) {
            if (e.target === this) {
                close();
            }
        });
        
        // Escape closes; Tab moves between the close button and the (scrollable) content
        var $content = $dialog.find('.dotted-map-modal-content');
        $(document).on('keydown.dottedMapModal', function(e) {
            if (e.keyCode === 27) { // Escape
                close();
            } else if (e.keyCode === 9) { // Tab
                e.preventDefault();
                ($close.is(document.activeElement) ? $content : $close).trigger('focus');
            }
        });
        
        $modal.fadeIn(300);
        $close.trigger('focus');
    }
    
    // The message is text, announced at once
    function showError($container, message) {
        $container.removeAttr('role').empty().append(
            $('<div class="dotted-map-error" role="alert">').text(String(message))
        );
    }
    
    function debounce(func, wait) {
        var timeout;
        return function() {
            var context = this;
            var args = arguments;
            clearTimeout(timeout);
            timeout = setTimeout(function() {
                func.apply(context, args);
            }, wait);
        };
    }
    
    // Public API
    window.DottedMapWordPress = {
        reloadMap: function(mapId) {
            var $container = $('.dotted-map-container[data-map-id="' + mapId + '"]');
            if ($container.length > 0) {
                $container.removeClass('initialized');
                loadMap(mapId, $container);
            }
        },
        
        reloadAllMaps: function() {
            $('.dotted-map-container').removeClass('initialized');
            initializeMaps();
        },
        
        getMap: function(mapId) {
            return $('.dotted-map-container[data-map-id="' + mapId + '"]');
        }
    };
    
    // Handle lazy loading
    if ('IntersectionObserver' in window) {
        var lazyMapObserver = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    var $container = $(entry.target);
                    var mapId = $container.data('map-id');
                    
                    if (mapId && !$container.hasClass('initialized')) {
                        $container.addClass('initialized');
                        loadMap(mapId, $container);
                        lazyMapObserver.unobserve(entry.target);
                    }
                }
            });
        });
        
        $('.dotted-map-container[data-lazy="true"]').each(function() {
            lazyMapObserver.observe(this);
        });
    }
});

// CSS for modal (injected via JavaScript)
if (!document.getElementById('dotted-map-modal-styles')) {
    var modalStyles = `
        .dotted-map-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .dotted-map-modal {
            background: white;
            border-radius: 8px;
            max-width: 90%;
            max-height: 90%;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        
        .dotted-map-modal-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
        }
        
        .dotted-map-modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #666;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .dotted-map-modal-close:hover {
            color: #333;
        }
        
        .dotted-map-modal-content {
            padding: 20px;
            max-height: 70vh;
            overflow-y: auto;
        }
        
        .dotted-map-reset {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(255, 255, 255, 0.9);
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 5px 10px;
            cursor: pointer;
            font-size: 12px;
            z-index: 100;
        }
        
        .dotted-map-reset:hover {
            background: rgba(255, 255, 255, 1);
        }
    `;
    
    var styleElement = document.createElement('style');
    styleElement.id = 'dotted-map-modal-styles';
    styleElement.textContent = modalStyles;
    document.head.appendChild(styleElement);
}