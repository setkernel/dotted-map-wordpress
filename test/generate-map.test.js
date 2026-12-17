/**
 * Tests for the map renderer: assets/js/generate-map.js, and the browser bundle
 * built from it, assets/js/dotted-map-render.min.js, which the admin screens load
 * to render a map before it is saved. Every rendering test runs the bundle, the
 * file sites actually ship, in a context with no require() or Node globals.
 */

const { test } = require('node:test');
const assert = require('node:assert');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const bundlePath = path.join(root, 'assets', 'js', 'dotted-map-render.min.js');

// The bundle as a browser runs it: a classic script that defines window.DottedMapRenderer
function loadBundle() {
    const context = vm.createContext({ URL });
    context.window = context;
    vm.runInContext(fs.readFileSync(bundlePath, 'utf8') + '\nwindow.DottedMapRenderer = DottedMapRenderer;', context);
    return context.DottedMapRenderer;
}
const renderer = loadBundle();

// { status, stdout, stderr } as the old CLI gave: the SVG, or the error message
function run(data) {
    try {
        return { status: 0, stdout: renderer.renderMap(data.config, data.pins), stderr: '' };
    } catch (error) {
        return { status: 1, stdout: '', stderr: String(error && error.message) };
    }
}

test('the shipped bundle is what npm run build makes from the source', () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'dotted-map-build-'));
    const out = path.join(dir, 'bundle.js');
    try {
        const result = spawnSync(process.execPath, [path.join(root, 'scripts', 'build.js'), out], { encoding: 'utf8' });
        assert.strictEqual(result.status, 0, result.stderr);
        assert.ok(fs.readFileSync(out, 'utf8') === fs.readFileSync(bundlePath, 'utf8'),
            'assets/js/dotted-map-render.min.js is stale: run npm run build and commit it');
    } finally {
        fs.rmSync(dir, { recursive: true, force: true });
    }
});

test('the bundle renders the same SVG as the source module', () => {
    const { renderMap } = require('../assets/js/generate-map.js');
    const config = { ...baseConfig, countries: ['US', 'CA'] };
    const pins = [{ lat: 40.7, lng: -74, svgOptions: { color: '#ff0000' }, data: { label: 'NY', url: 'https://example.com' } }];
    assert.strictEqual(renderer.renderMap(config, pins), renderMap(config, pins));
});

test('the bundle loads nothing at run time: no require, import or URL to fetch', () => {
    const source = fs.readFileSync(bundlePath, 'utf8');
    assert.doesNotMatch(source, /\brequire\(|\bimport\(|https?:\/\/(?!dotted-world-map\.com|www\.w3\.org)/);
});


// Same shape the admin saves (class-dotted-map-wp-admin.php): countries and region are null when unset
const baseConfig = {
    width: 400,
    height: 200,
    grid: 'vertical',
    shape: 'circle',
    color: '#333333',
    backgroundColor: '#ffffff',
    radius: 1,
    countries: null,
    region: null
};

test('renders a world map SVG from the config the plugin saves', () => {
    const result = run({ config: baseConfig, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.match(result.stdout, /^<svg /);
    assert.match(result.stdout, /<circle /);
});

test('renders pins with their own colour', () => {
    const result = run({
        config: { ...baseConfig, grid: 'diagonal', shape: 'hexagon' },
        pins: [{ lat: 40.7, lng: -74, svgOptions: { color: '#ff0000', radius: 2 } }]
    });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.match(result.stdout, /#ff0000/);
});

test('rejects out-of-range dimensions', () => {
    const result = run({ config: { ...baseConfig, width: 50 }, pins: [] });
    assert.notStrictEqual(result.status, 0);
    assert.match(result.stderr, /Width must be between 100 and 2000/);
});

test('rejects colours that are not hex codes', () => {
    const result = run({ config: { ...baseConfig, color: 'red"/><script>' }, pins: [] });
    assert.notStrictEqual(result.status, 0);
    assert.match(result.stderr, /valid hex color/);
});

// The default map the plugin creates on activation (dotted-map-wordpress.php)
const defaultConfig = { ...baseConfig, width: 800, height: 400, radius: 2 };

function viewBox(svg) {
    const match = svg.match(/viewBox="-0\.5 -0\.5 ([\d.]+) ([\d.]+)"/);
    assert.ok(match, 'SVG has no viewBox');
    return { width: Number(match[1]), height: Number(match[2]) };
}

test('keeps the default world map small, with dots that do not overlap', () => {
    const result = run({ config: defaultConfig, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.ok(result.stdout.length < 500 * 1024, `default map SVG is ${result.stdout.length} bytes`);
    const dots = (result.stdout.match(/<circle /g) || []).length;
    assert.ok(dots > 1000 && dots < 20000, `default map has ${dots} dots`);
    // Dots sit one viewBox unit apart, so a radius under 0.5 keeps them apart
    const radii = [...result.stdout.matchAll(/<circle [^>]*r="([\d.]+)"/g)].map((m) => Number(m[1]));
    assert.ok(radii.length === dots, 'could not read every dot radius');
    assert.ok(radii.every((r) => r < 0.5), `dot radius ${Math.max(...radii)} makes dots overlap`);
});

test('shows the SVG at the configured display size, with a grid of the same aspect ratio', () => {
    const result = run({ config: defaultConfig, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.match(result.stdout, /^<svg [^>]*width="800" height="400"/);
    const box = viewBox(result.stdout);
    assert.ok(box.width < 800, `grid is ${box.width} dots across, one per pixel`);
    assert.ok(Math.abs(box.width / box.height - 2) < 0.05, `grid is ${box.width}x${box.height}`);
});

test('renders a map filtered by the alpha-2 country codes the admin form asks for', () => {
    const result = run({ config: { ...baseConfig, countries: ['US', 'ca'] }, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.match(result.stdout, /^<svg /);
    assert.match(result.stdout, /<circle /);
});

test('still renders maps saved with the library\'s alpha-3 country codes', () => {
    const result = run({ config: { ...baseConfig, countries: ['USA'] }, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.match(result.stdout, /<circle /);
});

test('rejects unknown country codes, naming them, and prints nothing to stdout', () => {
    const result = run({ config: { ...baseConfig, countries: ['US', 'ZZ'] }, pins: [] });
    assert.notStrictEqual(result.status, 0);
    assert.strictEqual(result.stdout, '');
    assert.match(result.stderr, /ZZ/);
});

test('every alpha-2 code the plugin accepts maps to a country the library has', () => {
    const codes = require('../assets/js/country-codes.json');
    const { DottedMap } = require('dotted-world-map');
    assert.ok(Object.keys(codes).length > 170);
    for (const [alpha2, id] of Object.entries(codes)) {
        assert.match(alpha2, /^[A-Z]{2}$/);
        // The library throws "Invalid country codes" for an id it does not have
        assert.doesNotThrow(() => new DottedMap({ width: 10, height: 10, countries: [id] }), `${alpha2} maps to ${id}`);
    }
});

test('keeps hexagon dots apart on both grids, like circles', () => {
    for (const grid of ['vertical', 'diagonal']) {
        for (const radius of [2, 4]) {
            const result = run({ config: { ...defaultConfig, shape: 'hexagon', grid, radius }, pins: [] });
            assert.strictEqual(result.status, 0, result.stderr);
            const hexagons = [...result.stdout.matchAll(/<polygon points="([^"]+)"/g)].map((m) =>
                m[1].split(' ').map((point) => point.split(',').map(Number))
            );
            assert.ok(hexagons.length > 1000, `${grid} map has ${hexagons.length} hexagons`);
            // Neighbouring dots sit one viewBox unit apart on both grids, so a hexagon
            // reaching under 0.5 from its centre keeps clear of every neighbour
            const reach = Math.max(...hexagons.map((points) => {
                const cx = points.reduce((sum, [x]) => sum + x, 0) / points.length;
                const cy = points.reduce((sum, [, y]) => sum + y, 0) / points.length;
                return Math.max(...points.map(([x, y]) => Math.hypot(x - cx, y - cy)));
            }));
            assert.ok(reach < 0.5, `${grid} hexagons of radius ${radius} px reach ${reach} grid units`);
        }
    }
});

// Pins the admin saves: { lat, lng, svgOptions: { color }, data: { label, url } }
test('prints labelled and linked pins as dotted-map-pin elements, escaping their text', () => {
    const result = run({
        config: baseConfig,
        pins: [
            { lat: 40.7, lng: -74, svgOptions: { color: '#ff0000' }, data: { label: 'New "York" <b>&', url: 'https://example.com/?a=1&b="2"' } },
            { lat: 51.5, lng: -0.1, svgOptions: { color: '#00ff00' }, data: { label: 'London' } }
        ]
    });
    assert.strictEqual(result.status, 0, result.stderr);
    const pins = result.stdout.match(/<(a|g) class="dotted-map-pin"[^>]*>.*?<\/\1>/gs) || [];
    assert.strictEqual(pins.length, 2, result.stdout.slice(-1000));
    assert.match(pins[0], /^<a class="dotted-map-pin" href="https:\/\/example\.com\/\?a=1&amp;b=&quot;2&quot;"/);
    assert.match(pins[0], /aria-label="New &quot;York&quot; &lt;b&gt;&amp;"/);
    assert.match(pins[0], /<title>New &quot;York&quot; &lt;b&gt;&amp;<\/title>/);
    assert.match(pins[1], /^<g class="dotted-map-pin" data-tooltip="London"/);
    assert.doesNotMatch(result.stdout, /<b>/);
});

test('never prints a pin link that is not http(s), or pin markup from other pin fields', () => {
    const result = run({
        config: baseConfig,
        pins: [
            { lat: 40.7, lng: -74, data: { label: 'x', url: 'javascript:alert(1)' } },
            { lat: 41, lng: -73, data: { label: 'y', url: ' data:text/html,<script>alert(1)</script>' } },
            { lat: 42, lng: -72, svgOptions: { color: '"/><script>alert(1)</script>' }, data: { label: 'z' } }
        ]
    });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.doesNotMatch(result.stdout, /javascript:|data:text|<script/);
    assert.doesNotMatch(result.stdout, /<a /);
    assert.strictEqual((result.stdout.match(/class="dotted-map-pin"/g) || []).length, 3);
});

// Size of a polygon: its corners' reach from the centre, and its extent across
function polygonSize(svg, color) {
    // A dot has no fill of its own: the group around the dots has it
    const match = svg.match(new RegExp('<polygon points="([^"]+)"' + (color ? ' fill="' + color + '"' : '/>')));
    assert.ok(match, 'no polygon in ' + color);
    const points = match[1].split(' ').map((point) => point.split(',').map(Number));
    const cx = points.reduce((sum, [x]) => sum + x, 0) / points.length;
    const cy = points.reduce((sum, [, y]) => sum + y, 0) / points.length;
    return Math.max(...points.map(([x, y]) => Math.hypot(x - cx, y - cy)));
}

test('draws a hexagon with its corners at the configured radius, and a pin as big as a dot unless it has a radius', () => {
    // 2 px radius on a 5 px dot spacing: 0.4 grid units
    const config = { ...baseConfig, shape: 'hexagon', radius: 2 };
    const result = run({
        config,
        pins: [
            { lat: 40.7, lng: -74, svgOptions: { color: '#ff0000' } },
            { lat: 51.5, lng: -0.1, svgOptions: { color: '#00ff00', radius: 4 } }
        ]
    });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.ok(Math.abs(polygonSize(result.stdout) - 0.4) < 0.01);
    assert.ok(Math.abs(polygonSize(result.stdout, '#ff0000') - 0.4) < 0.01);
    assert.ok(Math.abs(polygonSize(result.stdout, '#00ff00') - 0.8) < 0.01);
});

test('does not hide the map from screen readers: the PHP side names it', () => {
    const result = run({ config: baseConfig, pins: [] });
    assert.strictEqual(result.status, 0, result.stderr);
    assert.doesNotMatch(result.stdout.slice(0, 300), /aria-hidden/);
});

test('draws only the region the config names', () => {
    const world = run({ config: baseConfig, pins: [] });
    const region = { lat: { min: 35, max: 70 }, lng: { min: -10, max: 40 } };
    const europe = run({ config: { ...baseConfig, region }, pins: [] });
    assert.strictEqual(europe.status, 0, europe.stderr);
    assert.notStrictEqual(europe.stdout, world.stdout);
    assert.match(europe.stdout, /<circle /);
});
