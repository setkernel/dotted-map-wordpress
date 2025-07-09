jQuery(document).ready(function($) {
    'use strict';
    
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
        if ($container.find('svg').length > 0) {
            processMapInteractivity($container);
            return;
        }
        
        // Show loading state
        $container.addClass('dotted-map-loading');
        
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
                if (response.success) {
                    $container.html(response.data.svg);
                    processMapInteractivity($container);
                    $container.addClass('fade-in');
                } else {
                    showError($container, response.data || 'Failed to load map');
                }
            },
            error: function() {
                showError($container, 'Failed to load map');
            },
            complete: function() {
                $container.removeClass('dotted-map-loading');
            }
        });
    }
    
    function processMapInteractivity($container) {
        var $svg = $container.find('svg');
        if ($svg.length === 0) return;
        
        // Add accessibility attributes
        $svg.attr('role', 'img');
        $svg.attr('aria-label', 'Interactive dotted map');
        
        // Handle pin interactions
        $svg.find('.dotted-map-pin').each(function() {
            var $pin = $(this);
            var pinData = $pin.data();
            
            if (pinData.tooltip) {
                setupTooltip($pin, pinData.tooltip);
            }
            
            if (pinData.click) {
                setupClickHandler($pin, pinData.click);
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
    
    function setupTooltip($pin, tooltipText) {
        var $tooltip = $('<div class="dotted-map-tooltip">' + tooltipText + '</div>');
        $('body').append($tooltip);
        
        $pin.on('mouseenter', function(e) {
            var pinOffset = $pin.offset();
            var pinWidth = $pin.width();
            var pinHeight = $pin.height();
            
            $tooltip.css({
                left: pinOffset.left + (pinWidth / 2) - ($tooltip.width() / 2),
                top: pinOffset.top - $tooltip.height() - 10
            }).addClass('show');
        });
        
        $pin.on('mouseleave', function() {
            $tooltip.removeClass('show');
        });
        
        $pin.on('mousemove', function(e) {
            $tooltip.css({
                left: e.pageX - ($tooltip.width() / 2),
                top: e.pageY - $tooltip.height() - 10
            });
        });
    }
    
    function setupClickHandler($pin, clickAction) {
        $pin.on('click', function(e) {
            e.preventDefault();
            
            // Parse click action
            try {
                var action = JSON.parse(clickAction);
                
                switch (action.type) {
                    case 'url':
                        if (action.target === '_blank') {
                            window.open(action.url, '_blank');
                        } else {
                            window.location.href = action.url;
                        }
                        break;
                        
                    case 'modal':
                        showModal(action.content);
                        break;
                        
                    case 'custom':
                        if (typeof window[action.function] === 'function') {
                            window[action.function](action.data);
                        }
                        break;
                        
                    default:
                        console.warn('Unknown click action type:', action.type);
                }
            } catch (e) {
                console.error('Invalid click action data:', clickAction);
            }
        });
        
        // Add keyboard support
        $pin.attr('tabindex', '0');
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
        var $resetButton = $('<button class="dotted-map-reset">Reset View</button>');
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
    
    function showModal(content) {
        var $modal = $('<div class="dotted-map-modal-overlay">' +
            '<div class="dotted-map-modal">' +
            '<div class="dotted-map-modal-header">' +
            '<button class="dotted-map-modal-close">&times;</button>' +
            '</div>' +
            '<div class="dotted-map-modal-content">' + content + '</div>' +
            '</div>' +
            '</div>');
        
        $('body').append($modal);
        
        // Close modal handlers
        $modal.find('.dotted-map-modal-close').on('click', function() {
            $modal.fadeOut(300, function() {
                $modal.remove();
            });
        });
        
        $modal.on('click', function(e) {
            if (e.target === this) {
                $modal.fadeOut(300, function() {
                    $modal.remove();
                });
            }
        });
        
        // Keyboard support
        $(document).on('keydown.modal', function(e) {
            if (e.keyCode === 27) { // Escape
                $modal.find('.dotted-map-modal-close').trigger('click');
                $(document).off('keydown.modal');
            }
        });
        
        $modal.fadeIn(300);
    }
    
    function showError($container, message) {
        $container.html('<div class="dotted-map-error">' + message + '</div>');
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