<?php
/**
 * Database handler for Dotted Map WordPress plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP_Database {
    
    /**
     * Schema version. Raise it whenever create_tables() changes, so
     * maybe_upgrade() runs dbDelta on sites that update by copying files.
     */
    const DB_VERSION = '1.1.0';
    
    /**
     * Option that stores the schema version a site's table was built with
     */
    const DB_VERSION_OPTION = 'dotted_map_wp_db_version';
    
    /**
     * Table name for maps
     */
    private $table_name;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'dotted_maps';
    }
    
    /**
     * Create database tables
     */
    public function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE {$this->table_name} (
            id int(11) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            description text,
            config longtext NOT NULL,
            pins longtext,
            svg longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    /**
     * Create or update the table when the stored schema version is older than
     * DB_VERSION. Runs on plugins_loaded, for the current site.
     *
     * @return bool True when the schema was upgraded.
     */
    public function maybe_upgrade() {
        $installed = get_option(self::DB_VERSION_OPTION, '0');
        
        if (version_compare((string) $installed, self::DB_VERSION, '>=')) {
            return false;
        }
        
        $this->create_tables();
        $this->set_default_options();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
        
        return true;
    }
    
    /**
     * Names of every option the plugin stores, including retired ones
     */
    public static function option_names() {
        return array(
            'dotted_map_wp_version',
            self::DB_VERSION_OPTION,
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
    }
    
    /**
     * Delete cached SVGs (dotted_map_* transients) from the current site's
     * options table: one map's when $map_id is given, every map's otherwise.
     * Sites with a persistent object cache keep transients there instead; see
     * Dotted_Map_WP_Frontend::clear_map_cache() and wp_cache_flush().
     */
    public static function delete_cached_svgs($map_id = null) {
        global $wpdb;
        
        $key_prefix = 'dotted_map_' . ($map_id === null ? '' : intval($map_id) . '_');
        
        foreach (array('_transient_', '_transient_timeout_') as $option_prefix) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like($option_prefix . $key_prefix) . '%'
            ));
        }
    }
    
    /**
     * Remove everything the plugin stored on the current site: the maps
     * table, the options and the cached SVGs. Called by uninstall.php.
     */
    public static function uninstall_site() {
        global $wpdb;
        
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}dotted_maps");
        
        foreach (self::option_names() as $option) {
            delete_option($option);
        }
        
        self::delete_cached_svgs();
    }
    
    /**
     * Set default options
     */
    public function set_default_options() {
        $default_options = array(
            'default_width' => 800,
            'default_height' => 400,
            'default_grid' => 'vertical',
            'default_shape' => 'circle',
            'default_color' => '#333333',
            'default_background_color' => '#ffffff',
            'default_radius' => 2,
            'enable_cache' => true,
            'cache_duration' => 3600 // 1 hour
        );
        
        foreach ($default_options as $key => $value) {
            add_option('dotted_map_wp_' . $key, $value);
        }
    }
    
    /**
     * Get all maps
     */
    public function get_maps() {
        global $wpdb;
        
        $results = $wpdb->get_results(
            "SELECT * FROM {$this->table_name} ORDER BY created_at DESC",
            ARRAY_A
        );
        
        // Decode JSON fields
        foreach ($results as &$map) {
            $map['config'] = json_decode($map['config'], true);
            $map['pins'] = json_decode($map['pins'], true);
        }
        
        return $results;
    }
    
    /**
     * Get map by ID
     */
    public function get_map($id) {
        global $wpdb;
        
        $map = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table_name} WHERE id = %d", $id),
            ARRAY_A
        );
        
        if ($map) {
            $map['config'] = json_decode($map['config'], true);
            $map['pins'] = json_decode($map['pins'], true);
        }
        
        return $map;
    }
    
    /**
     * Save map. $data['svg'], when set, is the map's rendered SVG, already
     * sanitised (Dotted_Map_WP_Svg::sanitize); without it an update keeps the
     * stored SVG and an insert stores none.
     */
    public function save_map($data) {
        global $wpdb;

        $map_data = array(
            'name' => sanitize_text_field($data['name']),
            'description' => sanitize_textarea_field($data['description']),
            'config' => wp_json_encode($data['config']),
            'pins' => wp_json_encode($data['pins']),
            'updated_at' => current_time('mysql')
        );
        if (isset($data['svg']) && is_string($data['svg'])) {
            $map_data['svg'] = $data['svg'];
        }

        if (isset($data['id']) && $data['id'] > 0) {
            // Update existing map
            $result = $wpdb->update(
                $this->table_name,
                $map_data,
                array('id' => intval($data['id'])),
                array_fill(0, count($map_data), '%s'),
                array('%d')
            );

            return $result !== false ? intval($data['id']) : false;
        } else {
            // Insert new map
            $map_data['created_at'] = current_time('mysql');

            $result = $wpdb->insert(
                $this->table_name,
                $map_data,
                array_fill(0, count($map_data), '%s')
            );

            return $result !== false ? $wpdb->insert_id : false;
        }
    }

    /**
     * Store a map's rendered SVG, already sanitised, leaving the rest of the map as it is
     */
    public function save_svg($id, $svg) {
        global $wpdb;

        return $wpdb->update(
            $this->table_name,
            array('svg' => (string) $svg),
            array('id' => intval($id)),
            array('%s'),
            array('%d')
        ) !== false;
    }

    /**
     * Number of maps with no stored SVG: maps saved before the SVG was saved with
     * the map, until an admin screen renders them once (admin.js)
     */
    public function count_maps_without_svg() {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name} WHERE svg IS NULL OR svg = ''");
    }
    
    /**
     * Delete map
     */
    public function delete_map($id) {
        global $wpdb;
        
        $result = $wpdb->delete(
            $this->table_name,
            array('id' => intval($id)),
            array('%d')
        );
        
        self::delete_cached_svgs(intval($id));
        
        return $result;
    }
    
    /**
     * Get map count
     */
    public function get_map_count() {
        global $wpdb;
        
        return $wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name}");
    }
    
    /**
     * Search maps
     */
    public function search_maps($search_term) {
        global $wpdb;
        
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name} 
                WHERE name LIKE %s OR description LIKE %s 
                ORDER BY created_at DESC",
                '%' . $wpdb->esc_like($search_term) . '%',
                '%' . $wpdb->esc_like($search_term) . '%'
            ),
            ARRAY_A
        );
        
        // Decode JSON fields
        foreach ($results as &$map) {
            $map['config'] = json_decode($map['config'], true);
            $map['pins'] = json_decode($map['pins'], true);
        }
        
        return $results;
    }
}