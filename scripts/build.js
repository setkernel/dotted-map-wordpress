/**
 * Bundles assets/js/generate-map.js and dotted-world-map into one self-contained
 * browser script, assets/js/dotted-map-render.min.js, that defines
 * window.DottedMapRenderer.renderMap(config, pins). The bundle is committed:
 * sites install the plugin by copying the folder, with no npm on the server.
 *
 * Run: npm run build   (node scripts/build.js <outfile> writes it elsewhere, for the up-to-date test)
 */

const path = require('node:path');
const esbuild = require('esbuild');

const root = path.join(__dirname, '..');

esbuild.buildSync({
    entryPoints: [path.join(root, 'assets', 'js', 'generate-map.js')],
    outfile: process.argv[2] || path.join(root, 'assets', 'js', 'dotted-map-render.min.js'),
    bundle: true,
    format: 'iife',
    globalName: 'DottedMapRenderer',
    platform: 'browser',
    target: 'es2018',
    minify: true,
    legalComments: 'inline',
    banner: {
        js: '/*! Dotted Map WordPress map renderer. Bundles dotted-world-map (MIT), @turf/boolean-point-in-polygon, @turf/helpers, @turf/invariant, point-in-polygon-hao (MIT) and robust-predicates (Unlicense); built by scripts/build.js from assets/js/generate-map.js. */'
    },
    logLevel: 'warning'
});
