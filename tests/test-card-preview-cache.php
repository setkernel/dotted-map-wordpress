<?php
/**
 * The All Maps cards render their preview once and then serve it from the
 * transient cache, even with caching off in settings, so opening the page
 * again starts no node process. Saving or deleting a map clears both its
 * cached SVGs (setkernel/dotted-map-wordpress#18).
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

class Counting_Frontend extends Dotted_Map_WP_Frontend {
    public $renders = array();
    public function generate_map_svg($config, $pins = array()) {
        $this->renders[] = $config;
        return '<svg></svg>';
    }
}

$frontend = (new ReflectionClass('Counting_Frontend'))->newInstanceWithoutConstructor();
$map = array(
    'id' => 7,
    'config' => array('width' => 800, 'height' => 400, 'grid' => 'vertical', 'color' => '#333333'),
    'pins' => array(array('lat' => 1, 'lng' => 2)),
);

$failures = array();

for ($i = 0; $i < 3; $i++) {
    $frontend->get_map_preview_svg($map);
}
if (count($frontend->renders) !== 1) {
    $failures[] = count($frontend->renders) . ' renders for 3 preview loads with caching off, expected 1';
} elseif ($frontend->renders[0]['width'] !== 200 || $frontend->renders[0]['height'] !== 120) {
    $failures[] = 'the preview was not rendered at 200x120';
}
foreach (array_keys($GLOBALS['transients']) as $key) {
    if (strpos($key, 'dotted_map_7_') !== 0) {
        $failures[] = "the preview cache key $key does not start with dotted_map_7_, so deleting map 7 would not clear it";
    }
}

// The shortcode's full-size entry, then clearing the map drops both entries.
set_transient(Dotted_Map_WP_Frontend::cache_key($map), '<svg>full</svg>');
$frontend->clear_map_cache($map);
if ($GLOBALS['transients'] !== array()) {
    $failures[] = 'clear_map_cache() left: ' . implode(', ', array_keys($GLOBALS['transients']));
}
if (count($GLOBALS['wpdb']->queries) !== 2 || strpos($GLOBALS['wpdb']->queries[0], "'\\_transient\\_dotted\\_map\\_7\\_%'") === false) {
    $failures[] = "clear_map_cache() did not sweep map 7's rows:\n  " . implode("\n  ", $GLOBALS['wpdb']->queries);
}

$frontend->get_map_preview_svg($map);
if (count($frontend->renders) !== 2) {
    $failures[] = 'the preview was not rendered again after its cache was cleared';
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: card previews render once, from the cache after; clearing a map drops its entries\n";
