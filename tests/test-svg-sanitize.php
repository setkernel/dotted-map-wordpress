<?php
/**
 * The SVG the admin's browser renders is sanitised before it is saved
 * (setkernel/dotted-map-wordpress#33): no script, event attributes or external
 * references survive, the renderer's own markup does, and the served map keeps
 * the accessible name the frontend gives it (role, aria-label, <title>).
 *
 * Run: php tests/test-svg-sanitize.php
 */

define('ABSPATH', __DIR__ . '/');

function __($text, $domain = null) { return $text; }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function shortcode_atts($defaults, $atts) { return array_merge($defaults, $atts); }
function get_transient($key) { return false; }

require dirname(__DIR__) . '/includes/class-dotted-map-wp-svg.php';
require dirname(__DIR__) . '/includes/class-dotted-map-wp-frontend.php';

$failures = array();

// What assets/js/generate-map.js prints: dots by country, a pin, a linked and a labelled pin
$rendered = '<svg width="800" height="400" viewBox="-0.5 -0.5 141 71" xmlns="http://www.w3.org/2000/svg">'
    . '<rect x="-0.5" y="-0.5" width="100%" height="100%" fill="#ffffff"/>'
    . '<g fill="#333333"><g data-country="USA"><circle cx="30" cy="20" r="0.354"/><polygon points="1,2 3.5,4 -5e-1,6"/></g>'
    . '<g data-pin=""><circle cx="41" cy="24" r="0.354" fill="#d63638"/></g></g>'
    . '<a class="dotted-map-pin" href="https://example.com/?a=1&amp;b=2" aria-label="New &quot;York&quot; &lt;b&gt;" data-tooltip="New &quot;York&quot; &lt;b&gt;">'
    . '<title>New &quot;York&quot; &lt;b&gt;</title><circle cx="41" cy="24" r="1.061" fill="transparent" /></a>'
    . '<g class="dotted-map-pin" data-tooltip="London"><title>London</title><circle cx="70" cy="15" r="1.061" fill="transparent" /></g>'
    . '</svg>';

$clean = Dotted_Map_WP_Svg::sanitize($rendered);
foreach (array(
    '<rect x="-0.5" y="-0.5" width="100%" height="100%" fill="#ffffff"/>',
    '<g data-country="USA"><circle cx="30" cy="20" r="0.354"/><polygon points="1,2 3.5,4 -5e-1,6"/></g>',
    '<circle cx="41" cy="24" r="0.354" fill="#d63638"/>',
    '<a class="dotted-map-pin" href="https://example.com/?a=1&amp;b=2" aria-label="New &quot;York&quot; &lt;b&gt;"',
    '<g class="dotted-map-pin" data-tooltip="London"><title>London</title>',
) as $kept) {
    if (strpos($clean, $kept) === false) {
        $failures[] = "the renderer's markup lost $kept: " . $clean;
    }
}
if (!preg_match('/^<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg" width="800" height="400" viewBox="-0\.5 -0\.5 141 71">/', $clean)) {
    $failures[] = 'the root <svg> lost its size or viewBox: ' . substr($clean, 0, 200);
}
if (strpos($clean, '<b>') !== false) {
    $failures[] = 'a pin label came out as markup: ' . $clean;
}

// Hostile SVG: each case's marker must not survive, and the map around it must
$wrap = function ($inner, $root_attributes = '') {
    return '<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"' . $root_attributes . '>'
        . '<circle cx="1" cy="1" r="1"/>' . $inner . '</svg>';
};
$hostile = array(
    'script element' => array($wrap('<script>alert(1)</script>'), array('script', 'alert')),
    'script in a group' => array($wrap('<g><script href="https://evil.test/x.js"/></g>'), array('script', 'evil.test')),
    'event attribute on the root' => array($wrap('', ' onload="alert(1)"'), array('onload', 'alert')),
    'event attribute on a dot' => array($wrap('<circle cx="2" cy="2" r="1" onmouseover="alert(1)"/>'), array('onmouseover', 'alert')),
    'javascript: link' => array($wrap('<a class="dotted-map-pin" href="javascript:alert(1)"><circle cx="2" cy="2" r="1"/></a>'), array('javascript', 'alert')),
    'data: link' => array($wrap('<a href="data:text/html,x"><circle cx="2" cy="2" r="1"/></a>'), array('data:')),
    'xlink:href' => array($wrap('<a xlink:href="https://evil.test/"><circle cx="2" cy="2" r="1"/></a>'), array('xlink:href', 'evil.test')),
    'use of an external file' => array($wrap('<use href="https://evil.test/sprite.svg#x"/>'), array('<use', 'evil.test')),
    'image' => array($wrap('<image href="https://evil.test/track.png" width="1" height="1"/>'), array('<image', 'evil.test')),
    'foreignObject' => array($wrap('<foreignObject><iframe xmlns="http://www.w3.org/1999/xhtml" src="https://evil.test/"/></foreignObject>'), array('foreignObject', 'iframe', 'evil.test')),
    'style element' => array($wrap('<style>@import url(https://evil.test/a.css);</style>'), array('<style', 'evil.test')),
    'style attribute' => array($wrap('<circle cx="2" cy="2" r="1" style="fill:url(https://evil.test/#a)"/>'), array('style=', 'evil.test')),
    'fill with an external url' => array($wrap('<circle cx="2" cy="2" r="1" fill="url(https://evil.test/#a)"/>'), array('evil.test')),
    'animate setting a link' => array($wrap('<a class="dotted-map-pin" href="https://example.com/"><animate attributeName="href" to="javascript:alert(1)"/></a>'), array('animate', 'javascript')),
    'set element' => array($wrap('<set attributeName="onmouseover" to="alert(1)"/>'), array('<set', 'alert')),
    'unknown attribute' => array($wrap('<g filter="url(https://evil.test/#f)"/>'), array('filter', 'evil.test')),
    'title with markup' => array($wrap('<g><title><![CDATA[</title><script>alert(1)</script>]]></title></g>'), array('<script')),
    'title on the map itself' => array($wrap('<title>Not the map name</title>'), array('Not the map name')),
    'comment' => array($wrap('<!-- <script>alert(1)</script> -->'), array('<!--', 'script')),
    'processing instruction' => array($wrap('<?xml-stylesheet href="https://evil.test/a.css"?>'), array('xml-stylesheet', 'evil.test')),
    'html namespace element' => array($wrap('<x:script xmlns:x="http://www.w3.org/1999/xhtml">alert(1)</x:script>'), array('script', 'alert')),
);
foreach ($hostile as $case => $test) {
    list($svg, $markers) = $test;
    $out = Dotted_Map_WP_Svg::sanitize($svg);
    foreach ($markers as $marker) {
        if (stripos($out, $marker) !== false) {
            $failures[] = "$case: \"$marker\" survived: $out";
        }
    }
    if (strpos($out, '<circle cx="1" cy="1" r="1"/>') === false) {
        $failures[] = "$case: the rest of the map was lost: $out";
    }
}

// Not an SVG the plugin can serve: nothing is saved
$refused = array(
    'empty' => '',
    'not XML' => '<svg><circle></svg',
    'HTML root' => '<html><body><svg xmlns="http://www.w3.org/2000/svg"/></body></html>',
    'entity expansion' => '<!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa">]><svg xmlns="http://www.w3.org/2000/svg"><title>&a;</title></svg>',
    'external entity' => '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>',
    'over the size limit' => '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat('<circle cx="1" cy="1" r="1"/>', 80000) . '</svg>',
    'not a string' => array('<svg/>'),
);
foreach ($refused as $case => $svg) {
    if (Dotted_Map_WP_Svg::sanitize($svg) !== '') {
        $failures[] = "an SVG that is $case was accepted";
    }
}

// The saved SVG, served by the shortcode, keeps the map's accessible name
$database = new class($clean) {
    private $svg;
    public function __construct($svg) { $this->svg = $svg; }
    public function get_map($id) {
        return array('id' => 4, 'name' => 'Our offices', 'description' => '', 'config' => array('width' => 800, 'height' => 400), 'pins' => array(), 'svg' => $this->svg);
    }
};
$frontend = (new ReflectionClass('Dotted_Map_WP_Frontend'))->newInstanceWithoutConstructor();
$property = new ReflectionProperty('Dotted_Map_WP_Frontend', 'database');
$property->setAccessible(true);
$property->setValue($frontend, $database);
$html = $frontend->render_shortcode(array('id' => '4'));
if (!preg_match('/^<div class="dotted-map-container" data-map-id="4"><svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]* role="group" aria-label="Our offices"><title>Our offices<\/title>/', $html)) {
    $failures[] = 'the saved SVG is served without the map\'s accessible name (role, aria-label, <title>): ' . substr($html, 0, 300);
}

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: saved SVGs keep the renderer's markup and lose scripts, event attributes and external references; served maps keep their accessible name\n";
