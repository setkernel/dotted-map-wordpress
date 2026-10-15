<?php
/**
 * The "Loading map..." placeholder must not name a font, so it inherits the
 * theme's face (setkernel/dotted-map-wordpress#9).
 *
 * Run: php tests/test-placeholder-font.php
 */

define('ABSPATH', __DIR__ . '/');

function __($text, $domain = null) {
    return $text;
}

require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

$class = new ReflectionClass('Dotted_Map_WP_Frontend');
$frontend = $class->newInstanceWithoutConstructor();
$method = $class->getMethod('generate_svg_placeholder');
$method->setAccessible(true);

$svg = $method->invoke($frontend, array(
    'width' => 800,
    'height' => 400,
    'backgroundColor' => '#ffffff',
), array());

$failures = array();

if (strpos($svg, 'Loading map...') === false) {
    $failures[] = 'placeholder text is missing';
}
if (stripos($svg, 'font-family') !== false) {
    $failures[] = 'placeholder sets font-family, so it does not inherit the theme face: ' . $svg;
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: placeholder inherits the theme font\n";
