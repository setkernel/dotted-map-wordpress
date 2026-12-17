<?php
/**
 * Serving maps needs no Node.js (setkernel/dotted-map-wordpress#33; before, #15 and #16):
 * - the shortcode serves the SVG saved with the map, with `node` absent from PATH,
 *   and no PHP file of the plugin starts a process;
 * - a map saved before the SVG was stored shows on its first view from its last
 *   server render, if still cached, and that SVG is sanitised and saved with it;
 * - a map with neither shows the "Map unavailable" placeholder and logs why when WP_DEBUG is on;
 * - width and height override the display size of the saved SVG;
 * - validate_config checks the country codes the library accepts;
 * - the public render endpoint handles missing fields without notices.
 *
 * Run: php tests/test-server-render.php
 */

define('ABSPATH', __DIR__ . '/');
define('WP_DEBUG', true);
define('DOTTED_MAP_WP_PLUGIN_DIR', dirname(__DIR__) . '/');

$GLOBALS['transients'] = array();
$GLOBALS['sent'] = array();

class Test_Wp_Die extends Exception {}

function __($text, $domain = null) { return $text; }
function get_option($name, $default = false) { return $default; }
function get_transient($key) {
    return array_key_exists($key, $GLOBALS['transients']) ? $GLOBALS['transients'][$key] : false;
}
function current_user_can($capability) { return false; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid' ? 1 : false; }
function wp_die($message = '') { throw new Test_Wp_Die((string) $message); }
function wp_send_json_success($data) { $GLOBALS['sent'][] = array('success' => true, 'data' => $data); }
function wp_send_json_error($data) { $GLOBALS['sent'][] = array('success' => false, 'data' => $data); }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }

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

require dirname(__DIR__) . '/includes/class-dotted-map-wp-svg.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

class Test_Database {
    public $maps = array();
    public $saved_svgs = array();
    public function get_map($id) { return isset($this->maps[$id]) ? $this->maps[$id] : null; }
    public function save_svg($id, $svg) { $this->saved_svgs[$id] = $svg; return true; }
}

function make_frontend($database) {
    $frontend = (new ReflectionClass('Dotted_Map_WP_Frontend'))->newInstanceWithoutConstructor();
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

$saved_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100" viewBox="-0.5 -0.5 40 20"><g fill="#333333"><g data-country="USA"><circle cx="3" cy="4" r="0.4"/></g></g></svg>';

$failures = array();
$database = new Test_Database();
$database->maps[1] = array('id' => 1, 'name' => 'Saved', 'config' => map_config(), 'pins' => array(), 'svg' => $saved_svg);
$database->maps[2] = array('id' => 2, 'name' => 'Old, cached', 'config' => map_config(array('countries' => array('US'))), 'pins' => array(), 'svg' => null);
$database->maps[3] = array('id' => 3, 'name' => 'Old, not cached', 'config' => map_config(), 'pins' => array());
$frontend = make_frontend($database);

// 1. With node absent from PATH, the shortcode serves the saved SVG
$path = getenv('PATH');
$empty_dir = sys_get_temp_dir() . '/dotted-map-no-node-' . getmypid();
@mkdir($empty_dir);
putenv('PATH=' . $empty_dir);
$which = @shell_exec('command -v node 2>/dev/null');
if (is_string($which) && trim($which) !== '') {
    $failures[] = 'node is still on PATH, so this does not test serving without it: ' . trim($which);
}
$start = microtime(true);
$html = $frontend->render_shortcode(array('id' => '1'));
$elapsed = microtime(true) - $start;
if (strpos($html, '<circle cx="3" cy="4" r="0.4"/>') === false || strpos($html, 'role="status"') !== false) {
    $failures[] = 'without node on PATH, the shortcode did not serve the saved SVG: ' . $html;
}
if ($elapsed > 0.5) {
    $failures[] = sprintf('serving a saved map took %.2f s: something rendered', $elapsed);
}

// 2. A map saved before the SVG was stored shows its last server render and saves it, sanitised
$old = $database->maps[2];
$GLOBALS['transients'][Dotted_Map_WP_Frontend::cache_key($old)] = '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle cx="5" cy="5" r="1"/><script>alert(2)</script></svg>';
$html = $frontend->render_shortcode(array('id' => '2'));
if (strpos($html, '<circle cx="5" cy="5" r="1"/>') === false || strpos($html, 'role="status"') !== false) {
    $failures[] = 'an old map with a cached render did not show it: ' . $html;
}
if (strpos($html, 'alert') !== false) {
    $failures[] = 'an old map\'s cached render was served unsanitised: ' . $html;
}
$stored = $database->saved_svgs[2] ?? '';
if (strpos($stored, '<circle cx="5" cy="5" r="1"/>') === false || strpos($stored, 'alert') !== false) {
    $failures[] = 'an old map\'s cached render was not saved, sanitised, with the map: ' . json_encode($database->saved_svgs);
}

// 3. A map with no saved SVG and no cached render shows the failure placeholder and logs why
$html = $frontend->render_shortcode(array('id' => '3'));
if (strpos($html, 'Map unavailable') === false || strpos($html, 'role="status"') === false) {
    $failures[] = 'a map with no SVG does not show the failure placeholder: ' . $html;
}
$logged = (string) file_get_contents($log);
if (strpos($logged, 'map 3 has no saved SVG') === false) {
    $failures[] = 'a map with no SVG did not log why; log: ' . $logged;
}
if (isset($database->saved_svgs[3])) {
    $failures[] = 'a placeholder was saved as a map\'s SVG';
}
putenv('PATH=' . $path);
@rmdir($empty_dir);

// 4. Width and height set the display size of the saved SVG, once each
$html = $frontend->render_shortcode(array('id' => '1', 'width' => '400', 'height' => '300'));
if (!preg_match('/<svg [^>]*\bwidth="400"/', $html) || !preg_match('/<svg [^>]*\bheight="300"/', $html) || strpos($html, 'viewBox="-0.5 -0.5 40 20"') === false
    || substr_count($html, 'width=') !== 1 || substr_count($html, 'height=') !== 1) {
    $failures[] = 'width and height did not override the saved SVG\'s size: ' . substr($html, 0, 300);
}

// 5. No PHP file of the plugin starts a process
$sources = array_merge(glob(dirname(__DIR__) . '/includes/*.php'), array(dirname(__DIR__) . '/dotted-map-wordpress.php', dirname(__DIR__) . '/uninstall.php'));
foreach ($sources as $source) {
    $code = (string) file_get_contents($source);
    if (preg_match('/\b(proc_open|shell_exec|exec|system|passthru|popen|pcntl_exec)\s*\(|[\'"]node[\'"]/', $code, $match)) {
        $failures[] = basename($source) . ' still starts a process or runs node: ' . $match[0];
    }
}

// 6. validate_config checks the codes the library accepts
if ($frontend->validate_config(map_config(array('countries' => array('US', 'ca', 'USA'))))) {
    $failures[] = 'validate_config rejects US, ca or USA: ' . implode('; ', $frontend->validate_config(map_config(array('countries' => array('US', 'ca', 'USA')))));
}
$errors = $frontend->validate_config(map_config(array('countries' => array('HK', 'ZZ'))));
if (count($errors) !== 2) {
    $failures[] = 'validate_config accepts HK or ZZ, which the library has no shape for: ' . implode('; ', $errors);
}

// 7. The public endpoint serves the saved SVG and handles missing fields without notices
$_POST = array();
try {
    $frontend->ajax_render_map();
    $failures[] = 'ajax_render_map without a nonce did not stop';
} catch (Test_Wp_Die $e) {
    // expected: the security check fails
}
$_POST = array('nonce' => 'valid');
$GLOBALS['sent'] = array();
$frontend->ajax_render_map();
if (count($GLOBALS['sent']) !== 1 || $GLOBALS['sent'][0]['success'] !== false) {
    $failures[] = 'ajax_render_map without a map_id did not send exactly one error: ' . json_encode($GLOBALS['sent']);
}
$_POST = array('nonce' => 'valid', 'map_id' => '1');
$GLOBALS['sent'] = array();
$frontend->ajax_render_map();
if (count($GLOBALS['sent']) !== 1 || strpos($GLOBALS['sent'][0]['data']['svg'] ?? '', '<circle cx="3" cy="4" r="0.4"/>') === false || $GLOBALS['sent'][0]['data']['pending'] !== false) {
    $failures[] = 'ajax_render_map did not serve the saved SVG: ' . json_encode($GLOBALS['sent']);
}

if ($notices) {
    $failures[] = "PHP notices or warnings:\n  " . implode("\n  ", $notices);
}

unlink($log);

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: the shortcode serves the saved SVG with no node on PATH; old maps show from their cached render and are saved; no PHP file starts a process\n";
