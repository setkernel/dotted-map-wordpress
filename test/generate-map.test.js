/**
 * Tests for assets/js/generate-map.js, the server-side renderer that
 * includes/class-dotted-map-wp-frontend.php runs with `node <script> <json-file>`.
 */

const { test } = require('node:test');
const assert = require('node:assert');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const script = path.join(__dirname, '..', 'assets', 'js', 'generate-map.js');

function run(data) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'dotted-map-test-'));
    const file = path.join(dir, 'input.json');
    fs.writeFileSync(file, JSON.stringify(data));
    try {
        // A full map is several MB of SVG, over spawnSync's 1 MB default
        return spawnSync(process.execPath, [script, file], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    } finally {
        fs.rmSync(dir, { recursive: true, force: true });
    }
}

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

test('fails with usage when no input file is given', () => {
    const result = spawnSync(process.execPath, [script], { encoding: 'utf8' });
    assert.notStrictEqual(result.status, 0);
    assert.match(result.stderr, /Usage/);
});

test('says why the library failed to load, and prints nothing to stdout', () => {
    // A copy outside the repo has no node_modules to resolve the library from
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'dotted-map-test-'));
    const copy = path.join(dir, 'generate-map.js');
    fs.copyFileSync(script, copy);
    try {
        const result = spawnSync(process.execPath, [copy], { encoding: 'utf8', env: { ...process.env, NODE_PATH: '' } });
        assert.notStrictEqual(result.status, 0);
        assert.strictEqual(result.stdout, '');
        assert.match(result.stderr, /could not load @setkernel\/dotted-map-next.*Cannot find module/);
    } finally {
        fs.rmSync(dir, { recursive: true, force: true });
    }
});
