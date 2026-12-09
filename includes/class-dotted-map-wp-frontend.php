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
        $cache_key = 'dotted_map_' . $map['id'] . '_' . md5(serialize($map['config']) . serialize($map['pins']));
        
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
        // Maps saved before input was validated can hold anything, and this SVG goes onto public pages
        $width = intval($config['width'] ?? 0);
        $height = intval($config['height'] ?? 0);
        $bg_color = isset($config['backgroundColor']) && preg_match('/^#[0-9a-fA-F]{6}\z/', $config['backgroundColor'])
            ? $config['backgroundColor']
            : '#ffffff';
        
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
     * Validate configuration
     */
    public function validate_config($config) {
        $errors = array();
        
        // Validate required fields
        if (!isset($config['width']) || $config['width'] < 100 || $config['width'] > 2000) {
            $errors[] = __('Width must be between 100 and 2000 pixels', 'dotted-map-wordpress');
        }
        
        if (!isset($config['height']) || $config['height'] < 100 || $config['height'] > 2000) {
            $errors[] = __('Height must be between 100 and 2000 pixels', 'dotted-map-wordpress');
        }
        
        if (!isset($config['grid']) || !in_array($config['grid'], array('vertical', 'diagonal'))) {
            $errors[] = __('Grid must be either "vertical" or "diagonal"', 'dotted-map-wordpress');
        }
        
        if (!isset($config['shape']) || !in_array($config['shape'], array('circle', 'hexagon'))) {
            $errors[] = __('Shape must be either "circle" or "hexagon"', 'dotted-map-wordpress');
        }
        
        // Validate colors
        if (!isset($config['color']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $config['color'])) {
            $errors[] = __('Color must be a valid hex color code', 'dotted-map-wordpress');
        }
        
        if (!isset($config['backgroundColor']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $config['backgroundColor'])) {
            $errors[] = __('Background color must be a valid hex color code', 'dotted-map-wordpress');
        }
        
        // Validate radius
        if (!isset($config['radius']) || $config['radius'] < 0.1 || $config['radius'] > 10) {
            $errors[] = __('Radius must be between 0.1 and 10', 'dotted-map-wordpress');
        }
        
        // Validate countries: two or three letters. The renderer takes alpha-3 codes (USA),
        // the country list above is alpha-2 (US); which one the plugin uses is not settled here.
        if (isset($config['countries']) && is_array($config['countries'])) {
            foreach ($config['countries'] as $country) {
                if (!is_string($country) || !preg_match('/^[A-Za-z]{2,3}\z/', $country)) {
                    $errors[] = sprintf(__('Country code "%s" is not supported', 'dotted-map-wordpress'), $country);
                }
            }
        }
        
        return $errors;
    }
}