<?php
/**
 * Frontend functionality for Dotted Map WordPress plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP_Frontend {
    
    /**
     * Database instance
     */
    private $database;
    
    /**
     * Whether a shortcode rendered on this page, so its assets are enqueued
     */
    private $shortcode_rendered = false;

    /**
     * Counter for unique element ids when a page shows several maps
     */
    private static $instance_count = 0;

    /**
     * Constructor
     */
    public function __construct() {
        $this->database = new Dotted_Map_WP_Database();
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
        // Before wp_print_footer_scripts (priority 20), for shortcodes outside the post content
        add_action('wp_footer', array($this, 'enqueue_rendered_assets'), 5);
        add_shortcode('dotted-map', array($this, 'render_shortcode'));
        add_action('wp_ajax_dotted_map_render', array($this, 'ajax_render_map'));
        add_action('wp_ajax_nopriv_dotted_map_render', array($this, 'ajax_render_map'));
    }
    
    /**
     * Enqueue frontend scripts and styles in the head when the post uses the shortcode
     */
    public function enqueue_frontend_scripts() {
        if ($this->has_shortcode()) {
            $this->enqueue_assets();
        }
    }

    /**
     * Enqueue the assets in the footer when a shortcode rendered outside the
     * post content (a widget, a template, do_shortcode in a theme)
     */
    public function enqueue_rendered_assets() {
        if ($this->shortcode_rendered) {
            $this->enqueue_assets();
        }
    }

    /**
     * Enqueue frontend scripts and styles (once)
     */
    private function enqueue_assets() {
        if (wp_script_is('dotted-map-frontend', 'enqueued')) {
            return;
        }

        wp_enqueue_style(
            'dotted-map-frontend',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            DOTTED_MAP_WP_VERSION
        );

        wp_enqueue_script(
            'dotted-map-frontend',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/js/frontend.js',
            array('jquery'),
            DOTTED_MAP_WP_VERSION,
            true
        );

        wp_localize_script('dotted-map-frontend', 'dottedMapFrontend', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('dotted_map_frontend_nonce'),
            'strings' => array(
                'error' => __('Map unavailable', 'dotted-map-wordpress'),
                'close' => __('Close', 'dotted-map-wordpress'),
                'reset' => __('Reset view', 'dotted-map-wordpress')
            )
        ));
    }
    
    /**
     * Check if shortcode is used on current page
     */
    private function has_shortcode() {
        global $post;
        return is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'dotted-map');
    }
    
    /**
     * Render shortcode
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(array(
            'id' => '',
            'width' => '',
            'height' => '',
            'class' => '',
            'cache' => 'true'
        ), $atts);
        
        if (empty($atts['id'])) {
            return '<p>' . __('Error: Map ID is required', 'dotted-map-wordpress') . '</p>';
        }
        
        $map_id = intval($atts['id']);
        $map = $this->database->get_map($map_id);
        
        if (!$map) {
            return '<p>' . __('Error: Map not found', 'dotted-map-wordpress') . '</p>';
        }
        
        // cache is still accepted, for shortcodes written before: the saved SVG
        // is served whatever it says
        $svg = $this->get_map_svg($map, $status);

        // Width and height override the display size; the SVG's viewBox keeps the map's shape
        $svg = $this->resize_svg($svg, intval($atts['width']), intval($atts['height']));

        $this->shortcode_rendered = true;

        return $this->wrap_svg($svg, $map, $atts, $status);
    }
    
    /**
     * The map's SVG: the one the admin's browser rendered and the plugin saved
     * with the map. Nothing renders here, so serving a map starts no process.
     * $status is set to 'ok', or 'failed' (the "Map unavailable" placeholder) for
     * a map saved before the SVG was stored, until an admin screen renders it.
     * Such a map's last server render, if still in the transient cache, is
     * sanitised and saved with the map on its first view instead.
     */
    private function get_map_svg($map, &$status = null) {
        $status = 'ok';

        $svg = isset($map['svg']) && is_string($map['svg']) ? $map['svg'] : '';
        if ($svg !== '') {
            return $svg;
        }

        $cached = get_transient(self::cache_key($map));
        $svg = is_string($cached) ? Dotted_Map_WP_Svg::sanitize($cached) : '';
        if ($svg !== '') {
            if (!empty($map['id']) && method_exists($this->database, 'save_svg')) {
                $this->database->save_svg(intval($map['id']), $svg);
            }
            return $svg;
        }

        $status = 'failed';
        $this->log_render_error(sprintf('map %d has no saved SVG yet: open Dotted Maps in the admin to render it', intval($map['id'] ?? 0)));
        return $this->generate_svg_placeholder($map['config'], $map['pins'], __('Map unavailable', 'dotted-map-wordpress'));
    }

    /**
     * Set the root <svg>'s width and/or height attributes, for each one that is a
     * positive number of pixels; 0 keeps the SVG's own
     */
    private function resize_svg($svg, $width, $height) {
        foreach (array('width' => $width, 'height' => $height) as $attribute => $value) {
            if ($value <= 0) {
                continue;
            }
            $svg = preg_replace_callback('/^(\s*<svg\b)([^>]*)>/', function ($match) use ($attribute, $value) {
                $attributes = preg_replace('/\s' . $attribute . '="[^"]*"/', '', $match[2]);
                return $match[1] . ' ' . $attribute . '="' . intval($value) . '"' . $attributes . '>';
            }, $svg, 1);
        }
        return $svg;
    }

    /**
     * Transient key of a map's SVG as rendered on the server before the SVG was
     * saved with the map. Starts with dotted_map_{id}_ so
     * Dotted_Map_WP_Database::delete_cached_svgs() clears one map's entries.
     * Only read, to keep a map showing until it is rendered again (get_map_svg).
     */
    public static function cache_key($map) {
        return 'dotted_map_' . intval($map['id']) . '_v2_' . md5(serialize($map['config']) . serialize($map['pins']));
    }

    /**
     * SVG for a map's card on the All Maps page: the saved SVG, or '' when the
     * map has none yet (admin.js then renders it in the browser and saves it)
     */
    public function get_map_preview_svg($map) {
        $svg = $this->get_map_svg($map, $status);
        return $status === 'ok' ? $svg : '';
    }

    /**
     * Delete a map's cached server-rendered SVGs: the exact key for its config
     * (which also covers a persistent object cache), then every dotted_map_{id}_* row.
     */
    public function clear_map_cache($map) {
        delete_transient(self::cache_key($map));
        Dotted_Map_WP_Database::delete_cached_svgs(intval($map['id']));
    }

    /**
     * Log why a map could not be shown, when WP_DEBUG is on
     */
    private function log_render_error($message) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Dotted Map: ' . $message);
        }
    }
    
    /**
     * Placeholder SVG shown in place of a map, at the map's size
     */
    private function generate_svg_placeholder($config, $pins, $message = null) {
        // Maps saved before input was validated can hold anything, and this SVG goes onto public pages
        $width = intval($config['width'] ?? 0);
        $height = intval($config['height'] ?? 0);
        $bg_color = isset($config['backgroundColor']) && preg_match('/^#[0-9a-fA-F]{6}\z/', $config['backgroundColor'])
            ? $config['backgroundColor']
            : '#ffffff';
        
        $svg = "<svg width=\"{$width}\" height=\"{$height}\" xmlns=\"http://www.w3.org/2000/svg\">";
        $svg .= "<rect width=\"{$width}\" height=\"{$height}\" fill=\"{$bg_color}\"/>";
        $svg .= "<text x=\"50%\" y=\"50%\" text-anchor=\"middle\" dy=\".3em\" font-size=\"16\" fill=\"#666\">";
        $svg .= $message === null ? __('Loading map...', 'dotted-map-wordpress') : $message;
        $svg .= "</text>";
        $svg .= "</svg>";
        
        return $svg;
    }
    
    /**
     * Wrap SVG in container. A failed or pending render sits in a status live
     * region, and pending tells frontend.js to fetch the map once it is rendered.
     */
    private function wrap_svg($svg, $map, $atts, $status = 'ok') {
        $class = !empty($atts['class']) ? ' ' . esc_attr($atts['class']) : '';
        $map_id = intval($map['id']);
        $extra = '';
        if ($status !== 'ok') {
            $extra .= ' role="status"';
        }
        if ($status === 'pending') {
            $extra .= ' data-pending="true"';
        }
        
        $html = "<div class=\"dotted-map-container{$class}\" data-map-id=\"{$map_id}\"{$extra}>";
        $html .= $this->label_svg($svg, $map, $status);
        $html .= "</div>";
        
        return $html;
    }

    /**
     * Give the map SVG an accessible name and description from the map's name and
     * description: role, aria-label, <title> and <desc>. Done when the page is
     * built, not in the cached SVG, so renaming a map needs no new render.
     * A map with linked pins is a group, as role="img" would hide its links.
     */
    private function label_svg($svg, $map, $status = 'ok') {
        $name = trim((string) ($map['name'] ?? ''));
        if ($name === '') {
            $name = __('Map', 'dotted-map-wordpress');
        }
        $description = trim((string) ($map['description'] ?? ''));

        $label = $name;
        if ($status === 'failed') {
            $label = sprintf(__('%s: Map unavailable', 'dotted-map-wordpress'), $name);
        } elseif ($status === 'pending') {
            $label = sprintf(__('%s: Loading map...', 'dotted-map-wordpress'), $name);
        }

        $role = $status === 'ok' && preg_match('/<a\b[^>]*\bclass="dotted-map-pin"/', $svg) ? 'group' : 'img';
        $attributes = ' role="' . $role . '" aria-label="' . esc_attr($label) . '"';
        $children = '<title>' . esc_html($label) . '</title>';
        if ($description !== '' && $status === 'ok') {
            self::$instance_count++;
            // uniqid(): a map fetched by AJAX joins a page whose counter it cannot see
            $desc_id = 'dotted-map-' . intval($map['id']) . '-desc-' . self::$instance_count . '-' . uniqid();
            $attributes .= ' aria-describedby="' . $desc_id . '"';
            $children .= '<desc id="' . $desc_id . '">' . esc_html($description) . '</desc>';
        }

        $labelled = preg_replace_callback('/^(\s*<svg\b[^>]*?)(\/?)>/', function ($match) use ($attributes, $children) {
            return $match[1] . $attributes . '>' . $children . ($match[2] === '/' ? '</svg>' : '');
        }, $svg, 1);

        return $labelled === null ? $svg : $labelled;
    }
    
    /**
     * AJAX: Render map. Public (nopriv) for window.DottedMapWordPress.reloadMap in
     * frontend.js; the shortcode itself prints the SVG inline and does not need it.
     */
    public function ajax_render_map() {
        $nonce = isset($_POST['nonce']) ? (string) $_POST['nonce'] : '';
        if (!wp_verify_nonce($nonce, 'dotted_map_frontend_nonce')) {
            wp_die(__('Security check failed', 'dotted-map-wordpress'));
        }
        
        $map_id = isset($_POST['map_id']) ? intval($_POST['map_id']) : 0;
        $map = $map_id > 0 ? $this->database->get_map($map_id) : null;
        
        if (!$map) {
            wp_send_json_error(__('Map not found', 'dotted-map-wordpress'));
            return;
        }
        
        // The saved SVG: this public endpoint renders nothing
        $svg = $this->get_map_svg($map, $status);

        // pending is always false now; frontend.js still reads it
        wp_send_json_success(array(
            'svg' => $this->label_svg($svg, $map, $status),
            'status' => $status,
            'pending' => $status === 'pending'
        ));
    }
    
    /**
     * Country codes a map can be filtered by: ISO 3166 alpha-2 code => the
     * dotted-world-map id (alpha-3). generate-map.js reads the same file.
     */
    public function get_available_countries() {
        static $countries = null;
        if ($countries === null) {
            $json = file_get_contents(DOTTED_MAP_WP_PLUGIN_DIR . 'assets/js/country-codes.json');
            $countries = $json === false ? array() : (array) json_decode($json, true);
        }
        return $countries;
    }
    
    /**
     * Validate one config value. Returns the error message, or '' when valid.
     * The Settings page uses the same rules for the default values.
     */
    public static function validate_config_value($key, $value) {
        switch ($key) {
            case 'width':
                $valid = is_numeric($value) && $value >= 100 && $value <= 2000;
                return $valid ? '' : __('Width must be between 100 and 2000 pixels', 'dotted-map-wordpress');
            case 'height':
                $valid = is_numeric($value) && $value >= 100 && $value <= 2000;
                return $valid ? '' : __('Height must be between 100 and 2000 pixels', 'dotted-map-wordpress');
            case 'grid':
                return in_array($value, array('vertical', 'diagonal'), true) ? '' : __('Grid must be either "vertical" or "diagonal"', 'dotted-map-wordpress');
            case 'shape':
                return in_array($value, array('circle', 'hexagon'), true) ? '' : __('Shape must be either "circle" or "hexagon"', 'dotted-map-wordpress');
            case 'color':
                $valid = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value);
                return $valid ? '' : __('Color must be a valid hex color code', 'dotted-map-wordpress');
            case 'backgroundColor':
                $valid = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value);
                return $valid ? '' : __('Background color must be a valid hex color code', 'dotted-map-wordpress');
            case 'radius':
                $valid = is_numeric($value) && $value >= 0.1 && $value <= 10;
                return $valid ? '' : __('Radius must be between 0.1 and 10', 'dotted-map-wordpress');
        }
        return '';
    }
    
    /**
     * Validate configuration
     */
    public function validate_config($config) {
        $errors = array();
        
        // Validate required fields, colours and radius
        foreach (array('width', 'height', 'grid', 'shape', 'color', 'backgroundColor', 'radius') as $key) {
            $error = self::validate_config_value($key, isset($config[$key]) ? $config[$key] : null);
            if ($error !== '') {
                $errors[] = $error;
            }
        }
        
        // Validate countries: alpha-2 codes, or the library's own ids, which maps saved before took
        if (isset($config['countries']) && is_array($config['countries'])) {
            $available_countries = $this->get_available_countries();
            foreach ($config['countries'] as $country) {
                $code = is_string($country) ? strtoupper(trim($country)) : '';
                if (!isset($available_countries[$code]) && !in_array($code, $available_countries, true)) {
                    $errors[] = sprintf(__('Country code "%s" is not supported', 'dotted-map-wordpress'), $country);
                }
            }
        }
        
        return $errors;
    }
}