<?php
/**
 * Runs when the plugin is deleted from Plugins > Installed Plugins.
 * Drops the maps table and removes the plugin's options and cached SVGs,
 * on every site of a multisite network.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/includes/class-dotted-map-wp-database.php';

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $dotted_map_site_id) {
        switch_to_blog($dotted_map_site_id);
        Dotted_Map_WP_Database::uninstall_site();
        restore_current_blog();
    }
} else {
    Dotted_Map_WP_Database::uninstall_site();
}

// Transients kept in a persistent object cache are not in the options table
wp_cache_flush();
