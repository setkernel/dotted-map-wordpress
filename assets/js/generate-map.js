#!/usr/bin/env node

/**
 * Node.js script to generate dotted maps server-side
 * This script uses the dotted-world-map library to generate SVG maps
 */

const fs = require('fs');
const path = require('path');

// Check if dotted-world-map is available
let DottedMap;
try {
    DottedMap = require('dotted-world-map').DottedMap;
} catch (error) {
    console.error('Error: could not load dotted-world-map (run npm ci):', error.message);
    process.exit(1);
}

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

// Get input file from command line arguments
const inputFile = process.argv[2];

if (!inputFile) {
    console.error('Usage: node generate-map.js <input-file>');
    process.exit(1);
}

// Check if input file exists
if (!fs.existsSync(inputFile)) {
    console.error('Error: Input file does not exist');
    process.exit(1);
}

try {
    // Read and parse input data
    const inputData = fs.readFileSync(inputFile, 'utf8');
    const data = JSON.parse(inputData);
    
    const { config, pins } = data;
    
    // Validate required configuration
    if (!config || !config.width || !config.height) {
        console.error('Error: Missing required configuration (width, height)');
        process.exit(1);
    }
    
    // Width, height and radius are display sizes in pixels
    const width = parseInt(config.width);
    const height = parseInt(config.height);
    const radius = parseFloat(config.radius) || 2;
    const grid = config.grid || 'vertical';
    
    // Validate map settings
    if (width < 100 || width > 2000) {
        console.error('Error: Width must be between 100 and 2000');
        process.exit(1);
    }
    
    if (height < 100 || height > 2000) {
        console.error('Error: Height must be between 100 and 2000');
        process.exit(1);
    }
    
    if (!['vertical', 'diagonal'].includes(grid)) {
        console.error('Error: Grid must be either "vertical" or "diagonal"');
        process.exit(1);
    }
    
    // The library puts one dot per unit of its grid. Pick the pixels between dots
    // so dots of this radius never touch and the map has at most MAX_DOTS grid cells.
    const spacing = Math.max(MIN_DOT_SPACING, radius * SPACING_PER_RADIUS, Math.sqrt((width * height) / MAX_DOTS));
    // Pixels to grid units, to 3 decimals: every dot repeats it in the SVG
    const toGridUnits = (pixels) => Math.round((pixels / spacing) * 1000) / 1000;
    // The library's radius of a hexagon is its distance from the centre to the middle of
    // a side (a circle's is its radius), so its corners reach 2/√3 times that. Scale it
    // so that for both shapes the configured radius is the dot's outer radius.
    const radiusPerLibraryRadius = config.shape === 'hexagon' ? 2 / Math.sqrt(3) : 1;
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
    
    // Create dotted map instance
    const map = new DottedMap(mapSettings);
    
    // Add pins if provided
    if (pins && Array.isArray(pins)) {
        pins.forEach(pin => {
            try {
                if (pin.lat && pin.lng) {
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
                console.error('Warning: Invalid pin data:', pin, error.message);
            }
        });
    }
    
    // Generate SVG settings
    const svgSettings = {
        shape: config.shape || 'circle',
        color: config.color || '#333333',
        backgroundColor: config.backgroundColor || '#ffffff',
        radius
    };
    
    // Validate SVG settings
    if (!['circle', 'hexagon'].includes(svgSettings.shape)) {
        console.error('Error: Shape must be either "circle" or "hexagon"');
        process.exit(1);
    }
    
    if (!/^#[0-9A-Fa-f]{6}$/.test(svgSettings.color)) {
        console.error('Error: Color must be a valid hex color code');
        process.exit(1);
    }
    
    if (!/^#[0-9A-Fa-f]{6}$/.test(svgSettings.backgroundColor)) {
        console.error('Error: Background color must be a valid hex color code');
        process.exit(1);
    }
    
    if (svgSettings.radius < 0.1 || svgSettings.radius > 10) {
        console.error('Error: Radius must be between 0.1 and 10');
        process.exit(1);
    }
    
    // Generate SVG, with the radius in grid units
    let svg = map.getSVG({ ...svgSettings, radius: toLibraryRadius(radius) });
    
    // Labelled and linked pins, over the dots; the hit area is at least 12 px across
    const pinsMarkup = Array.isArray(pins) ? pinMarkup(map, pins, toGridUnits(Math.max(6, radius * 2))) : '';
    if (pinsMarkup) {
        svg = svg.replace(/<\/svg>\s*$/, `${pinsMarkup}</svg>`);
    }

    // The library only sets a viewBox: show the map at the configured size
    // (frontend.css lets it shrink to its container, keeping the aspect ratio).
    // It marks a map with no title aria-hidden; the PHP side names the map (role,
    // aria-label, <title>), so drop that or the name would be hidden.
    console.log(svg.replace(/^<svg ([^>]*?) aria-hidden="true"/, '<svg $1').replace(/^<svg /, `<svg width="${width}" height="${height}" `));

} catch (error) {
    console.error('Error generating map:', error.message);
    process.exit(1);
}