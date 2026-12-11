<?php
/**
 * The Settings page validates all nine settings with the same rules as
 * validate_config() and keeps the stored value of each one it rejects
 * (setkernel/dotted-map-wordpress#18).
 *
 * Run: php tests/test-settings-validation.php
 */

define('ABSPATH', __DIR__ . '/');

function __($text, $domain = null) { return $text; }

require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-admin.php';

$current = array(
    'default_width' => 800,
    'default_height' => 400,
    'default_grid' => 'vertical',
    'default_shape' => 'circle',
    'default_color' => '#333333',
    'default_background_color' => '#ffffff',
    'default_radius' => 2,
    'enable_cache' => 1,
    'cache_duration' => 3600,
);

$failures = array();
$check = function ($ok, $message) use (&$failures) {
    if (!$ok) {
        $failures[] = $message;
    }
};

// Every valid value is stored, with the right type.
$result = Dotted_Map_WP_Admin::sanitize_settings(array(
    'default_width' => '1200',
    'default_height' => ' 600 ',
    'default_grid' => 'diagonal',
    'default_shape' => 'hexagon',
    'default_color' => '#AABBCC',
    'default_background_color' => '#000000',
    'default_radius' => '3.5',
    'enable_cache' => '1',
    'cache_duration' => '7200',
), $current);
$check($result['errors'] === array(), 'valid settings were rejected: ' . implode('; ', $result['errors']));
$check($result['values'] === array(
    'default_width' => 1200,
    'default_height' => 600,
    'default_grid' => 'diagonal',
    'default_shape' => 'hexagon',
    'default_color' => '#AABBCC',
    'default_background_color' => '#000000',
    'default_radius' => 3.5,
    'enable_cache' => 1,
    'cache_duration' => 7200,
), 'valid settings were not stored as given: ' . var_export($result['values'], true));

// An unchecked checkbox is absent from $_POST: caching off.
$result = Dotted_Map_WP_Admin::sanitize_settings(array('cache_duration' => '3600'), $current);
$check($result['values']['enable_cache'] === 0, 'an absent enable_cache did not turn caching off');

// Every invalid value is rejected with a message, and the stored value is kept.
$invalid = array(
    'default_width' => array('99', '2001', 'abc', ''),
    'default_height' => array('50', '5000', '400px'),
    'default_grid' => array('square', '<script>', ''),
    'default_shape' => array('triangle', 'CIRCLE'),
    'default_color' => array('red', '#12345', '#1234567', '#GGGGGG'),
    'default_background_color' => array('#fff', 'transparent'),
    'default_radius' => array('0', '10.5', 'big'),
    'cache_duration' => array('59', '2592001', '1h'),
);
foreach ($invalid as $key => $values) {
    foreach ($values as $value) {
        $result = Dotted_Map_WP_Admin::sanitize_settings(array($key => $value, 'enable_cache' => '1'), $current);
        $check(count($result['errors']) === 1, "$key = '$value' gave " . count($result['errors']) . ' errors, expected 1');
        $check($result['values'][$key] === $current[$key], "$key = '$value' was stored as " . var_export($result['values'][$key], true));
    }
}

// The bounds themselves are valid.
$result = Dotted_Map_WP_Admin::sanitize_settings(array(
    'default_width' => '100', 'default_height' => '2000', 'default_radius' => '0.1', 'cache_duration' => '60', 'enable_cache' => '1',
), $current);
$check($result['errors'] === array(), 'boundary values were rejected: ' . implode('; ', $result['errors']));

// The same rules as validate_config(): each message comes from there.
$frontend = (new ReflectionClass('Dotted_Map_WP_Frontend'))->newInstanceWithoutConstructor();
$config_errors = $frontend->validate_config(array(
    'width' => 99, 'height' => 400, 'grid' => 'vertical', 'shape' => 'circle',
    'color' => '#333333', 'backgroundColor' => '#ffffff', 'radius' => 2,
));
$result = Dotted_Map_WP_Admin::sanitize_settings(array('default_width' => '99', 'enable_cache' => '1'), $current);
$check(count($config_errors) === 1 && strpos($result['errors'][0], $config_errors[0]) !== false,
    'the settings width error does not use the validate_config() message');

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: settings are validated like validate_config() and rejected values keep the stored value\n";
