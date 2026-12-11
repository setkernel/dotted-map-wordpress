<?php
/**
 * Admin interface for Dotted Map WordPress plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP_Admin {
    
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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_dotted_map_save', array($this, 'ajax_save_map'));
        add_action('wp_ajax_dotted_map_delete', array($this, 'ajax_delete_map'));
        add_action('wp_ajax_dotted_map_get', array($this, 'ajax_get_map'));
        add_action('wp_ajax_dotted_map_preview', array($this, 'ajax_preview_map'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Dotted Maps', 'dotted-map-wordpress'),
            __('Dotted Maps', 'dotted-map-wordpress'),
            'manage_options',
            'dotted-maps',
            array($this, 'admin_page'),
            'dashicons-location-alt',
            30
        );
        
        add_submenu_page(
            'dotted-maps',
            __('All Maps', 'dotted-map-wordpress'),
            __('All Maps', 'dotted-map-wordpress'),
            'manage_options',
            'dotted-maps',
            array($this, 'admin_page')
        );
        
        add_submenu_page(
            'dotted-maps',
            __('Add New Map', 'dotted-map-wordpress'),
            __('Add New Map', 'dotted-map-wordpress'),
            'manage_options',
            'dotted-maps-add',
            array($this, 'add_map_page')
        );
        
        add_submenu_page(
            'dotted-maps',
            __('Settings', 'dotted-map-wordpress'),
            __('Settings', 'dotted-map-wordpress'),
            'manage_options',
            'dotted-maps-settings',
            array($this, 'settings_page')
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'dotted-maps') === false) {
            return;
        }
        
        // Enqueue WordPress media scripts
        wp_enqueue_media();
        
        // Enqueue color picker
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        // Enqueue admin CSS
        wp_enqueue_style(
            'dotted-map-admin',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            DOTTED_MAP_WP_VERSION
        );
        
        // Enqueue admin JS
        wp_enqueue_script(
            'dotted-map-admin',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery', 'wp-color-picker'),
            DOTTED_MAP_WP_VERSION,
            true
        );
        
        // Localize script
        wp_localize_script('dotted-map-admin', 'dottedMapAdmin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('dotted_map_nonce'),
            'strings' => array(
                'confirm_delete' => __('Are you sure you want to delete this map?', 'dotted-map-wordpress'),
                'error' => __('An error occurred. Please try again.', 'dotted-map-wordpress'),
                'success' => __('Map saved successfully!', 'dotted-map-wordpress'),
                'loading' => __('Loading...', 'dotted-map-wordpress')
            )
        ));
    }
    
    /**
     * Main admin page
     */
    public function admin_page() {
        $maps = $this->database->get_maps();
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php _e('Dotted Maps', 'dotted-map-wordpress'); ?></h1>
            <a href="<?php echo admin_url('admin.php?page=dotted-maps-add'); ?>" class="page-title-action"><?php _e('Add New', 'dotted-map-wordpress'); ?></a>
            
            <?php if (empty($maps)): ?>
                <div class="notice notice-info">
                    <p><?php _e('No maps found. Create your first map!', 'dotted-map-wordpress'); ?></p>
                </div>
            <?php else: ?>
                <div class="dotted-maps-grid">
                    <?php foreach ($maps as $map): ?>
                        <div class="dotted-map-card">
                            <h3><?php echo esc_html($map['name']); ?></h3>
                            <p><?php echo esc_html($map['description']); ?></p>
                            <div class="dotted-map-preview" id="preview-<?php echo $map['id']; ?>">
                                <!-- Preview will be loaded via AJAX -->
                            </div>
                            <div class="dotted-map-actions">
                                <a href="<?php echo admin_url('admin.php?page=dotted-maps-add&id=' . $map['id']); ?>" class="button"><?php _e('Edit', 'dotted-map-wordpress'); ?></a>
                                <button class="button delete-map" data-id="<?php echo $map['id']; ?>"><?php _e('Delete', 'dotted-map-wordpress'); ?></button>
                                <button class="button copy-shortcode" data-shortcode="[dotted-map id=&quot;<?php echo $map['id']; ?>&quot;]"><?php _e('Copy Shortcode', 'dotted-map-wordpress'); ?></button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Add/Edit map page
     */
    public function add_map_page() {
        $map_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $map = $map_id > 0 ? $this->database->get_map($map_id) : null;
        
        // Default values
        $defaults = array(
            'name' => '',
            'description' => '',
            'config' => array(
                'width' => get_option('dotted_map_wp_default_width', 800),
                'height' => get_option('dotted_map_wp_default_height', 400),
                'grid' => get_option('dotted_map_wp_default_grid', 'vertical'),
                'shape' => get_option('dotted_map_wp_default_shape', 'circle'),
                'color' => get_option('dotted_map_wp_default_color', '#333333'),
                'backgroundColor' => get_option('dotted_map_wp_default_background_color', '#ffffff'),
                'radius' => get_option('dotted_map_wp_default_radius', 2),
                'countries' => null,
                'region' => null
            ),
            'pins' => array()
        );
        
        $map = $map ? $map : $defaults;
        ?>
        <div class="wrap">
            <h1><?php echo $map_id > 0 ? __('Edit Map', 'dotted-map-wordpress') : __('Add New Map', 'dotted-map-wordpress'); ?></h1>
            
            <form id="dotted-map-form" method="post">
                <?php wp_nonce_field('dotted_map_nonce', 'dotted_map_nonce'); ?>
                <input type="hidden" name="map_id" value="<?php echo $map_id; ?>">
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="map_name"><?php _e('Map Name', 'dotted-map-wordpress'); ?></label>
                        </th>
                        <td>
                            <input type="text" id="map_name" name="map_name" value="<?php echo esc_attr($map['name']); ?>" class="regular-text" required>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="map_description"><?php _e('Description', 'dotted-map-wordpress'); ?></label>
                        </th>
                        <td>
                            <textarea id="map_description" name="map_description" rows="3" class="large-text"><?php echo esc_textarea($map['description']); ?></textarea>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Map Settings', 'dotted-map-wordpress'); ?></th>
                        <td>
                            <table class="dotted-map-settings">
                                <tr>
                                    <td>
                                        <label for="map_width"><?php _e('Display width (px)', 'dotted-map-wordpress'); ?></label>
                                        <input type="number" id="map_width" name="map_width" value="<?php echo esc_attr($map['config']['width']); ?>" min="100" max="2000">
                                    </td>
                                    <td>
                                        <label for="map_height"><?php _e('Display height (px)', 'dotted-map-wordpress'); ?></label>
                                        <input type="number" id="map_height" name="map_height" value="<?php echo esc_attr($map['config']['height']); ?>" min="100" max="2000">
                                    </td>
                                </tr>
                                
                                <tr>
                                    <td>
                                        <label for="map_grid"><?php _e('Grid', 'dotted-map-wordpress'); ?></label>
                                        <select id="map_grid" name="map_grid">
                                            <option value="vertical" <?php selected($map['config']['grid'], 'vertical'); ?>><?php _e('Vertical', 'dotted-map-wordpress'); ?></option>
                                            <option value="diagonal" <?php selected($map['config']['grid'], 'diagonal'); ?>><?php _e('Diagonal', 'dotted-map-wordpress'); ?></option>
                                        </select>
                                    </td>
                                    <td>
                                        <label for="map_shape"><?php _e('Shape', 'dotted-map-wordpress'); ?></label>
                                        <select id="map_shape" name="map_shape">
                                            <option value="circle" <?php selected($map['config']['shape'], 'circle'); ?>><?php _e('Circle', 'dotted-map-wordpress'); ?></option>
                                            <option value="hexagon" <?php selected($map['config']['shape'], 'hexagon'); ?>><?php _e('Hexagon', 'dotted-map-wordpress'); ?></option>
                                        </select>
                                    </td>
                                </tr>
                                
                                <tr>
                                    <td>
                                        <label for="map_color"><?php _e('Dot Color', 'dotted-map-wordpress'); ?></label>
                                        <input type="text" id="map_color" name="map_color" value="<?php echo esc_attr($map['config']['color']); ?>" class="color-picker">
                                    </td>
                                    <td>
                                        <label for="map_background_color"><?php _e('Background Color', 'dotted-map-wordpress'); ?></label>
                                        <input type="text" id="map_background_color" name="map_background_color" value="<?php echo esc_attr($map['config']['backgroundColor']); ?>" class="color-picker">
                                    </td>
                                </tr>
                                
                                <tr>
                                    <td>
                                        <label for="map_radius"><?php _e('Dot radius (px)', 'dotted-map-wordpress'); ?></label>
                                        <input type="number" id="map_radius" name="map_radius" value="<?php echo esc_attr($map['config']['radius']); ?>" min="1" max="10" step="0.1">
                                    </td>
                                    <td>
                                        <label for="map_countries"><?php _e('Countries (two-letter ISO codes, comma separated)', 'dotted-map-wordpress'); ?></label>
                                        <input type="text" id="map_countries" name="map_countries" value="<?php echo is_array($map['config']['countries']) ? esc_attr(implode(', ', $map['config']['countries'])) : ''; ?>" placeholder="US, CA, MX">
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
                
                <div class="dotted-map-preview-container">
                    <h3><?php _e('Preview', 'dotted-map-wordpress'); ?></h3>
                    <div id="map-preview" style="border: 1px solid #ddd; padding: 20px; background: #f9f9f9;">
                        <p><?php _e('Click "Preview Map" to see your map', 'dotted-map-wordpress'); ?></p>
                    </div>
                    <button type="button" id="preview-map" class="button"><?php _e('Preview Map', 'dotted-map-wordpress'); ?></button>
                </div>
                
                <p class="submit">
                    <input type="submit" name="save_map" id="save_map" class="button-primary" value="<?php _e('Save Map', 'dotted-map-wordpress'); ?>">
                    <a href="<?php echo admin_url('admin.php?page=dotted-maps'); ?>" class="button"><?php _e('Cancel', 'dotted-map-wordpress'); ?></a>
                </p>
            </form>
        </div>
        <?php
    }
    
    /**
     * Settings page
     */
    public function settings_page() {
        if (isset($_POST['save_settings'])) {
            $this->save_settings();
        }
        
        $settings = array(
            'default_width' => get_option('dotted_map_wp_default_width', 800),
            'default_height' => get_option('dotted_map_wp_default_height', 400),
            'default_grid' => get_option('dotted_map_wp_default_grid', 'vertical'),
            'default_shape' => get_option('dotted_map_wp_default_shape', 'circle'),
            'default_color' => get_option('dotted_map_wp_default_color', '#333333'),
            'default_background_color' => get_option('dotted_map_wp_default_background_color', '#ffffff'),
            'default_radius' => get_option('dotted_map_wp_default_radius', 2),
            'enable_cache' => get_option('dotted_map_wp_enable_cache', true),
            'cache_duration' => get_option('dotted_map_wp_cache_duration', 3600)
        );
        ?>
        <div class="wrap">
            <h1><?php _e('Dotted Maps Settings', 'dotted-map-wordpress'); ?></h1>
            
            <form method="post" action="">
                <?php wp_nonce_field('dotted_map_settings_nonce', 'dotted_map_settings_nonce'); ?>
                
                <h2><?php _e('Default Settings', 'dotted-map-wordpress'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Default display width (px)', 'dotted-map-wordpress'); ?></th>
                        <td><input type="number" name="default_width" value="<?php echo esc_attr($settings['default_width']); ?>" min="100" max="2000"></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Default display height (px)', 'dotted-map-wordpress'); ?></th>
                        <td><input type="number" name="default_height" value="<?php echo esc_attr($settings['default_height']); ?>" min="100" max="2000"></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Default Grid', 'dotted-map-wordpress'); ?></th>
                        <td>
                            <select name="default_grid">
                                <option value="vertical" <?php selected($settings['default_grid'], 'vertical'); ?>><?php _e('Vertical', 'dotted-map-wordpress'); ?></option>
                                <option value="diagonal" <?php selected($settings['default_grid'], 'diagonal'); ?>><?php _e('Diagonal', 'dotted-map-wordpress'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Default Shape', 'dotted-map-wordpress'); ?></th>
                        <td>
                            <select name="default_shape">
                                <option value="circle" <?php selected($settings['default_shape'], 'circle'); ?>><?php _e('Circle', 'dotted-map-wordpress'); ?></option>
                                <option value="hexagon" <?php selected($settings['default_shape'], 'hexagon'); ?>><?php _e('Hexagon', 'dotted-map-wordpress'); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="save_settings" class="button-primary" value="<?php _e('Save Settings', 'dotted-map-wordpress'); ?>">
                </p>
            </form>
        </div>
        <?php
    }
    
    /**
     * Save settings
     */
    private function save_settings() {
        if (!wp_verify_nonce($_POST['dotted_map_settings_nonce'], 'dotted_map_settings_nonce')) {
            return;
        }
        
        $settings = array(
            'default_width' => intval($_POST['default_width']),
            'default_height' => intval($_POST['default_height']),
            'default_grid' => sanitize_text_field($_POST['default_grid']),
            'default_shape' => sanitize_text_field($_POST['default_shape'])
        );
        
        foreach ($settings as $key => $value) {
            update_option('dotted_map_wp_' . $key, $value);
        }
        
        echo '<div class="notice notice-success"><p>' . __('Settings saved successfully!', 'dotted-map-wordpress') . '</p></div>';
    }
    
    /**
     * Refuse an admin AJAX request without a valid nonce or the manage_options capability.
     * Returns true when the request may go on.
     */
    private function verify_ajax_request() {
        if (!check_ajax_referer('dotted_map_nonce', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(__('Security check failed', 'dotted-map-wordpress'), 403);
            return false;
        }
        return true;
    }
    
    /**
     * Build a map config from the posted form fields
     */
    private function config_from_request() {
        $countries = array_values(array_filter(
            array_map(function ($code) { return strtoupper(trim($code)); }, explode(',', sanitize_text_field(wp_unslash($_POST['countries'] ?? '')))),
            'strlen'
        ));
        
        return array(
            'width' => intval($_POST['width'] ?? 0),
            'height' => intval($_POST['height'] ?? 0),
            'grid' => sanitize_text_field(wp_unslash($_POST['grid'] ?? '')),
            'shape' => sanitize_text_field(wp_unslash($_POST['shape'] ?? '')),
            'color' => sanitize_text_field(wp_unslash($_POST['color'] ?? '')),
            'backgroundColor' => sanitize_text_field(wp_unslash($_POST['backgroundColor'] ?? '')),
            'radius' => floatval($_POST['radius'] ?? 0),
            'countries' => $countries ? $countries : null,
            'region' => null
        );
    }
    
    /**
     * Send a JSON error and return false when the config is not one the form allows.
     * Status 200, so admin.js's success handler shows the reasons.
     */
    private function check_config($config) {
        $errors = dotted_map_wordpress()->frontend->validate_config($config);
        if ($errors) {
            wp_send_json_error(implode(' ', $errors));
            return false;
        }
        return true;
    }
    
    /**
     * AJAX: Save map
     */
    public function ajax_save_map() {
        if (!$this->verify_ajax_request()) {
            return;
        }
        
        $map_data = array(
            'id' => intval($_POST['map_id'] ?? 0),
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'description' => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'config' => $this->config_from_request(),
            'pins' => array() // TODO: Handle pins data
        );
        
        if (!$this->check_config($map_data['config'])) {
            return;
        }
        
        $result = $this->database->save_map($map_data);
        
        if ($result) {
            wp_send_json_success(array('id' => $result));
        } else {
            wp_send_json_error(__('Failed to save map', 'dotted-map-wordpress'));
        }
    }
    
    /**
     * AJAX: Delete map
     */
    public function ajax_delete_map() {
        if (!$this->verify_ajax_request()) {
            return;
        }
        
        $map_id = intval($_POST['map_id'] ?? 0);
        $result = $this->database->delete_map($map_id);
        
        if ($result) {
            wp_send_json_success();
        } else {
            wp_send_json_error(__('Failed to delete map', 'dotted-map-wordpress'));
        }
    }
    
    /**
     * AJAX: Get map
     */
    public function ajax_get_map() {
        if (!$this->verify_ajax_request()) {
            return;
        }
        
        $map_id = intval($_POST['map_id'] ?? 0);
        $map = $this->database->get_map($map_id);
        
        if ($map) {
            wp_send_json_success($map);
        } else {
            wp_send_json_error(__('Map not found', 'dotted-map-wordpress'));
        }
    }
    
    /**
     * AJAX: Preview map
     */
    public function ajax_preview_map() {
        if (!$this->verify_ajax_request()) {
            return;
        }
        
        $config = $this->config_from_request();
        
        if (!$this->check_config($config)) {
            return;
        }
        
        $svg = dotted_map_wordpress()->frontend->generate_map_svg($config, array());
        
        if ($svg === false) {
            wp_send_json_error(__('The map could not be rendered. With WP_DEBUG on, the reason is in the PHP error log.', 'dotted-map-wordpress'));
        }
        
        wp_send_json_success(array('svg' => $svg));
    }
}