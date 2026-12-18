/**
 * Renders the WordPress.org directory assets in .wordpress-org/ (banners, icons and
 * the screenshots readme.txt lists) with the plugin's own renderer: the shipped
 * bundle, assets/js/dotted-map-render.min.js, run as a browser runs it. No text and
 * no fonts are drawn, so the images need no font files.
 *
 * Needs rsvg-convert on PATH (librsvg: apt install librsvg2-bin, brew install librsvg).
 * Run: node scripts/wporg-assets.js   (after npm run build when the renderer changed)
 */

const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');

const root = path.join(__dirname, '..');
const outDir = path.join(root, '.wordpress-org');

// The bundle as the admin screens load it: a classic script that defines window.DottedMapRenderer
const context = vm.createContext({ URL });
context.window = context;
vm.runInContext(fs.readFileSync(path.join(root, 'assets', 'js', 'dotted-map-render.min.js'), 'utf8')
    + '\nwindow.DottedMapRenderer = DottedMapRenderer;', context);
const { renderMap } = context.DottedMapRenderer;

// A map config in the shape the admin saves it
function config(overrides) {
    return {
        width: 800, height: 400, grid: 'vertical', shape: 'circle',
        color: '#333333', backgroundColor: '#ffffff', radius: 2,
        countries: null, region: null, ...overrides
    };
}

const cities = [
    { lat: 40.71, lng: -74.01, label: 'New York' },
    { lat: 51.51, lng: -0.13, label: 'London' },
    { lat: 35.68, lng: 139.69, label: 'Tokyo' },
    { lat: -33.87, lng: 151.21, label: 'Sydney' },
    { lat: -23.55, lng: -46.63, label: 'São Paulo' },
    { lat: 28.61, lng: 77.21, label: 'New Delhi' },
    { lat: -1.29, lng: 36.82, label: 'Nairobi' }
];
function pins(color, radius) {
    return cities.map(({ lat, lng, label }) => ({ lat, lng, svgOptions: { color, radius }, data: { label } }));
}

// Banners: the world on a dark background with pins, at both directory sizes
function banner(scale) {
    return renderMap(
        config({ width: 772 * scale, height: 250 * scale, grid: 'diagonal', color: '#5eead4', backgroundColor: '#0f172a', radius: 1.6 * scale }),
        pins('#f97316', 3.2 * scale)
    );
}

// Icons: the Americas in hexagons, cropped to a square
function icon(size) {
    return renderMap(config({
        width: size, height: size, shape: 'hexagon', grid: 'diagonal',
        color: '#0f766e', backgroundColor: '#f0fdfa', radius: size / 64,
        region: { lat: { min: -50, max: 65 }, lng: { min: -130, max: -35 } }
    }), []);
}

const images = {
    'banner-772x250': banner(1),
    'banner-1544x500': banner(2),
    'icon-128x128': icon(128),
    'icon-256x256': icon(256),
    // Screenshots, in readme.txt's order
    'screenshot-1': renderMap(config({ width: 1200, height: 600, radius: 2.5 }), []),
    'screenshot-2': renderMap(
        config({ width: 1200, height: 900, countries: ['FR', 'DE', 'ES', 'IT', 'PL', 'GB', 'IE', 'PT', 'NL', 'BE'], color: '#1d4ed8', backgroundColor: '#eff6ff', radius: 4 }),
        [
            { lat: 48.86, lng: 2.35, svgOptions: { color: '#dc2626', radius: 9 }, data: { label: 'Paris' } },
            { lat: 52.52, lng: 13.41, svgOptions: { color: '#dc2626', radius: 9 }, data: { label: 'Berlin' } },
            { lat: 40.42, lng: -3.70, svgOptions: { color: '#dc2626', radius: 9 }, data: { label: 'Madrid' } }
        ]
    ),
    'screenshot-3': renderMap(config({ width: 1200, height: 600, shape: 'hexagon', grid: 'diagonal', color: '#e2e8f0', backgroundColor: '#1e293b', radius: 3 }), pins('#facc15', 7))
};

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'wporg-assets-'));
try {
    fs.mkdirSync(outDir, { recursive: true });
    for (const [name, svg] of Object.entries(images)) {
        const svgPath = path.join(tmp, `${name}.svg`);
        fs.writeFileSync(svgPath, svg);
        const result = spawnSync('rsvg-convert', ['--format=png', '--output', path.join(outDir, `${name}.png`), svgPath], { encoding: 'utf8' });
        if (result.error || result.status !== 0) {
            throw new Error(`rsvg-convert failed on ${name}: ${result.error ? result.error.message : result.stderr}`);
        }
        console.log(`.wordpress-org/${name}.png`);
    }
} finally {
    fs.rmSync(tmp, { recursive: true, force: true });
}
