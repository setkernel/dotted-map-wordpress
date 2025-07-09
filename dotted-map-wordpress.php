<?php
/**
 * Plugin Name: Dotted Map WordPress
 * Plugin URI: https://github.com/setkernel/dotted-map-next
 * Description: Create beautiful SVG maps filled with dots using the modern dotted-map-next library. Build interactive dotted maps for countries or the world with enhanced security and performance.
 * Version: 1.0.0
 * Author: Setkernel
 * Author URI: https://github.com/setkernel
 * Text Domain: dotted-map-wordpress
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * Network: false
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('DOTTED_MAP_WP_VERSION', '1.0.0');
define('DOTTED_MAP_WP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DOTTED_MAP_WP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DOTTED_MAP_WP_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Include required files
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-admin.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-frontend.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-database.php';

/**
 * Main plugin class
 */
class Dotted_Map_WordPress {
    
    /**
     * Single instance of the plugin
     */
    private static $instance = null;
    
    /**
     * Plugin components
     */
    public $admin;
    public $frontend;
    public $database;
    
    /**
     * Get single instance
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
        $this->init_hooks();
        $this->init_components();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        add_action('plugins_loaded', array($this, 'load_textdomain'));
    }
    
    /**
     * Initialize plugin components
     */
    private function init_components() {
        $this->database = new Dotted_Map_WP_Database();
        $this->admin = new Dotted_Map_WP_Admin();
        $this->frontend = new Dotted_Map_WP_Frontend();
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        $this->database->create_tables();
        $this->database->set_default_options();
        
        // Set plugin version
        update_option('dotted_map_wp_version', DOTTED_MAP_WP_VERSION);
        
        // Create default map if none exists
        $this->create_default_map();
        
        // Clear any caches
        wp_cache_flush();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear any caches
        wp_cache_flush();
    }
    
    /**
     * Load text domain for translations
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'dotted-map-wordpress',
            false,
            dirname(DOTTED_MAP_WP_PLUGIN_BASENAME) . '/languages/'
        );
    }
    
    /**
     * Create default map
     */
    private function create_default_map() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'dotted_maps';
        
        // Check if any maps exist
        $existing_maps = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
        
        if ($existing_maps == 0) {
            // Create default world map
            $wpdb->insert(
                $table_name,
                array(
                    'name' => __('World Map', 'dotted-map-wordpress'),
                    'description' => __('Default world map with dots', 'dotted-map-wordpress'),
                    'config' => wp_json_encode(array(
                        'height' => 400,
                        'width' => 800,
                        'grid' => 'vertical',
                        'shape' => 'circle',
                        'color' => '#333333',
                        'backgroundColor' => '#ffffff',
                        'radius' => 2,
                        'countries' => null,
                        'region' => null
                    )),
                    'pins' => wp_json_encode(array()),
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s', '%s', '%s')
            );
        }
    }
    
    /**
     * Get plugin version
     */
    public function get_version() {
        return DOTTED_MAP_WP_VERSION;
    }
    
    /**
     * Get plugin directory path
     */
    public function get_plugin_dir() {
        return DOTTED_MAP_WP_PLUGIN_DIR;
    }
    
    /**
     * Get plugin URL
     */
    public function get_plugin_url() {
        return DOTTED_MAP_WP_PLUGIN_URL;
    }
}

/**
 * Get the main plugin instance
 */
function dotted_map_wordpress() {
    return Dotted_Map_WordPress::get_instance();
}

// Initialize the plugin
dotted_map_wordpress();