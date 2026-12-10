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
        add_shortcode('dotted-map', array($this, 'render_shortcode'));
        add_action('wp_ajax_dotted_map_render', array($this, 'ajax_render_map'));
        add_action('wp_ajax_nopriv_dotted_map_render', array($this, 'ajax_render_map'));
    }
    
    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_frontend_scripts() {
        // Only enqueue if shortcode is used on the page
        if ($this->has_shortcode()) {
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
                'nonce' => wp_create_nonce('dotted_map_frontend_nonce')
            ));
        }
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
        
        // Override dimensions if provided
        if (!empty($atts['width'])) {
            $map['config']['width'] = intval($atts['width']);
        }
        if (!empty($atts['height'])) {
            $map['config']['height'] = intval($atts['height']);
        }
        
        $use_cache = $atts['cache'] === 'true' && get_option('dotted_map_wp_enable_cache', true);
        $svg = $this->get_map_svg($map, $use_cache);
        
        return $this->wrap_svg($svg, $map, $atts);
    }
    
    /**
     * Get the map SVG, from the transient cache when $use_cache is true
     */
    private function get_map_svg($map, $use_cache) {
        $cache_key = self::cache_key($map);
        
        if ($use_cache) {
            $cached_svg = get_transient($cache_key);
            if ($cached_svg !== false) {
                return $cached_svg;
            }
        }
        
        $svg = $this->generate_map_svg($map['config'], $map['pins']);
        
        if ($use_cache) {
            $cache_duration = get_option('dotted_map_wp_cache_duration', 3600);
            set_transient($cache_key, $svg, $cache_duration);
        }
        
        return $svg;
    }
    
    /**
     * Transient key for a map's rendered SVG. Starts with dotted_map_{id}_ so
     * Dotted_Map_WP_Database::delete_cached_svgs() can clear one map's entries.
     */
    public static function cache_key($map) {
        return 'dotted_map_' . intval($map['id']) . '_' . md5(serialize($map['config']) . serialize($map['pins']));
    }
    
    /**
     * Config and pins of the small preview on the All Maps page
     */
    private static function preview_map($map) {
        $map['config']['width'] = 200;
        $map['config']['height'] = 120;
        $map['pins'] = array();
        return $map;
    }
    
    /**
     * SVG for a map's card on the All Maps page. Always served from the
     * transient cache, so opening the page again starts no render.
     */
    public function get_map_preview_svg($map) {
        return $this->get_map_svg(self::preview_map($map), true);
    }
    
    /**
     * Delete a map's cached SVGs: the exact keys for its config (which also
     * covers a persistent object cache), then every dotted_map_{id}_* row.
     */
    public function clear_map_cache($map) {
        delete_transient(self::cache_key($map));
        delete_transient(self::cache_key(self::preview_map($map)));
        Dotted_Map_WP_Database::delete_cached_svgs(intval($map['id']));
    }
    
    /**
     * Generate map SVG using dotted-map-next library
     */
    public function generate_map_svg($config, $pins = array()) {
        // Path to the dotted-map-next library
        $lib_path = DOTTED_MAP_WP_PLUGIN_DIR . 'vendor/dotted-map-next/';
        
        // Check if we have Node.js available for server-side rendering
        if ($this->has_nodejs()) {
            return $this->generate_svg_nodejs($config, $pins);
        } else {
            // Fallback to client-side rendering
            return $this->generate_svg_placeholder($config, $pins);
        }
    }
    
    /**
     * Generate SVG using Node.js (server-side)
     */
    private function generate_svg_nodejs($config, $pins) {
        $node_script = DOTTED_MAP_WP_PLUGIN_DIR . 'assets/js/generate-map.js';
        
        // Prepare data
        $data = array(
            'config' => $config,
            'pins' => $pins
        );
        
        $json_data = json_encode($data);
        $temp_file = tempnam(sys_get_temp_dir(), 'dotted_map_');
        file_put_contents($temp_file, $json_data);
        
        // Execute Node.js script
        $command = "node " . escapeshellarg($node_script) . " " . escapeshellarg($temp_file);
        $output = shell_exec($command);
        
        // Clean up
        unlink($temp_file);
        
        return $output ? $output : $this->generate_svg_placeholder($config, $pins);
    }
    
    /**
     * Generate SVG placeholder for client-side rendering
     */
    private function generate_svg_placeholder($config, $pins) {
        $width = $config['width'];
        $height = $config['height'];
        $bg_color = $config['backgroundColor'];
        
        $svg = "<svg width=\"{$width}\" height=\"{$height}\" xmlns=\"http://www.w3.org/2000/svg\">";
        $svg .= "<rect width=\"{$width}\" height=\"{$height}\" fill=\"{$bg_color}\"/>";
        $svg .= "<text x=\"50%\" y=\"50%\" text-anchor=\"middle\" dy=\".3em\" font-size=\"16\" fill=\"#666\">";
        $svg .= __('Loading map...', 'dotted-map-wordpress');
        $svg .= "</text>";
        $svg .= "</svg>";
        
        return $svg;
    }
    
    /**
     * Wrap SVG in container
     */
    private function wrap_svg($svg, $map, $atts) {
        $class = !empty($atts['class']) ? ' ' . esc_attr($atts['class']) : '';
        $map_id = $map['id'];
        
        $html = "<div class=\"dotted-map-container{$class}\" data-map-id=\"{$map_id}\">";
        $html .= $svg;
        $html .= "</div>";
        
        return $html;
    }
    
    /**
     * Check if Node.js is available
     */
    private function has_nodejs() {
        $output = shell_exec('node --version 2>&1');
        return $output && strpos($output, 'v') === 0;
    }
    
    /**
     * AJAX: Render map
     */
    public function ajax_render_map() {
        if (!wp_verify_nonce($_POST['nonce'], 'dotted_map_frontend_nonce')) {
            wp_die(__('Security check failed', 'dotted-map-wordpress'));
        }
        
        $map_id = intval($_POST['map_id']);
        $map = $this->database->get_map($map_id);
        
        if (!$map) {
            wp_send_json_error(__('Map not found', 'dotted-map-wordpress'));
        }
        
        // This endpoint is public (nopriv) and a render costs seconds of CPU, so
        // always serve it from the cache, even when caching is turned off in settings
        $svg = $this->get_map_svg($map, true);
        
        wp_send_json_success(array('svg' => $svg));
    }
    
    /**
     * Get available countries for dotted-map-next
     */
    public function get_available_countries() {
        // These are the countries supported by dotted-map-next
        return array(
            'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT',
            'AU', 'AW', 'AX', 'AZ', 'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI',
            'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY',
            'BZ', 'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN',
            'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM',
            'DO', 'DZ', 'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK',
            'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF', 'GG', 'GH', 'GI', 'GL',
            'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY', 'HK', 'HM',
            'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR',
            'IS', 'IT', 'JE', 'JM', 'JO', 'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN',
            'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC', 'LI', 'LK', 'LR', 'LS',
            'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK',
            'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW',
            'MX', 'MY', 'MZ', 'NA', 'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP',
            'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM',
            'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW',
            'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM',
            'SN', 'SO', 'SR', 'SS', 'ST', 'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF',
            'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW',
            'TZ', 'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI',
            'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW'
        );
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
        
        // Validate countries
        if (isset($config['countries']) && is_array($config['countries'])) {
            $available_countries = $this->get_available_countries();
            foreach ($config['countries'] as $country) {
                if (!in_array(strtoupper($country), $available_countries)) {
                    $errors[] = sprintf(__('Country code "%s" is not supported', 'dotted-map-wordpress'), $country);
                }
            }
        }
        
        return $errors;
    }
}