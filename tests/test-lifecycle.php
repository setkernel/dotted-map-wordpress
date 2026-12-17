<?php
/**
 * Plugin lifecycle (setkernel/dotted-map-wordpress#17):
 * - uninstall.php drops the table and removes the options and cached SVGs, on every site of a network;
 * - the upgrade check runs create_tables() only when the stored schema version is older;
 * - deleting a map clears that map's cached SVGs and no other map's.
 *
 * Run: php tests/test-lifecycle.php
 */

// create_tables() loads ABSPATH . 'wp-admin/includes/upgrade.php' for dbDelta(): give it an empty one.
$abspath = sys_get_temp_dir() . '/dotted-map-lifecycle-' . getmypid() . '/';
@mkdir($abspath . 'wp-admin/includes', 0777, true);
file_put_contents($abspath . 'wp-admin/includes/upgrade.php', "<?php\n");
define('ABSPATH', $abspath);
define('ARRAY_A', 'ARRAY_A');

class Fake_WPDB {
    public $prefix = 'wp_';
    public $options = 'wp_options';
    public $queries = array();
    public $deleted_rows = array();
    public function query($sql) { $this->queries[] = $sql; return 1; }
    public function prepare($query, ...$args) {
        $args = isset($args[0]) && is_array($args[0]) ? $args[0] : $args;
        $query = str_replace(array('%d', '%s'), array('%s', "'%s'"), $query);
        return vsprintf($query, $args);
    }
    public function esc_like($text) { return addcslashes($text, '_%\\'); }
    public function get_charset_collate() { return ''; }
    public function delete($table, $where, $format = null) { $this->deleted_rows[] = array($table, $where); return 1; }
}

$GLOBALS['wpdb'] = new Fake_WPDB();
$GLOBALS['options'] = array();
$GLOBALS['dbdelta'] = array();
$GLOBALS['deleted_transients'] = array();
$GLOBALS['multisite'] = false;
$GLOBALS['blog_stack'] = array();

function get_option($name, $default = false) {
    $key = $GLOBALS['wpdb']->prefix . $name;
    return array_key_exists($key, $GLOBALS['options']) ? $GLOBALS['options'][$key] : $default;
}
function add_option($name, $value) {
    $key = $GLOBALS['wpdb']->prefix . $name;
    if (!array_key_exists($key, $GLOBALS['options'])) {
        $GLOBALS['options'][$key] = $value;
    }
    return true;
}
function update_option($name, $value) { $GLOBALS['options'][$GLOBALS['wpdb']->prefix . $name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['options'][$GLOBALS['wpdb']->prefix . $name]); return true; }
function delete_transient($name) { $GLOBALS['deleted_transients'][] = $name; return true; }
function dbDelta($sql) { $GLOBALS['dbdelta'][] = $sql; return array(); }
function wp_cache_flush() { return true; }
function is_multisite() { return $GLOBALS['multisite']; }
function get_sites($args) { return array(1, 2); }
function switch_to_blog($id) {
    $GLOBALS['blog_stack'][] = $GLOBALS['wpdb']->prefix;
    $GLOBALS['wpdb']->prefix = $id == 1 ? 'wp_' : 'wp_' . $id . '_';
    $GLOBALS['wpdb']->options = $GLOBALS['wpdb']->prefix . 'options';
}
function restore_current_blog() {
    $GLOBALS['wpdb']->prefix = array_pop($GLOBALS['blog_stack']);
    $GLOBALS['wpdb']->options = $GLOBALS['wpdb']->prefix . 'options';
}

$plugin_dir = dirname(__DIR__);
require $plugin_dir . '/includes/class-dotted-map-wp-database.php';

$failures = array();
$check = function ($ok, $message) use (&$failures) {
    if (!$ok) {
        $failures[] = $message;
    }
};
$has_query = function ($needle) {
    foreach ($GLOBALS['wpdb']->queries as $sql) {
        if (strpos($sql, $needle) !== false) {
            return true;
        }
    }
    return false;
};

$plugin_options = array(
    'dotted_map_wp_version', 'dotted_map_wp_db_version', 'dotted_map_wp_default_width',
    'dotted_map_wp_default_height', 'dotted_map_wp_default_grid', 'dotted_map_wp_default_shape',
    'dotted_map_wp_default_color', 'dotted_map_wp_default_background_color', 'dotted_map_wp_default_radius',
    'dotted_map_wp_enable_cache', 'dotted_map_wp_cache_duration', 'dotted_map_wp_admin_notices',
);
$seed_options = function ($prefix) use ($plugin_options) {
    foreach ($plugin_options as $name) {
        $GLOBALS['options'][$prefix . $name] = 'x';
    }
    $GLOBALS['options'][$prefix . 'blogname'] = 'keep me';
};

// --- Upgrade check ---------------------------------------------------------
$database = new Dotted_Map_WP_Database();

$check($database->maybe_upgrade() === true, 'maybe_upgrade() did not upgrade a site with no stored schema version');
$check(count($GLOBALS['dbdelta']) === 1 && strpos($GLOBALS['dbdelta'][0], 'CREATE TABLE wp_dotted_maps') !== false,
    'maybe_upgrade() did not run dbDelta on wp_dotted_maps for a site with no stored schema version');
$check(isset($GLOBALS['dbdelta'][0]) && strpos($GLOBALS['dbdelta'][0], 'svg longtext') !== false,
    'the table has no svg column for the SVG saved with each map (#33)');
$check(get_option('dotted_map_wp_db_version') === Dotted_Map_WP_Database::DB_VERSION,
    'maybe_upgrade() did not store the current schema version');

$GLOBALS['dbdelta'] = array();
$check($database->maybe_upgrade() === false, 'maybe_upgrade() upgraded a site already on the current schema');
$check(count($GLOBALS['dbdelta']) === 0, 'maybe_upgrade() ran dbDelta on a site already on the current schema');

update_option('dotted_map_wp_db_version', '0.9');
$check($database->maybe_upgrade() === true && count($GLOBALS['dbdelta']) === 1,
    'maybe_upgrade() did not run dbDelta for an older stored schema version');

// --- Deleting a map clears its cached SVGs, and only its own ----------------
$GLOBALS['wpdb']->queries = array();
$database->delete_map(7);
$check(count($GLOBALS['wpdb']->deleted_rows) === 1 && $GLOBALS['wpdb']->deleted_rows[0][1] === array('id' => 7),
    'delete_map(7) did not delete row 7');
$check($has_query("'\\_transient\\_dotted\\_map\\_7\\_%'"),
    "delete_map(7) did not delete the _transient_dotted_map_7_* rows:\n  " . implode("\n  ", $GLOBALS['wpdb']->queries));
$check($has_query("'\\_transient\\_timeout\\_dotted\\_map\\_7\\_%'"),
    'delete_map(7) did not delete the _transient_timeout_dotted_map_7_* rows');
$check(!$has_query("'\\_transient\\_dotted\\_map\\_%'"), 'delete_map(7) cleared the cached SVGs of every map');

// --- Uninstall, single site ------------------------------------------------
$GLOBALS['options'] = array();
$GLOBALS['wpdb']->queries = array();
$seed_options('wp_');
define('WP_UNINSTALL_PLUGIN', 'dotted-map-wordpress/dotted-map-wordpress.php');
include $plugin_dir . '/uninstall.php';

$check($has_query('DROP TABLE IF EXISTS wp_dotted_maps'), 'uninstall did not drop wp_dotted_maps');
$check($has_query("wp_options WHERE option_name LIKE '\\_transient\\_dotted\\_map\\_%'"),
    'uninstall did not delete the _transient_dotted_map_* rows');
$check($has_query("wp_options WHERE option_name LIKE '\\_transient\\_timeout\\_dotted\\_map\\_%'"),
    'uninstall did not delete the _transient_timeout_dotted_map_* rows');
foreach ($plugin_options as $name) {
    $check(!array_key_exists('wp_' . $name, $GLOBALS['options']), "uninstall left the option $name");
}
$check(isset($GLOBALS['options']['wp_blogname']), 'uninstall deleted an option that is not the plugin\'s');

// --- Uninstall, multisite: every site ---------------------------------------
$GLOBALS['options'] = array();
$GLOBALS['wpdb']->queries = array();
$GLOBALS['multisite'] = true;
$seed_options('wp_');
$seed_options('wp_2_');
include $plugin_dir . '/uninstall.php';

foreach (array('wp_', 'wp_2_') as $prefix) {
    $check($has_query("DROP TABLE IF EXISTS {$prefix}dotted_maps"), "network uninstall did not drop {$prefix}dotted_maps");
    $check($has_query("{$prefix}options WHERE option_name LIKE '\\_transient\\_dotted\\_map\\_%'"),
        "network uninstall did not delete the cached SVGs in {$prefix}options");
    foreach ($plugin_options as $name) {
        $check(!array_key_exists($prefix . $name, $GLOBALS['options']), "network uninstall left {$prefix}{$name}");
    }
}
$check($GLOBALS['wpdb']->prefix === 'wp_', 'network uninstall did not restore the current blog');

@unlink($abspath . 'wp-admin/includes/upgrade.php');
@rmdir($abspath . 'wp-admin/includes');
@rmdir($abspath . 'wp-admin');
@rmdir($abspath);

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: uninstall cleans every site, the upgrade check runs dbDelta once, deleting a map clears its cache\n";
