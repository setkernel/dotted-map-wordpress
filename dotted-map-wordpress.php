<?php
/**
 * Plugin Name: Dotted Map WordPress
 * Plugin URI: https://github.com/setkernel/dotted-map-wordpress
 * Description: Create beautiful SVG maps filled with dots using the dotted-world-map library (https://dotted-world-map.com). Build interactive dotted maps for countries or the world with enhanced security and performance.
 * Version: 1.2.0
 * Author: Setkernel
 * Author URI: https://github.com/setkernel
 * Text Domain: dotted-map-wordpress
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Network: false
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('DOTTED_MAP_WP_VERSION', '1.2.0');
define('DOTTED_MAP_WP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DOTTED_MAP_WP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DOTTED_MAP_WP_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Include required files
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-admin.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-frontend.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-database.php';
require_once DOTTED_MAP_WP_PLUGIN_DIR . 'includes/class-dotted-map-wp-svg.php';

/**
 * Main plugin class
 */
class Dotted_Map_WordPress {

    /**
     * Minimum PHP and WordPress versions
     */
    const MIN_PHP_VERSION = '7.4';
    const MIN_WP_VERSION = '5.0';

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
     * Requirement errors, shown as an admin notice
     */
    private $requirement_errors = array();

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

        $this->requirement_errors = $this->check_requirements();
        if (!empty($this->requirement_errors)) {
            add_action('admin_notices', array($this, 'requirements_notice'));
            return;
        }

        $this->init_components();
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        add_action('plugins_loaded', array($this, 'load_textdomain'));
        add_action('plugins_loaded', array($this, 'maybe_upgrade'));
        add_action('wp_initialize_site', array($this, 'initialize_site'), 200);
        add_filter('plugin_action_links_' . DOTTED_MAP_WP_PLUGIN_BASENAME, array($this, 'plugin_action_links'));
    }

    /**
     * Initialize plugin components
     */
    private function init_components() {
        $this->database = new Dotted_Map_WP_Database();
        $this->frontend = new Dotted_Map_WP_Frontend();
        $this->admin = new Dotted_Map_WP_Admin($this->frontend);
    }

    /**
     * Unmet requirements: what is required and what is running, by name.
     * No translation here: this runs before init.
     */
    private function check_requirements() {
        global $wp_version;
        
        $unmet = array();
        
        if (version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '<')) {
            $unmet['PHP'] = array(self::MIN_PHP_VERSION, PHP_VERSION);
        }
        
        if (version_compare($wp_version, self::MIN_WP_VERSION, '<')) {
            $unmet['WordPress'] = array(self::MIN_WP_VERSION, $wp_version);
        }
        
        return $unmet;
    }
    
    /**
     * Show the unmet requirements to admins
     */
    public function requirements_notice() {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        
        foreach ($this->requirement_errors as $software => $versions) {
            /* translators: 1: PHP or WordPress, 2: required version, 3: running version */
            $message = sprintf(__('Dotted Map WordPress requires %1$s %2$s or higher. You are running version %3$s.', 'dotted-map-wordpress'), $software, $versions[0], $versions[1]);
            echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
        }
    }
    
    /**
     * Add "Settings" and "Maps" links to the plugin's row on the Plugins page
     */
    public function plugin_action_links($links) {
        $action_links = array(
            'settings' => '<a href="' . esc_url(admin_url('admin.php?page=dotted-maps-settings')) . '">' . esc_html__('Settings', 'dotted-map-wordpress') . '</a>',
            'maps' => '<a href="' . esc_url(admin_url('admin.php?page=dotted-maps')) . '">' . esc_html__('Maps', 'dotted-map-wordpress') . '</a>',
        );

        return array_merge($action_links, $links);
    }

    /**
     * Run $callback on the current site, or on every site when network-wide
     */
    private function for_each_site($network_wide, $callback) {
        if (!is_multisite() || !$network_wide) {
            call_user_func($callback);
            return;
        }

        foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
            switch_to_blog($site_id);
            call_user_func($callback);
            restore_current_blog();
        }
    }

    /**
     * Plugin activation
     */
    public function activate($network_wide = false) {
        $this->for_each_site($network_wide, array($this, 'activate_site'));

        // Clear any caches
        wp_cache_flush();
    }

    /**
     * Create the table, options and default map on the current site
     */
    public function activate_site() {
        // A new instance: the table name depends on the current site's prefix
        $database = new Dotted_Map_WP_Database();
        $database->create_tables();
        $database->set_default_options();
        update_option(Dotted_Map_WP_Database::DB_VERSION_OPTION, Dotted_Map_WP_Database::DB_VERSION);

        // Create default map if none exists
        $this->create_default_map();
    }

    /**
     * Set up a site added to a network where the plugin is network-active
     */
    public function initialize_site($site) {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (!is_plugin_active_for_network(DOTTED_MAP_WP_PLUGIN_BASENAME)) {
            return;
        }

        switch_to_blog($site->blog_id);
        $this->activate_site();
        restore_current_blog();
    }

    /**
     * Bring the current site's table up to the current schema
     */
    public function maybe_upgrade() {
        if ($this->database) {
            $this->database->maybe_upgrade();
        }
    }

    /**
     * Plugin deactivation: drop the cached SVGs
     */
    public function deactivate($network_wide = false) {
        $this->for_each_site($network_wide, array('Dotted_Map_WP_Database', 'delete_cached_svgs'));

        // Clear any caches, including transients kept in a persistent object cache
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