<?php
/**
 * The public (nopriv) render endpoint must serve from the transient cache even
 * when caching is off in settings, so anonymous requests cannot each cost a
 * multi-second render (setkernel/dotted-map-wordpress#8). The shortcode path
 * must still honour the setting.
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

class Counting_Frontend extends Dotted_Map_WP_Frontend {
    public $renders = 0;
    public function generate_map_svg($config, $pins = array()) {
        $this->renders++;
        return '<svg></svg>';
    }
}

$map = array('id' => 7, 'config' => array('width' => 800, 'height' => 400), 'pins' => array());
$database = new class($map) {
    private $map;
    public function __construct($map) { $this->map = $map; }
    public function get_map($id) { return $this->map; }
};

$class = new ReflectionClass('Counting_Frontend');
$frontend = $class->newInstanceWithoutConstructor();
$property = new ReflectionProperty('Dotted_Map_WP_Frontend', 'database');
$property->setAccessible(true);
$property->setValue($frontend, $database);

$_POST = array('nonce' => 'n', 'map_id' => '7');

$failures = array();

for ($i = 0; $i < 3; $i++) {
    $frontend->ajax_render_map();
}
if ($frontend->renders !== 1) {
    $failures[] = "ajax_render_map rendered {$frontend->renders} times in 3 calls with caching off, expected 1";
}

$GLOBALS['transients'] = array();
$frontend->renders = 0;
for ($i = 0; $i < 3; $i++) {
    $frontend->render_shortcode(array('id' => '7'));
}
if ($frontend->renders !== 3) {
    $failures[] = "render_shortcode rendered {$frontend->renders} times in 3 calls with caching off, expected 3";
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: ajax render is cached with the setting off; shortcode still honours it\n";
