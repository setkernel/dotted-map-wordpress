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
     * Frontend instance, for rendering previews
     */
    private $frontend;

    /**
     * Pin limits: each pin is a dot and some markup in every render
     */
    const MAX_PINS = 100;
    const PIN_LABEL_MAX = 200;
    const PIN_DEFAULT_COLOR = '#d63638';

    /**
     * Constructor
     */
    public function __construct(Dotted_Map_WP_Frontend $frontend) {
        $this->database = new Dotted_Map_WP_Database();
        $this->frontend = $frontend;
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
        add_action('wp_ajax_dotted_map_card_preview', array($this, 'ajax_card_preview'));
        add_action('wp_ajax_dotted_map_store_svg', array($this, 'ajax_store_svg'));
        add_action('admin_notices', array($this, 'unrendered_maps_notice'));
    }

    /**
     * Tell admins when maps saved before the SVG was stored with the map have not
     * been rendered yet: until then the site shows "Map unavailable" for them.
     * Opening All Maps renders them in the browser and saves them (admin.js).
     */
    public function unrendered_maps_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $count = $this->database->count_maps_without_svg();
        if ($count < 1) {
            return;
        }
        /* translators: %d: number of maps */
        $message = sprintf(_n('Dotted Maps: %d map has to be drawn once in your browser before your site can show it.', 'Dotted Maps: %d maps have to be drawn once in your browser before your site can show them.', $count, 'dotted-map-wordpress'), $count);
        echo '<div class="notice notice-warning"><p>' . esc_html($message) . ' <a href="' . esc_url(admin_url('admin.php?page=dotted-maps')) . '">' . esc_html__('Open All Maps to draw them now', 'dotted-map-wordpress') . '</a></p></div>';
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
        
        // The map renderer, built from generate-map.js and dotted-world-map by
        // npm run build: the browser renders each map, and the SVG is saved with it
        wp_enqueue_script(
            'dotted-map-renderer',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/js/dotted-map-render.min.js',
            array(),
            DOTTED_MAP_WP_VERSION,
            true
        );

        // Enqueue admin JS
        wp_enqueue_script(
            'dotted-map-admin',
            DOTTED_MAP_WP_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery', 'wp-color-picker', 'dotted-map-renderer'),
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
                'loading' => __('Loading...', 'dotted-map-wordpress'),
                'deleted' => __('Map deleted successfully', 'dotted-map-wordpress'),
                'preview_unavailable' => __('Preview unavailable', 'dotted-map-wordpress'),
                'render_failed' => __('The map could not be drawn:', 'dotted-map-wordpress'),
                'save_map' => __('Save Map', 'dotted-map-wordpress'),
                'preview_map' => __('Preview Map', 'dotted-map-wordpress'),
                'required' => __('This field is required', 'dotted-map-wordpress'),
                /* translators: 1: minimum value, 2: maximum value */
                'out_of_range' => __('Value must be between %1$s and %2$s', 'dotted-map-wordpress'),
                'invalid_color' => __('Please enter a valid hex color code', 'dotted-map-wordpress'),
                'invalid_latitude' => __('Latitude must be between -90 and 90', 'dotted-map-wordpress'),
                'invalid_longitude' => __('Longitude must be between -180 and 180', 'dotted-map-wordpress'),
                'invalid_url' => __('Enter a full http:// or https:// address', 'dotted-map-wordpress'),
                'pin_label_required' => __('A pin with a link needs a label', 'dotted-map-wordpress'),
                'preview' => __('Map preview', 'dotted-map-wordpress')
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

                    <tr>
                        <th scope="row" id="dotted-map-pins-heading"><?php _e('Pins', 'dotted-map-wordpress'); ?></th>
                        <td>
                            <p class="description" id="dotted-map-pins-help"><?php _e('A pin marks a place on the map. Its label shows on hover and focus; a pin with a link (http or https only) needs a label.', 'dotted-map-wordpress'); ?></p>
                            <table class="dotted-map-pins widefat" aria-labelledby="dotted-map-pins-heading" aria-describedby="dotted-map-pins-help">
                                <thead>
                                    <tr>
                                        <th scope="col"><?php _e('Latitude', 'dotted-map-wordpress'); ?></th>
                                        <th scope="col"><?php _e('Longitude', 'dotted-map-wordpress'); ?></th>
                                        <th scope="col"><?php _e('Label', 'dotted-map-wordpress'); ?></th>
                                        <th scope="col"><?php _e('Link', 'dotted-map-wordpress'); ?></th>
                                        <th scope="col"><?php _e('Color', 'dotted-map-wordpress'); ?></th>
                                        <th scope="col"><span class="screen-reader-text"><?php _e('Actions', 'dotted-map-wordpress'); ?></span></th>
                                    </tr>
                                </thead>
                                <tbody id="dotted-map-pins-rows">
                                    <?php
                                    foreach ((is_array($map['pins']) ? $map['pins'] : array()) as $pin) {
                                        $this->pin_row(is_array($pin) ? $pin : array());
                                    }
                                    ?>
                                </tbody>
                            </table>
                            <template id="dotted-map-pin-template"><?php $this->pin_row(array()); ?></template>
                            <p><button type="button" class="button" id="add-pin"><?php _e('Add pin', 'dotted-map-wordpress'); ?></button></p>
                        </td>
                    </tr>
                </table>
                
                <div class="dotted-map-preview-container">
                    <h3><?php _e('Preview', 'dotted-map-wordpress'); ?></h3>
                    <div id="map-preview" aria-live="polite" style="border: 1px solid #ddd; padding: 20px; background: #f9f9f9;">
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
     * Bounds of the cache duration, in seconds: one minute to 30 days
     */
    const CACHE_DURATION_MIN = 60;
    const CACHE_DURATION_MAX = 2592000;

    /**
     * The nine settings on the Settings page. 'config' names the map config
     * key whose validate_config() rule the setting uses.
     */
    private static function setting_fields() {
        return array(
            'default_width' => array('label' => __('Default Width', 'dotted-map-wordpress'), 'config' => 'width', 'type' => 'int', 'default' => 800),
            'default_height' => array('label' => __('Default Height', 'dotted-map-wordpress'), 'config' => 'height', 'type' => 'int', 'default' => 400),
            'default_grid' => array('label' => __('Default Grid', 'dotted-map-wordpress'), 'config' => 'grid', 'type' => 'string', 'default' => 'vertical'),
            'default_shape' => array('label' => __('Default Shape', 'dotted-map-wordpress'), 'config' => 'shape', 'type' => 'string', 'default' => 'circle'),
            'default_color' => array('label' => __('Default Dot Color', 'dotted-map-wordpress'), 'config' => 'color', 'type' => 'string', 'default' => '#333333'),
            'default_background_color' => array('label' => __('Default Background Color', 'dotted-map-wordpress'), 'config' => 'backgroundColor', 'type' => 'string', 'default' => '#ffffff'),
            'default_radius' => array('label' => __('Default Dot Radius', 'dotted-map-wordpress'), 'config' => 'radius', 'type' => 'float', 'default' => 2),
            'enable_cache' => array('label' => __('Enable Cache', 'dotted-map-wordpress'), 'config' => null, 'type' => 'bool', 'default' => 1),
            'cache_duration' => array('label' => __('Cache Duration', 'dotted-map-wordpress'), 'config' => null, 'type' => 'int', 'default' => 3600)
        );
    }

    /**
     * Validate submitted settings.
     *
     * @param array $input   Submitted values, already unslashed. A missing key keeps
     *                       its current value, except enable_cache (an unticked checkbox).
     * @param array $current The stored values.
     * @return array 'values': the values to store, with each rejected one kept at its
     *               current value; 'errors': one message per rejected value.
     */
    public static function sanitize_settings($input, $current) {
        $values = $current;
        $errors = array();

        foreach (self::setting_fields() as $key => $field) {
            if ($field['type'] === 'bool') {
                $values[$key] = empty($input[$key]) ? 0 : 1;
                continue;
            }

            if (!array_key_exists($key, $input)) {
                continue;
            }

            $raw = is_scalar($input[$key]) ? trim((string) $input[$key]) : '';

            if ($key === 'cache_duration') {
                $valid = preg_match('/^\d+$/', $raw) && (int) $raw >= self::CACHE_DURATION_MIN && (int) $raw <= self::CACHE_DURATION_MAX;
                /* translators: 1: minimum seconds, 2: maximum seconds */
                $error = $valid ? '' : sprintf(__('Cache duration must be between %1$d and %2$d seconds', 'dotted-map-wordpress'), self::CACHE_DURATION_MIN, self::CACHE_DURATION_MAX);
            } else {
                $error = Dotted_Map_WP_Frontend::validate_config_value($field['config'], $raw);
            }

            if ($error !== '') {
                /* translators: 1: setting name, 2: what is wrong with the value */
                $errors[] = sprintf(__('%1$s: %2$s. The saved value was kept.', 'dotted-map-wordpress'), $field['label'], $error);
                continue;
            }

            if ($field['type'] === 'int') {
                $values[$key] = (int) $raw;
            } elseif ($field['type'] === 'float') {
                $values[$key] = (float) $raw;
            } else {
                $values[$key] = $raw;
            }
        }

        return array('values' => $values, 'errors' => $errors);
    }

    /**
     * The stored settings
     */
    private function get_settings() {
        $settings = array();
        foreach (self::setting_fields() as $key => $field) {
            $settings[$key] = get_option('dotted_map_wp_' . $key, $field['default']);
        }
        return $settings;
    }

    /**
     * One row of the pins table: a saved pin, or an empty row for the "Add pin" template
     */
    private function pin_row($pin) {
        $data = isset($pin['data']) && is_array($pin['data']) ? $pin['data'] : array();
        $color = $pin['svgOptions']['color'] ?? '';
        $fields = array(
            'lat' => array(__('Latitude', 'dotted-map-wordpress'), 'number', $pin['lat'] ?? '', ' step="any" min="-90" max="90"'),
            'lng' => array(__('Longitude', 'dotted-map-wordpress'), 'number', $pin['lng'] ?? '', ' step="any" min="-180" max="180"'),
            'label' => array(__('Label', 'dotted-map-wordpress'), 'text', $data['label'] ?? '', ' maxlength="' . self::PIN_LABEL_MAX . '"'),
            'url' => array(__('Link', 'dotted-map-wordpress'), 'url', $data['url'] ?? '', ' placeholder="https://"'),
            'color' => array(__('Color', 'dotted-map-wordpress'), 'text', is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : self::PIN_DEFAULT_COLOR, ' maxlength="7"'),
        );
        echo '<tr class="dotted-map-pin-row">';
        foreach ($fields as $key => $field) {
            $value = is_scalar($field[2]) ? (string) $field[2] : '';
            echo '<td><input type="' . $field[1] . '" class="pin-' . $key . '" aria-label="' . esc_attr($field[0]) . '" value="' . esc_attr($value) . '"' . $field[3] . '></td>';
        }
        echo '<td><button type="button" class="button-link remove-pin">' . esc_html(__('Remove pin', 'dotted-map-wordpress')) . '</button></td>';
        echo '</tr>';
    }

    /**
     * Settings page
     */
    public function settings_page() {
        $notices = array();
        if (isset($_POST['save_settings'])) {
            $notices = $this->save_settings();
        }

        $settings = $this->get_settings();
        ?>
        <div class="wrap">
            <h1><?php _e('Dotted Maps Settings', 'dotted-map-wordpress'); ?></h1>

            <?php foreach ($notices as $notice): ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?>" role="<?php echo $notice['type'] === 'success' ? 'status' : 'alert'; ?>"><p><?php echo esc_html($notice['message']); ?></p></div>
            <?php endforeach; ?>

            <form method="post" action="">
                <?php wp_nonce_field('dotted_map_settings_nonce', 'dotted_map_settings_nonce'); ?>

                <h2><?php _e('Default Settings', 'dotted-map-wordpress'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="default_width"><?php _e('Default display width (px)', 'dotted-map-wordpress'); ?></label></th>
                        <td><input type="number" id="default_width" name="default_width" value="<?php echo esc_attr($settings['default_width']); ?>" min="100" max="2000"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_height"><?php _e('Default display height (px)', 'dotted-map-wordpress'); ?></label></th>
                        <td><input type="number" id="default_height" name="default_height" value="<?php echo esc_attr($settings['default_height']); ?>" min="100" max="2000"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_grid"><?php _e('Default Grid', 'dotted-map-wordpress'); ?></label></th>
                        <td>
                            <select id="default_grid" name="default_grid">
                                <option value="vertical" <?php selected($settings['default_grid'], 'vertical'); ?>><?php _e('Vertical', 'dotted-map-wordpress'); ?></option>
                                <option value="diagonal" <?php selected($settings['default_grid'], 'diagonal'); ?>><?php _e('Diagonal', 'dotted-map-wordpress'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_shape"><?php _e('Default Shape', 'dotted-map-wordpress'); ?></label></th>
                        <td>
                            <select id="default_shape" name="default_shape">
                                <option value="circle" <?php selected($settings['default_shape'], 'circle'); ?>><?php _e('Circle', 'dotted-map-wordpress'); ?></option>
                                <option value="hexagon" <?php selected($settings['default_shape'], 'hexagon'); ?>><?php _e('Hexagon', 'dotted-map-wordpress'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_color"><?php _e('Default Dot Color', 'dotted-map-wordpress'); ?></label></th>
                        <td><input type="text" id="default_color" name="default_color" value="<?php echo esc_attr($settings['default_color']); ?>" class="color-picker"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_background_color"><?php _e('Default Background Color', 'dotted-map-wordpress'); ?></label></th>
                        <td><input type="text" id="default_background_color" name="default_background_color" value="<?php echo esc_attr($settings['default_background_color']); ?>" class="color-picker"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="default_radius"><?php _e('Default Dot Radius', 'dotted-map-wordpress'); ?></label></th>
                        <td><input type="number" id="default_radius" name="default_radius" value="<?php echo esc_attr($settings['default_radius']); ?>" min="0.1" max="10" step="0.1"></td>
                    </tr>
                </table>

                <h2><?php _e('Cache', 'dotted-map-wordpress'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Enable Cache', 'dotted-map-wordpress'); ?></th>
                        <td>
                            <label for="enable_cache">
                                <input type="checkbox" id="enable_cache" name="enable_cache" value="1" <?php checked((bool) $settings['enable_cache']); ?>>
                                <?php _e('Cache rendered maps for shortcodes', 'dotted-map-wordpress'); ?>
                            </label>
                            <p class="description"><?php _e('The public render endpoint and the All Maps previews always use the cache.', 'dotted-map-wordpress'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="cache_duration"><?php _e('Cache Duration', 'dotted-map-wordpress'); ?></label></th>
                        <td>
                            <input type="number" id="cache_duration" name="cache_duration" value="<?php echo esc_attr($settings['cache_duration']); ?>" min="<?php echo esc_attr(self::CACHE_DURATION_MIN); ?>" max="<?php echo esc_attr(self::CACHE_DURATION_MAX); ?>">
                            <?php _e('seconds', 'dotted-map-wordpress'); ?>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <input type="submit" name="save_settings" class="button-primary" value="<?php esc_attr_e('Save Settings', 'dotted-map-wordpress'); ?>">
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Save settings
     *
     * @return array Notices to show, each array('type' => ..., 'message' => ...).
     */
    private function save_settings() {
        $nonce = isset($_POST['dotted_map_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['dotted_map_settings_nonce'])) : '';

        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'dotted_map_settings_nonce')) {
            return array(array(
                'type' => 'error',
                'message' => __('Security check failed, so the settings were not saved. Reload the page and try again.', 'dotted-map-wordpress')
            ));
        }

        $input = array();
        foreach (array_keys(self::setting_fields()) as $key) {
            if (isset($_POST[$key])) {
                $input[$key] = sanitize_text_field(wp_unslash($_POST[$key]));
            }
        }

        $result = self::sanitize_settings($input, $this->get_settings());

        foreach ($result['values'] as $key => $value) {
            update_option('dotted_map_wp_' . $key, $value);
        }

        if (empty($result['errors'])) {
            return array(array('type' => 'success', 'message' => __('Settings saved successfully!', 'dotted-map-wordpress')));
        }

        $notices = array();
        foreach ($result['errors'] as $error) {
            $notices[] = array('type' => 'error', 'message' => $error);
        }
        $notices[] = array('type' => 'warning', 'message' => __('The other settings were saved.', 'dotted-map-wordpress'));

        return $notices;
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
     * Read the pins the edit form posts as a JSON array of
     * { lat, lng, label, url, color }. Returns array($pins, $errors), with each pin
     * in the shape generate-map.js renders: { lat, lng, svgOptions: { color },
     * data: { label, url } }. Labels are plain text, links absolute http(s) URLs.
     */
    private function pins_from_request() {
        $raw = isset($_POST['pins']) ? (string) wp_unslash($_POST['pins']) : '';
        if (trim($raw) === '') {
            return array(array(), array());
        }

        $posted = json_decode($raw, true);
        if (!is_array($posted) || ($posted && array_keys($posted) !== range(0, count($posted) - 1))) {
            return array(array(), array(__('Pins could not be read.', 'dotted-map-wordpress')));
        }
        if (count($posted) > self::MAX_PINS) {
            return array(array(), array(sprintf(__('A map can have at most %d pins.', 'dotted-map-wordpress'), self::MAX_PINS)));
        }

        $pins = array();
        $errors = array();
        foreach ($posted as $index => $pin) {
            $number = $index + 1;
            if (!is_array($pin)) {
                $errors[] = sprintf(__('Pin %d could not be read.', 'dotted-map-wordpress'), $number);
                continue;
            }

            $lat = $pin['lat'] ?? null;
            $lng = $pin['lng'] ?? null;
            if (!is_numeric($lat) || $lat < -90 || $lat > 90) {
                $errors[] = sprintf(__('Pin %d: latitude must be a number between -90 and 90.', 'dotted-map-wordpress'), $number);
            }
            if (!is_numeric($lng) || $lng < -180 || $lng > 180) {
                $errors[] = sprintf(__('Pin %d: longitude must be a number between -180 and 180.', 'dotted-map-wordpress'), $number);
            }

            $label = is_string($pin['label'] ?? null) ? sanitize_text_field($pin['label']) : '';
            if ((function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') : strlen($label)) > self::PIN_LABEL_MAX) {
                $errors[] = sprintf(__('Pin %1$d: the label can be at most %2$d characters.', 'dotted-map-wordpress'), $number, self::PIN_LABEL_MAX);
            }

            $url = is_string($pin['url'] ?? null) ? trim($pin['url']) : '';
            if ($url !== '' && !$this->is_http_url($url)) {
                $errors[] = sprintf(__('Pin %d: the link must be a full http:// or https:// address.', 'dotted-map-wordpress'), $number);
            } elseif ($url !== '' && $label === '') {
                $errors[] = sprintf(__('Pin %d: a pin with a link needs a label, which names the link for screen readers.', 'dotted-map-wordpress'), $number);
            }

            $color = is_string($pin['color'] ?? null) ? trim($pin['color']) : '';
            if ($color === '') {
                $color = self::PIN_DEFAULT_COLOR;
            } elseif (!preg_match('/^#[0-9a-fA-F]{6}\z/', $color)) {
                $errors[] = sprintf(__('Pin %d: the color must be a hex color code like #d63638.', 'dotted-map-wordpress'), $number);
            }

            $pins[] = array(
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'svgOptions' => array('color' => $color),
                'data' => array('label' => $label, 'url' => $url)
            );
        }

        return $errors ? array(array(), $errors) : array($pins, array());
    }

    /**
     * Whether a link is an absolute http(s) URL with a host and nothing a browser
     * would strip or reinterpret (whitespace, quotes, angle brackets)
     */
    private function is_http_url($url) {
        if (preg_match('/[\s"\'<>\\\\]/', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, array('http', 'https'), true) && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    /**
     * Send a JSON error and return false when the config is not one the form allows.
     * Status 200, so admin.js's success handler shows the reasons.
     */
    private function check_config($config, $pin_errors = array()) {
        $errors = array_merge(dotted_map_wordpress()->frontend->validate_config($config), $pin_errors);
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
        
        list($pins, $pin_errors) = $this->pins_from_request();

        $map_data = array(
            'id' => intval($_POST['map_id'] ?? 0),
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'description' => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'config' => $this->config_from_request(),
            'pins' => $pins
        );
        
        if (!$this->check_config($map_data['config'], $pin_errors)) {
            return;
        }

        // The SVG admin.js rendered from these settings in the browser
        $map_data['svg'] = $this->svg_from_request();
        if ($map_data['svg'] === '') {
            return;
        }

        $old_map = $map_data['id'] > 0 ? $this->database->get_map($map_data['id']) : null;

        $result = $this->database->save_map($map_data);

        if ($result) {
            // The old config's cached SVG is stale now
            if ($old_map) {
                $this->frontend->clear_map_cache($old_map);
            }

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
        $map = $this->database->get_map($map_id);
        $result = $this->database->delete_map($map_id);

        if ($result) {
            if ($map) {
                $this->frontend->clear_map_cache($map);
            }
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
     * The posted SVG, sanitised (Dotted_Map_WP_Svg::sanitize). When it is missing
     * or not a map SVG, sends a JSON error and returns ''.
     */
    private function svg_from_request() {
        $svg = Dotted_Map_WP_Svg::sanitize(isset($_POST['svg']) ? (string) wp_unslash($_POST['svg']) : '');
        if ($svg === '') {
            wp_send_json_error(__('The map was not drawn in your browser, so it was not saved. Reload the page and try again.', 'dotted-map-wordpress'));
        }
        return $svg;
    }

    /**
     * AJAX: Save the SVG admin.js rendered for a saved map that had none: a map
     * saved before the SVG was stored with the map, on its card's first view
     */
    public function ajax_store_svg() {
        if (!$this->verify_ajax_request()) {
            return;
        }

        $map_id = intval($_POST['map_id'] ?? 0);
        $map = $map_id > 0 ? $this->database->get_map($map_id) : null;
        if (!$map) {
            wp_send_json_error(__('Map not found', 'dotted-map-wordpress'));
            return;
        }

        $svg = $this->svg_from_request();
        if ($svg === '') {
            return;
        }

        if ($this->database->save_svg($map_id, $svg)) {
            $this->frontend->clear_map_cache($map);
            wp_send_json_success();
        } else {
            wp_send_json_error(__('Failed to save map', 'dotted-map-wordpress'));
        }
    }

    /**
     * AJAX: Preview of a saved map for its card on the All Maps page: the saved
     * SVG, or the map's config and pins when it has none, for admin.js to render
     * in the browser and save with ajax_store_svg.
     */
    public function ajax_card_preview() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'dotted_map_nonce')) {
            wp_send_json_error(__('Security check failed', 'dotted-map-wordpress'), 403);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('You do not have permission to do that.', 'dotted-map-wordpress'), 403);
        }

        $map_id = isset($_POST['map_id']) ? intval($_POST['map_id']) : 0;
        $map = $map_id > 0 ? $this->database->get_map($map_id) : null;

        if (!$map) {
            wp_send_json_error(__('Map not found', 'dotted-map-wordpress'));
        }

        $svg = $this->frontend->get_map_preview_svg($map);
        if ($svg !== '') {
            wp_send_json_success(array('svg' => $svg));
            return;
        }
        wp_send_json_success(array('svg' => '', 'config' => $map['config'], 'pins' => is_array($map['pins']) ? $map['pins'] : array()));
    }
}