<?php
/**
 * Admin AJAX handlers must check the user's capability, not only the nonce,
 * and must reject map settings the plugin would later print into HTML
 * (setkernel/dotted-map-wordpress#12). The "Loading map..." placeholder and the
 * edit form must not print stored values raw.
 *
 * Run: php tests/test-admin-security.php
 */

define('ABSPATH', __DIR__ . '/');
define('DOTTED_MAP_WP_PLUGIN_DIR', dirname(__DIR__) . '/');

$GLOBALS['can'] = false;
$GLOBALS['sent'] = array();
$GLOBALS['wpdb'] = (object) array('prefix' => 'wp_');

class Sent_Json extends Exception {}

function __($text, $domain = null) { return $text; }
function _e($text, $domain = null) { echo $text; }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_textarea($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function sanitize_text_field($text) { return trim(strip_tags((string) $text)); }
function sanitize_textarea_field($text) { return trim(strip_tags((string) $text)); }
function wp_unslash($value) { return $value; }
function get_option($name, $default = false) { return $default; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
function selected($a, $b) { if ((string) $a === (string) $b) { echo ' selected="selected"'; } }
function wp_nonce_field($action, $name) { echo '<input type="hidden" name="' . $name . '" value="n">'; }
function add_action() {}
function add_shortcode() {}
function wp_verify_nonce($nonce, $action) { return 1; }
function check_ajax_referer($action, $query_arg = false, $die = true) { return 1; }
function current_user_can($capability) { return $GLOBALS['can'] && $capability === 'manage_options'; }
function wp_die($message = '') { throw new Sent_Json('die: ' . $message); }
function wp_send_json_success($data = null, $status = null) { $GLOBALS['sent'][] = array('success' => true, 'data' => $data); throw new Sent_Json('success'); }
function wp_send_json_error($data = null, $status = null) { $GLOBALS['sent'][] = array('success' => false, 'data' => $data); throw new Sent_Json('error'); }

require dirname(__DIR__) . '/includes/class-dotted-map-wp-database.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-admin.php';

require dirname(__DIR__) . '/includes/class-dotted-map-wp-svg.php';

class Counting_Frontend extends Dotted_Map_WP_Frontend {
    public $renders = 0;
    public $cleared = array();
    public function generate_map_svg($config, $pins = array()) {
        $this->renders++;
        return '<svg></svg>';
    }
    public function clear_map_cache($map) { $this->cleared[] = $map['id'] ?? null; }
}

class Recording_Database {
    public $calls = array();
    public $map = null;
    public function save_map($data) { $this->calls[] = array('save_map', $data); return 5; }
    public function save_svg($id, $svg) { $this->calls[] = array('save_svg', $id, $svg); return true; }
    public function delete_map($id) { $this->calls[] = array('delete_map', $id); return 1; }
    public function get_map($id) { $this->calls[] = array('get_map', $id); return $this->map; }
}

$frontend = (new ReflectionClass('Counting_Frontend'))->newInstanceWithoutConstructor();
function dotted_map_wordpress() {
    global $frontend;
    return (object) array('frontend' => $frontend);
}

$database = new Recording_Database();
$admin = (new ReflectionClass('Dotted_Map_WP_Admin'))->newInstanceWithoutConstructor();
$property = new ReflectionProperty('Dotted_Map_WP_Admin', 'database');
$property->setAccessible(true);
$property->setValue($admin, $database);
$property = new ReflectionProperty('Dotted_Map_WP_Admin', 'frontend');
$property->setAccessible(true);
$property->setValue($admin, $frontend);

function call_handler($admin, $method, $post) {
    $_POST = $post;
    $GLOBALS['sent'] = array();
    try {
        $admin->$method();
    } catch (Sent_Json $e) {
    }
    return $GLOBALS['sent'] ? $GLOBALS['sent'][0] : null;
}

$valid = array(
    'nonce' => 'n',
    'map_id' => '0',
    'name' => 'Office map',
    'description' => '',
    'width' => '800',
    'height' => '400',
    'grid' => 'vertical',
    'shape' => 'circle',
    'color' => '#333333',
    'backgroundColor' => '#ffffff',
    'radius' => '2',
    'countries' => 'US, CA,',
    // What admin.js renders in the browser and posts with the map
    'svg' => '<svg width="800" height="400" viewBox="-0.5 -0.5 141 71" xmlns="http://www.w3.org/2000/svg"><g fill="#333333"><circle cx="1" cy="2" r="0.354"/></g></svg>',
);

$failures = array();

// 1. A logged-in user without manage_options, holding a valid nonce, is refused by every admin handler
$GLOBALS['can'] = false;
$database->map = array('id' => 1, 'name' => 'Old map', 'config' => array(), 'pins' => array());
foreach (array('ajax_save_map', 'ajax_delete_map', 'ajax_get_map', 'ajax_store_svg') as $method) {
    $database->calls = array();
    $frontend->renders = 0;
    $response = call_handler($admin, $method, $valid + array('map_id' => '1'));
    if ($database->calls || $frontend->renders || !$response || $response['success']) {
        $failures[] = "$method ran for a user without manage_options";
    }
}

// 2. An administrator's valid map saves, with the trailing empty country dropped
$GLOBALS['can'] = true;
$database->calls = array();
$response = call_handler($admin, 'ajax_save_map', $valid);
if (!$response || !$response['success'] || count($database->calls) !== 1) {
    $failures[] = 'a valid map from an administrator did not save: ' . json_encode($response);
} elseif ($database->calls[0][1]['config']['countries'] !== array('US', 'CA')) {
    $failures[] = 'countries saved as ' . json_encode($database->calls[0][1]['config']['countries']) . ', expected ["US","CA"]';
} elseif (strpos($database->calls[0][1]['svg'] ?? '', '<circle cx="1" cy="2" r="0.354"/>') === false) {
    $failures[] = 'the SVG rendered in the browser was not saved with the map: ' . json_encode($database->calls[0][1]['svg'] ?? null);
}

// 2a. The SVG is sanitised before it is saved, and a map without one is not saved (#33)
$database->calls = array();
$response = call_handler($admin, 'ajax_save_map', array_merge($valid, array(
    'svg' => '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle cx="1" cy="1" r="1"/><script>alert(2)</script></svg>',
)));
$saved_svg = $database->calls ? ($database->calls[0][1]['svg'] ?? '') : '';
if (!$response || !$response['success'] || strpos($saved_svg, '<circle cx="1" cy="1" r="1"/>') === false || strpos($saved_svg, 'alert') !== false) {
    $failures[] = 'a posted SVG was not sanitised before it was saved: ' . json_encode(array($response, $saved_svg));
}
foreach (array('no SVG' => null, 'an empty SVG' => '', 'HTML, not SVG' => '<p onclick="alert(1)">x</p>') as $case => $svg) {
    $post = $valid;
    if ($svg === null) {
        unset($post['svg']);
    } else {
        $post['svg'] = $svg;
    }
    $database->calls = array();
    $response = call_handler($admin, 'ajax_save_map', $post);
    if ($database->calls || !$response || $response['success']) {
        $failures[] = "ajax_save_map saved a map with $case";
    }
}

// 2c. The SVG admin.js draws for a map saved before the SVG was stored is saved, sanitised
$database->calls = array();
$frontend->cleared = array();
$response = call_handler($admin, 'ajax_store_svg', array('nonce' => 'n', 'map_id' => '1', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="3" cy="3" r="1" onclick="alert(1)"/></svg>'));
$stored = array_values(array_filter($database->calls, function ($call) { return $call[0] === 'save_svg'; }));
if (!$response || !$response['success'] || count($stored) !== 1 || $stored[0][1] !== 1 || strpos($stored[0][2], '<circle cx="3" cy="3" r="1"/>') === false || strpos($stored[0][2], 'alert') !== false) {
    $failures[] = 'ajax_store_svg did not save the sanitised SVG for map 1: ' . json_encode(array($response, $database->calls));
}
$database->calls = array();
$response = call_handler($admin, 'ajax_store_svg', array('nonce' => 'n', 'map_id' => '1', 'svg' => '<script>alert(1)</script>'));
if (!$response || $response['success'] || count($database->calls) !== 1) {
    $failures[] = 'ajax_store_svg saved something that is not an SVG: ' . json_encode(array($response, $database->calls));
}

// 2b. Alpha-3 codes, the only ones the renderer accepts, save too
$database->calls = array();
$response = call_handler($admin, 'ajax_save_map', array_merge($valid, array('countries' => 'usa, CAN')));
if (!$response || !$response['success'] || count($database->calls) !== 1) {
    $failures[] = 'a map with countries "usa, CAN" did not save: ' . json_encode($response);
} elseif ($database->calls[0][1]['config']['countries'] !== array('USA', 'CAN')) {
    $failures[] = 'countries saved as ' . json_encode($database->calls[0][1]['config']['countries']) . ', expected ["USA","CAN"]';
}

// 3. Settings that are not what the form allows are rejected before they reach the database or a render
$hostile = array(
    'color' => '#333" onmouseover="alert(1)',
    'backgroundColor' => '#fff" onmouseover="alert(1)',
    'countries' => 'US, " autofocus onfocus="alert(1)',
    'grid' => 'spiral',
    'width' => '999999',
);
foreach ($hostile as $field => $value) {
    foreach (array('ajax_save_map') as $method) {
        $database->calls = array();
        $frontend->renders = 0;
        $response = call_handler($admin, $method, array_merge($valid, array($field => $value)));
        if ($database->calls || $frontend->renders || !$response || $response['success']) {
            $failures[] = "$method accepted $field = $value";
        }
    }
}

// 4. The placeholder SVG (served on public pages when a render fails) never prints a stored colour raw
$method = new ReflectionMethod('Dotted_Map_WP_Frontend', 'generate_svg_placeholder');
$method->setAccessible(true);
$svg = $method->invoke($frontend, array(
    'width' => 800,
    'height' => 400,
    'backgroundColor' => '#fff" onmouseover="alert(1)',
), array());
if (strpos($svg, 'onmouseover') !== false) {
    $failures[] = 'placeholder printed a stored background colour raw: ' . $svg;
}

// 5. The edit form escapes a stored country list
$database->map = array(
    'id' => 3,
    'name' => 'Old map',
    'description' => '',
    'config' => array(
        'width' => 800,
        'height' => 400,
        'grid' => 'vertical',
        'shape' => 'circle',
        'color' => '#333333',
        'backgroundColor' => '#ffffff',
        'radius' => 2,
        'countries' => array('US', '"><script>alert(1)</script>'),
        'region' => null,
    ),
    'pins' => array(),
);
$_GET = array('id' => '3');
ob_start();
$admin->add_map_page();
$html = ob_get_clean();
if (strpos($html, '<script>') !== false) {
    $failures[] = 'edit form printed a stored country code raw';
}

// 6. Pins from the edit form are saved (#19); admin.js previews them in the browser
$GLOBALS['can'] = true;
$pins = array(
    array('lat' => '40.7', 'lng' => '-74', 'label' => 'New York <b>office</b>', 'url' => 'https://example.com/ny', 'color' => '#ff0000'),
    array('lat' => -33.9, 'lng' => 151.2, 'label' => 'Sydney', 'url' => '', 'color' => ''),
);
$database->calls = array();
$response = call_handler($admin, 'ajax_save_map', array_merge($valid, array('pins' => json_encode($pins))));
$saved = $database->calls ? $database->calls[0][1]['pins'] : null;
if (!$response || !$response['success'] || !is_array($saved) || count($saved) !== 2) {
    $failures[] = 'pins from the edit form were not saved: ' . json_encode(array($response, $saved));
} else {
    if ($saved[0]['lat'] !== 40.7 || $saved[0]['lng'] !== -74.0) {
        $failures[] = 'first pin saved at ' . json_encode(array($saved[0]['lat'], $saved[0]['lng'])) . ', expected [40.7,-74]';
    }
    if (($saved[0]['data']['label'] ?? null) !== 'New York office' || ($saved[0]['data']['url'] ?? null) !== 'https://example.com/ny') {
        $failures[] = 'first pin label or link saved as ' . json_encode($saved[0]['data'] ?? null);
    }
    if (($saved[0]['svgOptions']['color'] ?? null) !== '#ff0000' || !preg_match('/^#[0-9a-f]{6}$/i', $saved[1]['svgOptions']['color'] ?? '')) {
        $failures[] = 'pin colours saved as ' . json_encode(array($saved[0]['svgOptions'] ?? null, $saved[1]['svgOptions'] ?? null));
    }
}

// 7. Pins that would inject markup, open a non-http(s) link or land off the map are refused
$hostile_pins = array(
    'javascript: link' => array('lat' => 1, 'lng' => 1, 'label' => 'x', 'url' => 'javascript:alert(1)', 'color' => ''),
    'data: link' => array('lat' => 1, 'lng' => 1, 'label' => 'x', 'url' => 'data:text/html,<script>alert(1)</script>', 'color' => ''),
    'link without a host' => array('lat' => 1, 'lng' => 1, 'label' => 'x', 'url' => 'https://', 'color' => ''),
    'link without a label' => array('lat' => 1, 'lng' => 1, 'label' => '', 'url' => 'https://example.com', 'color' => ''),
    'latitude 91' => array('lat' => 91, 'lng' => 1, 'label' => '', 'url' => '', 'color' => ''),
    'longitude text' => array('lat' => 1, 'lng' => 'east', 'label' => '', 'url' => '', 'color' => ''),
    'colour attribute' => array('lat' => 1, 'lng' => 1, 'label' => '', 'url' => '', 'color' => '#f00" onmouseover="alert(1)'),
);
foreach ($hostile_pins as $case => $pin) {
    foreach (array('ajax_save_map') as $method) {
        $database->calls = array();
        $frontend->renders = 0;
        $response = call_handler($admin, $method, array_merge($valid, array('pins' => json_encode(array($pin)))));
        if ($database->calls || $frontend->renders || !$response || $response['success']) {
            $failures[] = "$method accepted a pin with a $case";
        }
    }
}
foreach (array('not json' => 'not json', 'an object' => '{"lat":1}', '101 pins' => json_encode(array_fill(0, 101, array('lat' => 1, 'lng' => 1)))) as $case => $value) {
    $database->calls = array();
    $response = call_handler($admin, 'ajax_save_map', array_merge($valid, array('pins' => $value)));
    if ($database->calls || !$response || $response['success']) {
        $failures[] = "ajax_save_map accepted pins as $case";
    }
}

// 8. The edit form lists the saved pins, escaped
$database->map = array_merge($database->map, array(
    'config' => array_merge($database->map['config'], array('countries' => null)),
    'pins' => array(array('lat' => 10, 'lng' => 20, 'svgOptions' => array('color' => '#00ff00'), 'data' => array('label' => '"><script>alert(2)</script>', 'url' => 'https://example.com/a'))),
));
ob_start();
$admin->add_map_page();
$html = ob_get_clean();
if (strpos($html, '<script>') !== false) {
    $failures[] = 'edit form printed a stored pin label raw';
}
if (strpos($html, 'https://example.com/a') === false || strpos($html, '#00ff00') === false) {
    $failures[] = 'edit form does not list the saved pin';
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: admin AJAX checks capability and validates input; stored values are escaped on output\n";
