<?php
/**
 * Database handler for Dotted Map WordPress plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP_Database {
    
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
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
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
     * Save map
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
        
        if (isset($data['id']) && $data['id'] > 0) {
            // Update existing map
            $result = $wpdb->update(
                $this->table_name,
                $map_data,
                array('id' => intval($data['id'])),
                array('%s', '%s', '%s', '%s', '%s'),
                array('%d')
            );
            
            return $result !== false ? intval($data['id']) : false;
        } else {
            // Insert new map
            $map_data['created_at'] = current_time('mysql');
            
            $result = $wpdb->insert(
                $this->table_name,
                $map_data,
                array('%s', '%s', '%s', '%s', '%s', '%s')
            );
            
            return $result !== false ? $wpdb->insert_id : false;
        }
    }
    
    /**
     * Delete map
     */
    public function delete_map($id) {
        global $wpdb;
        
        return $wpdb->delete(
            $this->table_name,
            array('id' => intval($id)),
            array('%d')
        );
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