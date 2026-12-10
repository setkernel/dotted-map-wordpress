# AGENTS.md

What anyone, person or coding agent, needs to know to work in **this** repository.
`CLAUDE.md` only points here. Org-wide rules (tracking work on the board, when to stop and ask,
secrets, branches and commits, the end-of-run report) come from setkernel's central agent setup
(https://github.com/setkernel/hq/blob/main/docs/repo-standard.md); don't repeat them here.

## What this repo is
A WordPress plugin (PHP 7.4+, WordPress 5.0+) that lets site admins build dotted SVG maps and
embed them with the `[dotted-map id="N"]` shortcode. It renders maps with
[`@setkernel/dotted-map-next`](https://github.com/setkernel/dotted-map-next) and runs inside
whatever WordPress site installs it.

## Commands
Prerequisites: Node.js 24 and the PHP CLI (`php`) on PATH.
```sh
# install:  npm ci                   # from package-lock.json; pulls @setkernel/dotted-map-next for server-side rendering
# dev:      symlink this folder into a local WordPress wp-content/plugins/ and activate it
# test:     npm test                 # node:test on generate-map.js (test/, about 10 s, renders real maps), then the PHP script in tests/
# lint:     npm run lint             # lint:js (node --check) + lint:php (php -l on every .php file)
# build:    none (plain PHP, CSS and JS, no compile step; `npm run build` is a no-op)
```
CI (`.github/workflows/ci.yml`, the hq caller) runs `npm ci && npm run lint && npm test`; run the same before you commit.

## Deploy
No deploy. Nothing in this repo publishes the plugin; sites install it by copying the folder
into `wp-content/plugins/`. No Infisical project.

## Layout
- `dotted-map-wordpress.php`: plugin header, constants and the one main class: requirements notice, action links,
  activation (the table and a default world map, on every site when network-activated), the schema upgrade check, deactivation.
- `uninstall.php`: drops the table, options and cached SVGs on every site.
- `includes/`: PHP classes. `-database` (the `{prefix}dotted_maps` table, options, schema version `DB_VERSION`), `-admin`
  (admin menu, settings, admin AJAX), `-frontend` (shortcode, rendering, cache).
- `assets/css/`, `assets/js/`: admin and frontend styles and scripts.
- `assets/js/generate-map.js`: Node CLI the PHP side runs for server-side SVG rendering.
- `test/`: `node:test` tests for `generate-map.js`. `tests/`: plain PHP scripts, no WordPress needed. There is no WordPress test harness yet.

## Traps and don't-touch
- Server-side rendering shells out: `Dotted_Map_WP_Frontend` calls `shell_exec('node …')` on
  `assets/js/generate-map.js` with a temp JSON file. If Node or `node_modules` is missing it
  silently falls back to a "Loading map..." placeholder SVG, so a broken render can look like a slow one.
- `generate-map.js` writes its errors to stderr, which `shell_exec` drops, so every server-side
  render failure also turns into that silent placeholder.
- `generate-map.js` must keep printing only the SVG to stdout; anything else ends up in the page.
  It re-validates the map config and country codes it gets for the same reason; pin `svgOptions` and `data` are passed through unchecked.
- Country codes: the plugin validates ISO-3166 alpha-2 codes (`US`), but `@setkernel/dotted-map-next`
  expects alpha-3 (`USA`). Country-filtered maps fail server-side (`Invalid country codes: US`) and fall back to the placeholder.
- Rendered SVG is cached in transients keyed on the map config and pins. Clear transients (or
  use `cache="false"`) when testing rendering changes.
- `dotted_map_render` is registered for logged-out users too (`wp_ajax_nopriv_`), so treat its input as public.
  A render costs seconds of CPU, so that endpoint always serves from the transient cache, even with caching off.
  Treat admin UI input and shortcode attributes as hostile too: sanitize on input, escape on output.
- Agents must not edit `.github/workflows/`; put any proposed workflow YAML in the PR description instead.
