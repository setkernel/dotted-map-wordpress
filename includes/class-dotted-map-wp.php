<?php
/**
 * Core class for Dotted Map WordPress plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP {
    
    /**
     * Plugin version
     */
    const VERSION = '1.0.0';
    
    /**
     * Single instance
     */
    private static $instance = null;
    
    /**
     * Database instance
     */
    public $database;
    
    /**
     * Admin instance
     */
    public $admin;
    
    /**
     * Frontend instance
     */
    public $frontend;
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->define_constants();
        $this->includes();
        $this->init_hooks();
    }
    
    /**
     * Define constants
     */
    private function define_constants() {
        $this->define('DOTTED_MAP_WP_ABSPATH', dirname(DOTTED_MAP_WP_PLUGIN_DIR) . '/');
        $this->define('DOTTED_MAP_WP_PLUGIN_FILE', DOTTED_MAP_WP_PLUGIN_DIR . 'dotted-map-wordpress.php');
        $this->define('DOTTED_MAP_WP_ASSETS_URL', DOTTED_MAP_WP_PLUGIN_URL . 'assets/');
    }
    
    /**
     * Define constant if not already set
     */
    private function define($name, $value) {
        if (!defined($name)) {
            define($name, $value);
        }
    }
    
    /**
     * Include required files
     */
    private function includes() {
        // Core classes are already included in main plugin file
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('init', array($this, 'init'), 0);
        add_action('admin_notices', array($this, 'admin_notices'));
        add_filter('plugin_action_links_' . DOTTED_MAP_WP_PLUGIN_BASENAME, array($this, 'plugin_action_links'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Load text domain
        $this->load_plugin_textdomain();
        
        // Check requirements
        if (!$this->check_requirements()) {
            return;
        }
        
        // Initialize components
        $this->database = new Dotted_Map_WP_Database();
        $this->admin = new Dotted_Map_WP_Admin();
        $this->frontend = new Dotted_Map_WP_Frontend();
        
        // Hook into WordPress
        do_action('dotted_map_wp_loaded');
    }
    
    /**
     * Load plugin text domain
     */
    public function load_plugin_textdomain() {
        $domain = 'dotted-map-wordpress';
        $locale = apply_filters('plugin_locale', get_locale(), $domain);
        
        load_textdomain($domain, trailingslashit(WP_LANG_DIR) . $domain . '/' . $domain . '-' . $locale . '.mo');
        load_plugin_textdomain($domain, false, dirname(DOTTED_MAP_WP_PLUGIN_BASENAME) . '/languages/');
    }
    
    /**
     * Check requirements
     */
    private function check_requirements() {
        $requirements = array(
            'php_version' => '7.4',
            'wp_version' => '5.0',
            'functions' => array('json_encode', 'json_decode'),
            'extensions' => array()
        );
        
        // Check PHP version
        if (version_compare(PHP_VERSION, $requirements['php_version'], '<')) {
            $this->add_admin_notice(
                sprintf(__('Dotted Map WordPress requires PHP %s or higher. You are running version %s.', 'dotted-map-wordpress'), $requirements['php_version'], PHP_VERSION),
                'error'
            );
            return false;
        }
        
        // Check WordPress version
        if (version_compare(get_bloginfo('version'), $requirements['wp_version'], '<')) {
            $this->add_admin_notice(
                sprintf(__('Dotted Map WordPress requires WordPress %s or higher. You are running version %s.', 'dotted-map-wordpress'), $requirements['wp_version'], get_bloginfo('version')),
                'error'
            );
            return false;
        }
        
        // Check required functions
        foreach ($requirements['functions'] as $function) {
            if (!function_exists($function)) {
                $this->add_admin_notice(
                    sprintf(__('Dotted Map WordPress requires the %s function.', 'dotted-map-wordpress'), $function),
                    'error'
                );
                return false;
            }
        }
        
        // Check required extensions
        foreach ($requirements['extensions'] as $extension) {
            if (!extension_loaded($extension)) {
                $this->add_admin_notice(
                    sprintf(__('Dotted Map WordPress requires the %s PHP extension.', 'dotted-map-wordpress'), $extension),
                    'error'
                );
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Add admin notice
     */
    private function add_admin_notice($message, $type = 'info') {
        add_option('dotted_map_wp_admin_notices', array());
        $notices = get_option('dotted_map_wp_admin_notices', array());
        $notices[] = array('message' => $message, 'type' => $type);
        update_option('dotted_map_wp_admin_notices', $notices);
    }
    
    /**
     * Display admin notices
     */
    public function admin_notices() {
        $notices = get_option('dotted_map_wp_admin_notices', array());
        
        foreach ($notices as $notice) {
            echo '<div class="notice notice-' . esc_attr($notice['type']) . ' is-dismissible">';
            echo '<p>' . wp_kses_post($notice['message']) . '</p>';
            echo '</div>';
        }
        
        // Clear notices after displaying
        delete_option('dotted_map_wp_admin_notices');
    }
    
    /**
     * Add plugin action links
     */
    public function plugin_action_links($links) {
        $action_links = array(
            'settings' => '<a href="' . admin_url('admin.php?page=dotted-maps-settings') . '">' . __('Settings', 'dotted-map-wordpress') . '</a>',
            'maps' => '<a href="' . admin_url('admin.php?page=dotted-maps') . '">' . __('Maps', 'dotted-map-wordpress') . '</a>',
        );
        
        return array_merge($action_links, $links);
    }
    
    /**
     * Get plugin version
     */
    public function get_version() {
        return self::VERSION;
    }
    
    /**
     * Get plugin path
     */
    public function plugin_path() {
        return untrailingslashit(DOTTED_MAP_WP_PLUGIN_DIR);
    }
    
    /**
     * Get plugin URL
     */
    public function plugin_url() {
        return untrailingslashit(DOTTED_MAP_WP_PLUGIN_URL);
    }
    
    /**
     * Get assets URL
     */
    public function assets_url() {
        return DOTTED_MAP_WP_ASSETS_URL;
    }
    
    /**
     * Log message
     */
    public function log($message, $level = 'info') {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[Dotted Map WP] ' . $message);
        }
    }
    
    /**
     * Get template
     */
    public function get_template($template_name, $args = array()) {
        $template_path = $this->plugin_path() . '/templates/' . $template_name;
        
        if (file_exists($template_path)) {
            extract($args);
            include $template_path;
        }
    }
    
    /**
     * Clean up on plugin deactivation
     */
    public function deactivate() {
        // Clear caches
        wp_cache_flush();
        
        // Clear transients
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_dotted_map_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_dotted_map_%'");
        
        // Clear admin notices
        delete_option('dotted_map_wp_admin_notices');
    }
    
    /**
     * Clean up on plugin uninstall
     */
    public static function uninstall() {
        global $wpdb;
        
        // Remove database tables
        $table_name = $wpdb->prefix . 'dotted_maps';
        $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
        
        // Remove options
        $options = array(
            'dotted_map_wp_version',
            'dotted_map_wp_default_width',
            'dotted_map_wp_default_height',
            'dotted_map_wp_default_grid',
            'dotted_map_wp_default_shape',
            'dotted_map_wp_default_color',
            'dotted_map_wp_default_background_color',
            'dotted_map_wp_default_radius',
            'dotted_map_wp_enable_cache',
            'dotted_map_wp_cache_duration',
            'dotted_map_wp_admin_notices'
        );
        
        foreach ($options as $option) {
            delete_option($option);
        }
        
        // Clear all transients
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_dotted_map_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_dotted_map_%'");
        
        // Clear caches
        wp_cache_flush();
    }
}