<?php
/**
 * Render hardening and accessible output for the shortcode and the public render
 * endpoint (setkernel/dotted-map-wordpress#28, from #8 and #20):
 * - on a cold cache, a request that arrives while another renders the same map
 *   does not start a second render, and the lock is released after a failure;
 * - generate-map.js is stopped when it runs past the render timeout
 *   (needs `node` on PATH);
 * - the server prints role, aria-label, <title> and <desc> from the map's name
 *   and description, and a failed render is in a status live region;
 * - the frontend assets are enqueued wherever the shortcode renders.
 *
 * Run: php tests/test-render-hardening.php
 */

define('ABSPATH', __DIR__ . '/');
define('WP_DEBUG', true);
define('DOTTED_MAP_WP_PLUGIN_DIR', dirname(__DIR__) . '/');
define('DOTTED_MAP_WP_PLUGIN_URL', 'https://example.test/wp-content/plugins/dotted-map-wordpress/');
define('DOTTED_MAP_WP_VERSION', '1.0.0');
// Far less than Node needs to start and load the map library, so every real render times out
define('DOTTED_MAP_WP_RENDER_TIMEOUT', 0.05);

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

/**
 * Renders '<svg>' after letting a second visitor's request arrive while it runs
 */
class Concurrent_Frontend extends Dotted_Map_WP_Frontend {
    public $renders = 0;
    public $svg = '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1" /></svg>';
    public $result = '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1" /></svg>';
    public $during = null;
    public function generate_map_svg($config, $pins = array()) {
        $this->renders++;
        if ($this->during) {
            $during = $this->during;
            $this->during = null;
            $during($this);
        }
        return $this->result;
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
$database->maps[1] = array('id' => 1, 'name' => 'Offices "HQ" <b>', 'description' => 'Where we work & play', 'config' => map_config(), 'pins' => array());
$database->maps[2] = array('id' => 2, 'name' => 'Linked', 'description' => '', 'config' => map_config(array('width' => 300)), 'pins' => array());
$frontend = make_frontend('Concurrent_Frontend', $database);

// 1. A second request on a cold cache, while the first renders, does not start a render
$inner = null;
$frontend->during = function ($frontend) use (&$inner) {
    $inner = $frontend->render_shortcode(array('id' => '1'));
};
$outer = $frontend->render_shortcode(array('id' => '1'));
if ($frontend->renders !== 1) {
    $failures[] = "two overlapping requests on a cold cache started {$frontend->renders} renders, expected 1";
}
if ($inner === null || strpos($inner, '<circle') !== false || strpos($inner, 'Loading map...') === false) {
    $failures[] = 'the overlapping request did not get the "Loading map..." placeholder: ' . $inner;
}
if (strpos($outer, '<circle') === false || count($GLOBALS['transients']) !== 1) {
    $failures[] = 'the first request did not render and cache the map: ' . $outer;
}
$frontend->render_shortcode(array('id' => '1'));
if ($frontend->renders !== 1) {
    $failures[] = 'the cached map was rendered again';
}

// 1b. The public endpoint says the map is still rendering, so frontend.js can retry
$GLOBALS['transients'] = array();
$GLOBALS['sent'] = array();
$_POST = array('nonce' => 'n', 'map_id' => '1');
$frontend->renders = 0;
$frontend->during = function ($frontend) {
    $frontend->ajax_render_map();
};
$frontend->ajax_render_map();
if ($frontend->renders !== 1 || count($GLOBALS['sent']) !== 2 || empty($GLOBALS['sent'][0]['data']['pending']) || !empty($GLOBALS['sent'][1]['data']['pending'])) {
    $failures[] = 'overlapping public render requests: ' . $frontend->renders . ' renders, responses ' . json_encode($GLOBALS['sent']);
}

// 1c. A failed render releases the lock, so the next view tries again
$GLOBALS['transients'] = array();
$frontend->renders = 0;
$frontend->result = false;
$frontend->render_shortcode(array('id' => '2'));
$frontend->render_shortcode(array('id' => '2'));
if ($frontend->renders !== 2) {
    $failures[] = "after a failed render the next view rendered " . ($frontend->renders - 1) . " times, expected 1";
}
$frontend->result = $frontend->svg;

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
$GLOBALS['transients'] = array();
$frontend->result = '<svg viewBox="0 0 10 10"><circle /><a class="dotted-map-pin" href="https://example.com"><circle /></a></svg>';
$html = $frontend->render_shortcode(array('id' => '2'));
if (!preg_match('/<svg\b[^>]*\brole="group"/', $html)) {
    $failures[] = 'a map with linked pins is not role="group": ' . $html;
}
$frontend->result = $frontend->svg;

// 3. A failed render is announced: a status region, labelled with the reason
$GLOBALS['transients'] = array();
$frontend->result = false;
$html = $frontend->render_shortcode(array('id' => '2'));
if (!preg_match('/<div\b[^>]*\brole="status"/', $html) || !preg_match('/<svg\b[^>]*aria-label="[^"]*Map unavailable/', $html)) {
    $failures[] = 'a failed render is not in a status region labelled "Map unavailable": ' . $html;
}
$frontend->result = $frontend->svg;

// 4. generate-map.js is stopped at the render timeout
$real = make_frontend('Dotted_Map_WP_Frontend', $database);
$start = microtime(true);
$svg = $real->generate_map_svg(map_config());
$elapsed = microtime(true) - $start;
$logged = (string) file_get_contents($log);
if ($svg !== false) {
    $failures[] = 'a render past the timeout returned an SVG';
}
if (strpos($logged, 'timed out') === false) {
    $failures[] = 'a render past the timeout did not log that it timed out; log: ' . $logged;
}
if ($elapsed > 5) {
    $failures[] = sprintf('a render with a 0.05 s timeout took %.1f s', $elapsed);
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
    $fresh = make_frontend('Concurrent_Frontend', $database);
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

echo "PASS: one render per cold cache, renders time out, maps are labelled, failures announced, assets load wherever the shortcode renders\n";
