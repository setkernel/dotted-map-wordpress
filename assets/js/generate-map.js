/**
 * Renders a map's SVG from the config and pins the admin saves, with the
 * dotted-world-map library. `npm run build` bundles this file and the library
 * into assets/js/dotted-map-render.min.js, which the plugin's admin screens load
 * as window.DottedMapRenderer: the admin's browser renders the map and the plugin
 * saves the SVG with it, so the web server needs no Node.js.
 */

const { DottedMap } = require('dotted-world-map');

// Dot spacing in pixels: at least MIN_DOT_SPACING, SPACING_PER_RADIUS times the dot's
// outer radius (so dots of either shape never touch), and wide enough for at most
// MAX_DOTS grid cells
const MIN_DOT_SPACING = 4;
const SPACING_PER_RADIUS = 2.5;
const MAX_DOTS = 10000;

// The admin form takes ISO 3166 alpha-2 codes (US); the library keys countries by its
// own ids, which are alpha-3 (USA). Also accept those ids, as maps saved before took them.
const COUNTRY_IDS = require('./country-codes.json');

function toLibraryCountries(countries) {
    const known = new Set(Object.values(COUNTRY_IDS));
    const ids = [];
    const unknown = [];
    for (const country of countries) {
        const code = String(country).trim().toUpperCase();
        if (COUNTRY_IDS[code]) {
            ids.push(COUNTRY_IDS[code]);
        } else if (known.has(code)) {
            ids.push(code);
        } else {
            unknown.push(country);
        }
    }
    if (unknown.length > 0) {
        throw new Error(`Unknown country codes: ${unknown.join(', ')}`);
    }
    return ids;
}

// Text for an SVG attribute or element: pin labels and links come from the admin
function escapeXml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// A pin link, or '' unless it is an absolute http(s) URL
function safePinUrl(value) {
    if (typeof value !== 'string') {
        return '';
    }
    const trimmed = value.trim();
    try {
        // Browsers parse the href the same way, so this is the scheme they would follow
        const url = new URL(trimmed);
        return (url.protocol === 'http:' || url.protocol === 'https:') && url.hostname ? trimmed : '';
    } catch (error) {
        return '';
    }
}

// Markup for the pins with a label or a link: a transparent hit area over the
// pin's dot, which frontend.js gives a tooltip. A linked pin is an SVG <a>, so it
// works with a keyboard and without JavaScript; its label is its accessible name.
function pinMarkup(map, pins, hitRadius) {
    let markup = '';
    for (const pin of pins) {
        const data = pin && typeof pin.data === 'object' && pin.data ? pin.data : {};
        const label = typeof data.label === 'string' ? data.label.trim() : '';
        const url = safePinUrl(data.url);
        const lat = parseFloat(pin && pin.lat);
        const lng = parseFloat(pin && pin.lng);
        if ((!label && !url) || !Number.isFinite(lat) || !Number.isFinite(lng)) {
            continue;
        }
        const point = map.getPin({ lat, lng });
        if (!point || !Number.isFinite(point.x) || !Number.isFinite(point.y)) {
            continue;
        }
        const name = escapeXml(label || url);
        const title = `<title>${name}</title>`;
        const hitArea = `<circle cx="${point.x}" cy="${point.y}" r="${hitRadius}" fill="transparent" />`;
        const tooltip = label ? ` data-tooltip="${escapeXml(label)}"` : '';
        if (url) {
            markup += `<a class="dotted-map-pin" href="${escapeXml(url)}" aria-label="${name}"${tooltip}>${title}${hitArea}</a>`;
        } else {
            markup += `<g class="dotted-map-pin"${tooltip}>${title}${hitArea}</g>`;
        }
    }
    return markup;
}

/**
 * The map's SVG for a config and pins in the shape the plugin saves. Throws an
 * Error that says what is wrong when the config is not one the plugin allows.
 */
function renderMap(config, pins) {
    // Validate required configuration
    if (!config || !config.width || !config.height) {
        throw new Error('Missing required configuration (width, height)');
    }

    // Width, height and radius are display sizes in pixels
    const width = parseInt(config.width, 10);
    const height = parseInt(config.height, 10);
    const radius = parseFloat(config.radius) || 2;
    const grid = config.grid || 'vertical';
    const shape = config.shape || 'circle';
    const color = config.color || '#333333';
    const backgroundColor = config.backgroundColor || '#ffffff';

    // Validate map settings
    if (!(width >= 100 && width <= 2000)) {
        throw new Error('Width must be between 100 and 2000');
    }
    if (!(height >= 100 && height <= 2000)) {
        throw new Error('Height must be between 100 and 2000');
    }
    if (!['vertical', 'diagonal'].includes(grid)) {
        throw new Error('Grid must be either "vertical" or "diagonal"');
    }
    if (!['circle', 'hexagon'].includes(shape)) {
        throw new Error('Shape must be either "circle" or "hexagon"');
    }
    if (!/^#[0-9A-Fa-f]{6}$/.test(color)) {
        throw new Error('Color must be a valid hex color code');
    }
    if (!/^#[0-9A-Fa-f]{6}$/.test(backgroundColor)) {
        throw new Error('Background color must be a valid hex color code');
    }
    if (radius < 0.1 || radius > 10) {
        throw new Error('Radius must be between 0.1 and 10');
    }

    // The library puts one dot per unit of its grid. Pick the pixels between dots
    // so dots of this radius never touch and the map has at most MAX_DOTS grid cells.
    const spacing = Math.max(MIN_DOT_SPACING, radius * SPACING_PER_RADIUS, Math.sqrt((width * height) / MAX_DOTS));
    // Pixels to grid units, to 3 decimals: every dot repeats it in the SVG
    const toGridUnits = (pixels) => Math.round((pixels / spacing) * 1000) / 1000;
    // The library's radius of a hexagon is its distance from the centre to the middle of
    // a side (a circle's is its radius), so its corners reach 2/√3 times that. Scale it
    // so that for both shapes the configured radius is the dot's outer radius.
    const radiusPerLibraryRadius = shape === 'hexagon' ? 2 / Math.sqrt(3) : 1;
    const toLibraryRadius = (pixels) => toGridUnits(pixels / radiusPerLibraryRadius);
    const mapSettings = {
        width: Math.max(1, Math.round(width / spacing)),
        height: Math.max(1, Math.round(height / spacing)),
        grid
    };

    // The library rejects null for these, so only pass them when set
    if (Array.isArray(config.countries) && config.countries.length > 0) {
        mapSettings.countries = toLibraryCountries(config.countries);
    }
    if (config.region) {
        mapSettings.region = config.region;
    }

    const map = new DottedMap(mapSettings);

    // Pins: one the library refuses is left out, not the whole map
    if (Array.isArray(pins)) {
        pins.forEach(pin => {
            try {
                if (pin && pin.lat && pin.lng) {
                    const svgOptions = { ...(pin.svgOptions || {}) };
                    // Pin radii are pixels too: scale them to grid units like the dots.
                    // The library's default pin is twice the dot radius: pass the dot radius.
                    const pinRadius = parseFloat(svgOptions.radius);
                    svgOptions.radius = toLibraryRadius(Number.isFinite(pinRadius) ? pinRadius : radius);
                    map.addPin({
                        lat: parseFloat(pin.lat),
                        lng: parseFloat(pin.lng),
                        data: pin.data || {},
                        svgOptions
                    });
                }
            } catch (error) {
                // Skip the invalid pin
            }
        });
    }

    // Generate SVG, with the radius in grid units
    let svg = map.getSVG({ shape, color, backgroundColor, radius: toLibraryRadius(radius) });

    // Labelled and linked pins, over the dots; the hit area is at least 12 px across
    const pinsMarkup = Array.isArray(pins) ? pinMarkup(map, pins, toGridUnits(Math.max(6, radius * 2))) : '';
    if (pinsMarkup) {
        svg = svg.replace(/<\/svg>\s*$/, `${pinsMarkup}</svg>`);
    }

    // The library only sets a viewBox: show the map at the configured size
    // (frontend.css lets it shrink to its container, keeping the aspect ratio).
    // It marks a map with no title aria-hidden; the PHP side names the map (role,
    // aria-label, <title>), so drop that or the name would be hidden.
    return svg.replace(/^<svg ([^>]*?) aria-hidden="true"/, '<svg $1').replace(/^<svg /, `<svg width="${width}" height="${height}" `);
}

module.exports = { renderMap };
