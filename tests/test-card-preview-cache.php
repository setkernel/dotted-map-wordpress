<?php
/**
 * The All Maps cards show the SVG saved with the map, so opening the page starts
 * no render (setkernel/dotted-map-wordpress#18, #33). A map saved before the SVG
 * was stored gets no preview from the server, so admin.js draws and saves it.
 * Clearing a map drops its cached server renders.
 *
 * Run: php tests/test-card-preview-cache.php
 */

define('ABSPATH', __DIR__ . '/');

$GLOBALS['transients'] = array();

class Fake_WPDB {
    public $options = 'wp_options';
    public $queries = array();
    public function query($sql) { $this->queries[] = $sql; return 1; }
    public function prepare($query, ...$args) { return vsprintf(str_replace('%s', "'%s'", $query), $args); }
    public function esc_like($text) { return addcslashes($text, '_%\\'); }
}
$GLOBALS['wpdb'] = new Fake_WPDB();

function __($text, $domain = null) { return $text; }
function get_option($name, $default = false) {
    return $name === 'dotted_map_wp_enable_cache' ? false : $default;
}
function get_transient($key) {
    return array_key_exists($key, $GLOBALS['transients']) ? $GLOBALS['transients'][$key] : false;
}
function set_transient($key, $value, $expiration = 0) { $GLOBALS['transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }

require dirname(__DIR__) . '/includes/class-dotted-map-wp-database.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

$frontend = (new ReflectionClass('Dotted_Map_WP_Frontend'))->newInstanceWithoutConstructor();
$map = array(
    'id' => 7,
    'config' => array('width' => 800, 'height' => 400, 'grid' => 'vertical', 'color' => '#333333'),
    'pins' => array(array('lat' => 1, 'lng' => 2)),
    'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="1" cy="1" r="0.4"/></svg>',
);

$failures = array();

if ($frontend->get_map_preview_svg($map) !== $map['svg']) {
    $failures[] = 'the card preview is not the saved SVG: ' . $frontend->get_map_preview_svg($map);
}
if ($GLOBALS['transients']) {
    $failures[] = 'the card preview wrote the cache: ' . implode(', ', array_keys($GLOBALS['transients']));
}

$old_map = $map;
unset($old_map['svg']);
if ($frontend->get_map_preview_svg($old_map) !== '') {
    $failures[] = 'a map with no saved SVG got a server preview (a placeholder), so admin.js would not draw it: ' . $frontend->get_map_preview_svg($old_map);
}

// A cached server render from before, then clearing the map drops it and sweeps map 7's rows
set_transient(Dotted_Map_WP_Frontend::cache_key($map), '<svg>full</svg>');
$frontend->clear_map_cache($map);
if ($GLOBALS['transients'] !== array()) {
    $failures[] = 'clear_map_cache() left: ' . implode(', ', array_keys($GLOBALS['transients']));
}
if (count($GLOBALS['wpdb']->queries) !== 2 || strpos($GLOBALS['wpdb']->queries[0], "'\\_transient\\_dotted\\_map\\_7\\_%'") === false) {
    $failures[] = "clear_map_cache() did not sweep map 7's rows:\n  " . implode("\n  ", $GLOBALS['wpdb']->queries);
}
if (strpos(Dotted_Map_WP_Frontend::cache_key($map), 'dotted_map_7_') !== 0) {
    $failures[] = 'the cache key does not start with dotted_map_7_, so deleting map 7 would not clear it';
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: card previews are the saved SVG; maps without one are left to admin.js; clearing a map drops its entries\n";
