<?php
/**
 * Sanitiser for the map SVG the admin's browser renders and posts on save
 */

if (!defined('ABSPATH')) {
    exit;
}

class Dotted_Map_WP_Svg {

    /**
     * Largest SVG accepted, in bytes. The renderer caps a map at 10,000 grid
     * cells, about 0.5 MB of SVG, plus up to 100 pins.
     */
    const MAX_BYTES = 2097152;

    /**
     * The elements and attributes assets/js/generate-map.js prints, and nothing
     * else. Anything not listed is dropped: element with its content, attribute
     * on its own. There is no script, style, foreignObject, use or image, no event
     * attribute and no xlink:href, so nothing runs and nothing is fetched.
     */
    private static function allowed() {
        $shape = array('fill');
        return array(
            'svg' => array('width', 'height', 'viewBox'),
            'g' => array('fill', 'class', 'data-country', 'data-pin', 'data-tooltip'),
            'a' => array('class', 'href', 'aria-label', 'data-tooltip'),
            'rect' => array_merge($shape, array('x', 'y', 'width', 'height')),
            'circle' => array_merge($shape, array('cx', 'cy', 'r')),
            'polygon' => array_merge($shape, array('points')),
            'path' => array_merge($shape, array('d')),
            'title' => array(),
        );
    }

    /**
     * The SVG with only the allowed elements and attributes, or '' when it is not
     * an SVG document the plugin can serve. The root <svg> takes no role, label
     * or title of its own: the frontend adds the map's accessible name when it
     * prints the map (Dotted_Map_WP_Frontend::label_svg).
     */
    public static function sanitize($svg) {
        if (!is_string($svg) || $svg === '' || strlen($svg) > self::MAX_BYTES || !class_exists('DOMDocument')) {
            return '';
        }

        // No DOCTYPE, so no entity can expand or load a file or URL
        if (stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            return '';
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->documentElement : null;
        if (!$root || $root->localName !== 'svg' || !self::is_svg_namespace($root)) {
            return '';
        }

        $clean = new DOMDocument();
        $clean_root = self::copy_element($clean, $root, true);
        if (!$clean_root) {
            return '';
        }
        $clean->appendChild($clean_root);

        return $clean->saveXML($clean->documentElement);
    }

    /**
     * Whether an element is in the SVG namespace (or none, for a fragment written without xmlns)
     */
    private static function is_svg_namespace($element) {
        return $element->namespaceURI === null || $element->namespaceURI === 'http://www.w3.org/2000/svg';
    }

    /**
     * A copy of $element in $document with only the allowed attributes and
     * children, or null when the element is not allowed here
     */
    private static function copy_element($document, $element, $is_root = false, $parent = null) {
        $allowed = self::allowed();
        $name = $element->localName;
        if (!isset($allowed[$name]) || !self::is_svg_namespace($element) || ($name === 'svg') !== $is_root) {
            return null;
        }
        // A <title> names a pin; one on the map itself would clash with the name the frontend adds
        if ($name === 'title' && !in_array($parent, array('a', 'g'), true)) {
            return null;
        }

        $copy = $document->createElementNS('http://www.w3.org/2000/svg', $name);
        foreach ($element->attributes as $attribute) {
            if ($attribute->namespaceURI !== null || !in_array($attribute->nodeName, $allowed[$name], true)) {
                continue;
            }
            $value = self::attribute_value($name, $attribute->nodeName, $attribute->value);
            if ($value !== null) {
                $copy->setAttribute($attribute->nodeName, $value);
            }
        }

        foreach ($element->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $child_copy = self::copy_element($document, $child, false, $name);
                if ($child_copy) {
                    $copy->appendChild($child_copy);
                }
            } elseif ($name === 'title' && ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE)) {
                // Text, never markup: createTextNode escapes it when saved
                $copy->appendChild($document->createTextNode($child->nodeValue));
            }
        }

        return $copy;
    }

    /**
     * The attribute's value if it is safe, else null (the attribute is dropped)
     */
    private static function attribute_value($element, $attribute, $value) {
        $value = trim((string) $value);
        switch ($attribute) {
            case 'href':
                // A pin link: an absolute http(s) URL, as the admin validates on save
                if (preg_match('/[\s"\'<>\\\\]/', $value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
                    return null;
                }
                $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
                return in_array($scheme, array('http', 'https'), true) && (string) parse_url($value, PHP_URL_HOST) !== '' ? $value : null;
            case 'fill':
                return preg_match('/^(#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|transparent|none)\z/', $value) ? $value : null;
            case 'class':
                return $value === 'dotted-map-pin' ? $value : null;
            case 'data-country':
                return preg_match('/^[A-Za-z0-9_-]{0,16}\z/', $value) ? $value : null;
            case 'data-pin':
                return $value === '' ? $value : null;
            case 'aria-label':
            case 'data-tooltip':
                // Plain text; saveXML escapes quotes and angle brackets
                return $value;
            case 'points':
                return preg_match('/^[0-9eE.,\s+-]*\z/', $value) ? $value : null;
            case 'd':
                return preg_match('/^[0-9eE.,\s+\-MmLlHhVvCcSsQqTtAaZz]*\z/', $value) ? $value : null;
            default:
                // Lengths and coordinates: numbers, a viewBox's four, or a percentage
                return preg_match('/^-?[0-9.]+(e[+-]?[0-9]+)?%?(\s+-?[0-9.]+(e[+-]?[0-9]+)?){0,3}\z/i', $value) ? $value : null;
        }
    }
}
