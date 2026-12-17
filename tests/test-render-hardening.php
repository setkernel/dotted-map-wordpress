<?php
/**
 * Accessible output for the shortcode and the public render endpoint
 * (setkernel/dotted-map-wordpress#28, from #8 and #20). The render lock and
 * timeout it also covered went with server-side rendering (#33).
 * - the server prints role, aria-label, <title> and <desc> from the map's name
 *   and description, and a map that cannot be shown is in a status live region;
 * - the frontend assets are enqueued wherever the shortcode renders.
 *
 * Run: php tests/test-render-hardening.php
 */

define('ABSPATH', __DIR__ . '/');
define('WP_DEBUG', true);
define('DOTTED_MAP_WP_PLUGIN_DIR', dirname(__DIR__) . '/');
define('DOTTED_MAP_WP_PLUGIN_URL', 'https://example.test/wp-content/plugins/dotted-map-wordpress/');
define('DOTTED_MAP_WP_VERSION', '1.0.0');

$GLOBALS['transients'] = array();
$GLOBALS['sent'] = array();
$GLOBALS['actions'] = array();
$GLOBALS['enqueued'] = array();

function __($text, $domain = null) { return $text; }
function get_option($name, $default = false) { return $default; }
function get_transient($key) {
    return array_key_exists($key, $GLOBALS['transients']) ? $GLOBALS['transients'][$key] : false;
}
function set_transient($key, $value, $expiration = 0) {
    $GLOBALS['transients'][$key] = $value;
    return true;
}
function current_user_can($capability) { return false; }
function wp_verify_nonce($nonce, $action) { return 1; }
function wp_die($message = '') { throw new Exception((string) $message); }
function wp_send_json_success($data) { $GLOBALS['sent'][] = array('success' => true, 'data' => $data); }
function wp_send_json_error($data) { $GLOBALS['sent'][] = array('success' => false, 'data' => $data); }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function add_action($hook, $callback, $priority = 10) { $GLOBALS['actions'][] = array($hook, $callback, $priority); }
function add_shortcode() {}
function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
function wp_create_nonce($action) { return 'nonce'; }
function wp_script_is($handle, $list = 'enqueued') { return isset($GLOBALS['enqueued'][$list . ':' . $handle]); }
function wp_register_style($handle) { $GLOBALS['enqueued']['registered:' . $handle] = true; }
function wp_register_script($handle) { $GLOBALS['enqueued']['registered:' . $handle] = true; }
function wp_localize_script($handle) {}
function wp_enqueue_style($handle) { $GLOBALS['enqueued']['style:' . $handle] = true; }
function wp_enqueue_script($handle) { $GLOBALS['enqueued']['enqueued:' . $handle] = true; }

$log = tempnam(sys_get_temp_dir(), 'dotted_map_log_');
ini_set('error_log', $log);

require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

class Test_Database {
    public $maps = array();
    public function get_map($id) { return isset($this->maps[$id]) ? $this->maps[$id] : null; }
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
$saved_svg = '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1"/></svg>';
$database->maps[1] = array('id' => 1, 'name' => 'Offices "HQ" <b>', 'description' => 'Where we work & play', 'config' => map_config(), 'pins' => array(), 'svg' => $saved_svg);
$database->maps[2] = array('id' => 2, 'name' => 'Linked', 'description' => '', 'config' => map_config(array('width' => 300)), 'pins' => array(),
    'svg' => '<svg viewBox="0 0 10 10"><circle /><a class="dotted-map-pin" href="https://example.com"><circle /></a></svg>');
// Saved before the SVG was stored with the map, and not rendered since
$database->maps[3] = array('id' => 3, 'name' => 'Old', 'description' => '', 'config' => map_config(), 'pins' => array());
$frontend = make_frontend('Dotted_Map_WP_Frontend', $database);

// 2. The server labels the map from its name and description
$GLOBALS['transients'] = array();
$html = $frontend->render_shortcode(array('id' => '1'));
if (!preg_match('/<svg\b[^>]*\brole="img"/', $html)) {
    $failures[] = 'the map SVG has no role="img": ' . $html;
}
if (strpos($html, 'aria-label="Offices &quot;HQ&quot; &lt;b&gt;"') === false) {
    $failures[] = 'the map SVG has no escaped aria-label from the map name: ' . $html;
}
if (strpos($html, '<title>Offices &quot;HQ&quot; &lt;b&gt;</title>') === false) {
    $failures[] = 'the map SVG has no <title> from the map name: ' . $html;
}
if (!preg_match('/<desc id="([^"]+)">Where we work &amp; play<\/desc>/', $html, $desc) || strpos($html, 'aria-describedby="' . $desc[1] . '"') === false) {
    $failures[] = 'the map SVG has no <desc> from the description linked with aria-describedby: ' . $html;
}
if (strpos($html, '<b>') !== false) {
    $failures[] = 'the map name was printed raw: ' . $html;
}

// 2b. A map with linked pins is a group, so its links stay reachable
$html = $frontend->render_shortcode(array('id' => '2'));
if (!preg_match('/<svg\b[^>]*\brole="group"/', $html)) {
    $failures[] = 'a map with linked pins is not role="group": ' . $html;
}

// 3. A map that cannot be shown is announced: a status region, labelled with the reason
$html = $frontend->render_shortcode(array('id' => '3'));
if (!preg_match('/<div\b[^>]*\brole="status"/', $html) || !preg_match('/<svg\b[^>]*aria-label="[^"]*Map unavailable/', $html)) {
    $failures[] = 'a map with no saved SVG is not in a status region labelled "Map unavailable": ' . $html;
}

// 5. The frontend assets are enqueued wherever the shortcode renders, not only in post content
$GLOBALS['actions'] = array();
$hooks = new ReflectionMethod('Dotted_Map_WP_Frontend', 'init_hooks');
$hooks->setAccessible(true);
$hooks->invoke($frontend);
$footer = null;
foreach ($GLOBALS['actions'] as $action) {
    if ($action[0] === 'wp_footer' && $action[2] < 20) {
        $footer = $action[1];
    }
}
if (!$footer) {
    $failures[] = 'no wp_footer callback runs before footer scripts print (priority 20)';
} else {
    $fresh = make_frontend('Dotted_Map_WP_Frontend', $database);
    $GLOBALS['enqueued'] = array();
    call_user_func(array($fresh, $footer[1]));
    if ($GLOBALS['enqueued']) {
        $failures[] = 'assets were enqueued on a page without the shortcode: ' . json_encode(array_keys($GLOBALS['enqueued']));
    }
    $fresh->render_shortcode(array('id' => '1'));
    call_user_func(array($fresh, $footer[1]));
    if (empty($GLOBALS['enqueued']['enqueued:dotted-map-frontend']) || empty($GLOBALS['enqueued']['style:dotted-map-frontend'])) {
        $failures[] = 'a shortcode rendered outside the post (widget, template) did not enqueue its assets: ' . json_encode(array_keys($GLOBALS['enqueued']));
    }
}

unlink($log);

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: maps are labelled, failures announced, assets load wherever the shortcode renders\n";
