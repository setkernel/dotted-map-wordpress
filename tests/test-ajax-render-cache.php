<?php
/**
 * The public (nopriv) render endpoint must not let anonymous requests each cost
 * a render (setkernel/dotted-map-wordpress#8). Since #33 nothing renders on the
 * server: with caching off in settings, the endpoint and the shortcode both
 * serve the SVG saved with the map, every time, and write no cache.
 *
 * Run: php tests/test-ajax-render-cache.php
 */

define('ABSPATH', __DIR__ . '/');

$GLOBALS['transients'] = array();
$GLOBALS['sent'] = array();

function __($text, $domain = null) { return $text; }
function get_option($name, $default = false) {
    return $name === 'dotted_map_wp_enable_cache' ? false : $default;
}
function get_transient($key) {
    return array_key_exists($key, $GLOBALS['transients']) ? $GLOBALS['transients'][$key] : false;
}
function set_transient($key, $value, $expiration = 0) {
    $GLOBALS['transients'][$key] = $value;
    return true;
}
function wp_verify_nonce($nonce, $action) { return 1; }
function wp_send_json_success($data) { $GLOBALS['sent'][] = $data; }
function wp_send_json_error($data) { $GLOBALS['sent'][] = $data; }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function esc_attr($text) { return $text; }
function esc_html($text) { return $text; }

require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

$saved = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="1" cy="2" r="0.4"/></svg>';
$map = array('id' => 7, 'config' => array('width' => 800, 'height' => 400), 'pins' => array(), 'svg' => $saved);
$database = new class($map) {
    private $map;
    public function __construct($map) { $this->map = $map; }
    public function get_map($id) { return $this->map; }
};

$class = new ReflectionClass('Dotted_Map_WP_Frontend');
$frontend = $class->newInstanceWithoutConstructor();
$property = new ReflectionProperty('Dotted_Map_WP_Frontend', 'database');
$property->setAccessible(true);
$property->setValue($frontend, $database);

$_POST = array('nonce' => 'n', 'map_id' => '7');

$failures = array();

for ($i = 0; $i < 3; $i++) {
    $frontend->ajax_render_map();
}
$served = 0;
foreach ($GLOBALS['sent'] as $data) {
    if (is_array($data) && strpos($data['svg'] ?? '', '<circle cx="1" cy="2" r="0.4"/>') !== false && $data['status'] === 'ok') {
        $served++;
    }
}
if ($served !== 3) {
    $failures[] = "ajax_render_map served the saved SVG $served times in 3 calls with caching off, expected 3: " . json_encode($GLOBALS['sent']);
}

for ($i = 0; $i < 3; $i++) {
    $html = $frontend->render_shortcode(array('id' => '7', 'cache' => 'false'));
    if (strpos($html, '<circle cx="1" cy="2" r="0.4"/>') === false) {
        $failures[] = 'render_shortcode did not serve the saved SVG: ' . $html;
    }
}

if ($GLOBALS['transients']) {
    $failures[] = 'serving a saved map wrote the cache: ' . implode(', ', array_keys($GLOBALS['transients']));
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: the public endpoint and the shortcode serve the saved SVG, with caching off, and render nothing\n";
