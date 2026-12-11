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
        
        // cache="false" makes every view a multi-second render, and any post author can
        // write it, so only honour it for admins checking a change
        $skip_cache = $atts['cache'] === 'false' && current_user_can('manage_options');
        $use_cache = !$skip_cache && get_option('dotted_map_wp_enable_cache', true);
        $svg = $this->get_map_svg($map, $use_cache);
        
        return $this->wrap_svg($svg, $map, $atts);
    }
    
    /**
     * Get the map SVG, from the transient cache when $use_cache is true.
     * A failed render is never cached: it returns the failure placeholder,
     * and the next view tries again.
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
        
        if ($svg === false) {
            return $this->generate_svg_placeholder($map['config'], $map['pins'], __('Map unavailable', 'dotted-map-wordpress'));
        }
        
        if ($use_cache) {
            $cache_duration = get_option('dotted_map_wp_cache_duration', 3600);
            set_transient($cache_key, $svg, $cache_duration);
        }
        
        return $svg;
    }
    
    /**
     * Transient key for a map's rendered SVG. Starts with dotted_map_{id}_ so
     * Dotted_Map_WP_Database::delete_cached_svgs() can clear one map's entries.
     * "v2": since #15 the grid is sized from a dot spacing, not one dot per pixel,
     * so SVGs cached before then (dotted_map_{id}_{md5}) are not served.
     */
    public static function cache_key($map) {
        return 'dotted_map_' . intval($map['id']) . '_v2_' . md5(serialize($map['config']) . serialize($map['pins']));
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
     * Render the map SVG with assets/js/generate-map.js (Node.js and dotted-map-next).
     * Returns false when it could not render; the reason goes to error_log when WP_DEBUG is on.
     */
    public function generate_map_svg($config, $pins = array()) {
        if (!$this->can_start_processes()) {
            $this->log_render_error('proc_open is disabled on this server, so maps cannot be rendered');
            return false;
        }
        
        $node_script = DOTTED_MAP_WP_PLUGIN_DIR . 'assets/js/generate-map.js';
        $input_file = tempnam(sys_get_temp_dir(), 'dotted_map_');
        $error_file = tempnam(sys_get_temp_dir(), 'dotted_map_err_');
        if ($input_file === false || $error_file === false) {
            $this->log_render_error('could not create temporary files in ' . sys_get_temp_dir());
            return false;
        }
        file_put_contents($input_file, json_encode(array('config' => $config, 'pins' => $pins)));
        
        // stderr goes to a file, so a chatty stderr cannot block on a full pipe
        // while this process waits for stdout
        $command = 'node ' . escapeshellarg($node_script) . ' ' . escapeshellarg($input_file);
        $descriptors = array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('file', $error_file, 'w'),
        );
        $process = @proc_open($command, $descriptors, $pipes);
        
        $svg = '';
        $status = -1;
        if (is_resource($process)) {
            fclose($pipes[0]);
            $svg = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $status = proc_close($process);
        }
        $stderr = (string) @file_get_contents($error_file);
        @unlink($input_file);
        @unlink($error_file);
        
        if ($status !== 0 || strpos(ltrim((string) $svg), '<svg') !== 0) {
            $this->log_render_error(sprintf('generate-map.js exited with status %d: %s', $status, trim($stderr)));
            return false;
        }
        
        return $svg;
    }
    
    /**
     * Whether proc_open can run here: hosts often list it in disable_functions
     */
    private function can_start_processes() {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        foreach (array('proc_open', 'proc_close') as $function) {
            if (!function_exists($function) || in_array($function, $disabled, true)) {
                return false;
            }
        }
        return true;
    }
    
    /**
     * Log why a render failed, when WP_DEBUG is on
     */
    private function log_render_error($message) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Dotted Map: render failed: ' . $message);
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
        
        // This endpoint is public (nopriv) and a render costs seconds of CPU, so
        // always serve it from the cache, even when caching is turned off in settings
        $svg = $this->get_map_svg($map, true);
        
        wp_send_json_success(array('svg' => $svg));
    }
    
    /**
     * Country codes a map can be filtered by: ISO 3166 alpha-2 code => the
     * dotted-map-next id (alpha-3). generate-map.js reads the same file.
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