<?php
/**
 * Server-side rendering through Dotted_Map_WP_Frontend, with the real
 * assets/js/generate-map.js (needs `node` on PATH and `npm ci`), for
 * setkernel/dotted-map-wordpress#15 and #16:
 * - a failed render is not cached, shows a failure placeholder, and logs
 *   generate-map.js's stderr and exit status when WP_DEBUG is on;
 * - maps filtered by alpha-2 country codes render;
 * - validate_config checks the country codes the library accepts;
 * - cache="false" only skips the cache for users who can manage_options;
 * - the public render endpoint handles missing fields without notices.
 *
 * Run: php tests/test-server-render.php
 */

define('ABSPATH', __DIR__ . '/');
define('WP_DEBUG', true);
define('DOTTED_MAP_WP_PLUGIN_DIR', dirname(__DIR__) . '/');

$GLOBALS['transients'] = array();
$GLOBALS['sent'] = array();
$GLOBALS['can_manage'] = false;

class Test_Wp_Die extends Exception {}

function __($text, $domain = null) { return $text; }
function get_option($name, $default = false) { return $default; }
function get_transient($key) {
    return array_key_exists($key, $GLOBALS['transients']) ? $GLOBALS['transients'][$key] : false;
}
function set_transient($key, $value, $expiration = 0) {
    $GLOBALS['transients'][$key] = $value;
    return true;
}
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['can_manage']; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid' ? 1 : false; }
function wp_die($message = '') { throw new Test_Wp_Die((string) $message); }
function wp_send_json_success($data) { $GLOBALS['sent'][] = array('success' => true, 'data' => $data); }
function wp_send_json_error($data) { $GLOBALS['sent'][] = array('success' => false, 'data' => $data); }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function esc_attr($text) { return $text; }
function esc_html($text) { return $text; }

$notices = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$notices) {
    if ($errno & (E_DEPRECATED | E_USER_DEPRECATED)) {
        return true;
    }
    $notices[] = "$errstr at " . basename($errfile) . ":$errline";
    return true;
});

$log = tempnam(sys_get_temp_dir(), 'dotted_map_log_');
ini_set('error_log', $log);

require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

class Test_Database {
    public $maps = array();
    public function get_map($id) { return isset($this->maps[$id]) ? $this->maps[$id] : null; }
}

class Counting_Frontend extends Dotted_Map_WP_Frontend {
    public $renders = 0;
    public function generate_map_svg($config, $pins = array()) {
        $this->renders++;
        return '<svg></svg>';
    }
}

function make_frontend($class_name, $database) {
    $class = new ReflectionClass($class_name);
    $frontend = $class->newInstanceWithoutConstructor();
    $property = new ReflectionProperty('Dotted_Map_WP_Frontend', 'database');
    $property->setAccessible(true);
    $property->setValue($frontend, $database);
    return $frontend;
}

function map_config($overrides = array()) {
    return array_merge(array(
        'width' => 200,
        'height' => 100,
        'grid' => 'vertical',
        'shape' => 'circle',
        'color' => '#333333',
        'backgroundColor' => '#ffffff',
        'radius' => 2,
        'countries' => null,
        'region' => null,
    ), $overrides);
}

$failures = array();
$database = new Test_Database();
$database->maps[1] = array('id' => 1, 'config' => map_config(array('countries' => array('ZZ'))), 'pins' => array());
$database->maps[2] = array('id' => 2, 'config' => map_config(array('countries' => array('US'))), 'pins' => array());
$frontend = make_frontend('Dotted_Map_WP_Frontend', $database);

// 1. A failed render is not cached, says it failed, and logs why
$html = $frontend->render_shortcode(array('id' => '1'));
if ($GLOBALS['transients']) {
    $failures[] = 'a failed render was cached: ' . implode(', ', array_keys($GLOBALS['transients']));
}
if (strpos($html, 'Loading map...') !== false || strpos($html, 'Map unavailable') === false) {
    $failures[] = 'a failed render does not show the failure placeholder: ' . $html;
}
$logged = (string) file_get_contents($log);
if (strpos($logged, 'ZZ') === false || !preg_match('/status 1\b/', $logged)) {
    $failures[] = 'the failed render did not log stderr and the exit status; log: ' . $logged;
}

// 2. An alpha-2 filtered map renders and is cached
$html = $frontend->render_shortcode(array('id' => '2'));
if (strpos($html, '<circle') === false) {
    $failures[] = 'the map filtered by US did not render: ' . substr($html, 0, 300);
}
if (count($GLOBALS['transients']) !== 1) {
    $failures[] = 'the rendered map was not cached';
}

// 3. validate_config checks the codes the library accepts
if ($frontend->validate_config(map_config(array('countries' => array('US', 'ca', 'USA'))))) {
    $failures[] = 'validate_config rejects US, ca or USA: ' . implode('; ', $frontend->validate_config(map_config(array('countries' => array('US', 'ca', 'USA')))));
}
$errors = $frontend->validate_config(map_config(array('countries' => array('HK', 'ZZ'))));
if (count($errors) !== 2) {
    $failures[] = 'validate_config accepts HK or ZZ, which the library has no shape for: ' . implode('; ', $errors);
}

// 4. cache="false" only skips the cache for admins
$GLOBALS['transients'] = array();
$counting = make_frontend('Counting_Frontend', $database);
$counting->render_shortcode(array('id' => '2', 'cache' => 'false'));
$counting->render_shortcode(array('id' => '2', 'cache' => 'false'));
if ($counting->renders !== 1) {
    $failures[] = "cache=\"false\" from a visitor rendered {$counting->renders} times in 2 views, expected 1";
}
$GLOBALS['can_manage'] = true;
$counting->renders = 0;
$counting->render_shortcode(array('id' => '2', 'cache' => 'false'));
$counting->render_shortcode(array('id' => '2', 'cache' => 'false'));
if ($counting->renders !== 2) {
    $failures[] = "cache=\"false\" from an admin rendered {$counting->renders} times in 2 views, expected 2";
}
$GLOBALS['can_manage'] = false;

// 5. The public endpoint handles missing fields without notices
$_POST = array();
try {
    $counting->ajax_render_map();
    $failures[] = 'ajax_render_map without a nonce did not stop';
} catch (Test_Wp_Die $e) {
    // expected: the security check fails
}
$_POST = array('nonce' => 'valid');
$GLOBALS['sent'] = array();
$counting->ajax_render_map();
if (count($GLOBALS['sent']) !== 1 || $GLOBALS['sent'][0]['success'] !== false) {
    $failures[] = 'ajax_render_map without a map_id did not send exactly one error: ' . json_encode($GLOBALS['sent']);
}

if ($notices) {
    $failures[] = "PHP notices or warnings:\n  " . implode("\n  ", $notices);
}

unlink($log);

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: failed renders are not cached and are logged; alpha-2 country maps render; cache=\"false\" and the public endpoint are safe\n";
