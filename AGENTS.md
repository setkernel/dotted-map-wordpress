# AGENTS.md

What anyone, person or coding agent, needs to know to work in **this** repository.
`CLAUDE.md` only points here. Org-wide rules (tracking work on the board, when to stop and ask,
secrets, branches and commits, the end-of-run report) come from setkernel's central agent setup
(https://github.com/setkernel/hq/blob/main/docs/repo-standard.md); don't repeat them here.

## What this repo is
A WordPress plugin (PHP 7.4+, WordPress 5.0+) that lets site admins build dotted SVG maps and
embed them with the `[dotted-map id="N"]` shortcode. It renders maps with
[`dotted-world-map`](https://dotted-world-map.com) and runs inside
whatever WordPress site installs it.

## Commands
Prerequisites (development only; the plugin needs no Node.js on the server): Node.js 26 and the PHP CLI (`php`) on PATH.
```sh
# install:  npm ci                   # from package-lock.json; dev dependencies only: dotted-world-map and esbuild
# dev:      symlink this folder into a local WordPress wp-content/plugins/ and activate it
# test:     npm test                 # node:test on the renderer bundle (test/, renders real maps, checks the bundle is fresh), then the PHP scripts in tests/
# lint:     npm run lint             # lint:js (node --check) + lint:php (php -l on every .php file)
# build:    npm run build            # bundles assets/js/generate-map.js + dotted-world-map into assets/js/dotted-map-render.min.js; commit the result
```
CI (`.github/workflows/ci.yml`) runs `npm ci --ignore-scripts`, `npm run lint` and `npm test` on GitHub's runners; run the same before you commit.
It stands alone because this repo is public: hq is private, and strangers' pull requests must not reach setkernel's runners.

## Deploy
No deploy. Raghav publishes a GitHub release from a tag `vX.Y.Z` with `dotted-map-wordpress.zip`, built by
`git archive --prefix=dotted-map-wordpress/ -o dotted-map-wordpress.zip vX.Y.Z`. The folder name must stay the same, or WordPress
installs an update beside the old version (GitHub's own source zip has the version in it). `.gitattributes` leaves the development files out. The version is in the plugin header, `DOTTED_MAP_WP_VERSION`, `package.json`, its lockfile and
`readme.txt` (stable tag). No Infisical project.

## Layout
- `dotted-map-wordpress.php`: plugin header, constants and the one main class: requirements notice, action links,
  activation (the table and a default world map, on every site when network-activated), the schema upgrade check, deactivation.
- `uninstall.php`: drops the table, options and cached SVGs on every site.
- `includes/`: PHP classes. `-database` (the `{prefix}dotted_maps` table with each map's saved `svg`, options, schema version `DB_VERSION`), `-admin`
  (admin menu, settings, admin AJAX), `-frontend` (shortcode, serving the saved SVG), `-svg` (sanitiser for the posted SVG).
- `assets/css/`, `assets/js/`: admin and frontend styles and scripts.
- `assets/js/dotted-map-render.LICENSES.txt`: the bundled libraries' licences; update it with them.
- `assets/js/generate-map.js`: the renderer, `renderMap(config, pins)` to SVG. `scripts/build.js` bundles it with
  dotted-world-map into `assets/js/dotted-map-render.min.js` (`window.DottedMapRenderer`), which only the admin screens load.
- `test/`: `node:test` tests for the bundle. `tests/`: plain PHP scripts, no WordPress needed. There is no WordPress test harness yet.

## Traps and don't-touch
- Nothing renders on the server, and no PHP path may start a process (`tests/test-server-render.php` checks).
  admin.js renders with `window.DottedMapRenderer` and posts the SVG with the map; `Dotted_Map_WP_Svg::sanitize`
  keeps only the elements and attributes `generate-map.js` prints. A change to the renderer's markup needs the
  sanitiser's allow-list to match, or saves fail or lose parts of the map.
- `assets/js/dotted-map-render.min.js` is built and committed: run `npm run build` after changing `generate-map.js`
  or the library; `npm test` fails while the bundle is stale.
- Maps saved before the `svg` column (`DB_VERSION` 1.1.0) have no SVG: the frontend serves their old cached
  server render once and saves it, else "Map unavailable"; the All Maps cards render the rest in the browser
  (`dotted_map_store_svg`), and an admin notice counts what is left.
- `generate-map.js` re-validates the map config and country codes it gets; pin `svgOptions` and `data` are passed through unchecked
  (except that a pin `radius` is scaled from pixels to grid units like the dots).
- Map width, height and dot radius are display pixels, not the library's dot grid: `generate-map.js`
  picks a dot spacing (constants at its top) and passes the grid size to the library. Passing pixels
  straight through makes one dot per pixel (a 5.5 MB SVG for the default map, #15).
- Country codes: the admin takes ISO-3166 alpha-2 codes (`US`); `dotted-world-map` keys
  countries by alpha-3 ids (`USA`). `assets/js/country-codes.json` maps one to the other, holds only
  countries the library has, and is read by both `generate-map.js` and `validate_config`.
- The `dotted_map_{id}_v2_…` transients (`Dotted_Map_WP_Frontend::cache_key()`) are old server renders: only
  read, to migrate a map without a saved SVG, and cleared on save, delete, deactivate and uninstall. The cache
  settings and `cache="false"` no longer change anything.
- `dotted_map_render` is registered for logged-out users too (`wp_ajax_nopriv_`), so treat its input as public.
  It stays because `window.DottedMapWordPress.reloadMap` in `frontend.js` calls it; the shortcode prints
  the SVG inline and does not. It checks a logged-out nonce, so on full-page-cached sites an old page's
  `reloadMap` can fail the check. It serves the saved SVG and renders nothing.
  Treat admin UI input and shortcode attributes as hostile too: sanitize on input, escape on output.
- Public repo: issues, pull requests and logs are readable by anyone. No secrets, internal host names or private repo details.
