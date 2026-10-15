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
```sh
# install:  npm install              # optional: pulls @setkernel/dotted-map-next for server-side rendering
# dev:      symlink this folder into a local WordPress wp-content/plugins/ and activate it
# test:     npm test                   # plain PHP scripts in tests/, no WordPress needed
# lint:     php -l dotted-map-wordpress.php includes/*.php && node --check assets/js/*.js
# build:    none (plain PHP, CSS and JS, no compile step)
```
There is no CI in this repo, so run the lint line above yourself.

## Deploy
No deploy. Nothing in this repo publishes the plugin; sites install it by copying the folder
into `wp-content/plugins/`. No Infisical project.

## Layout
- `dotted-map-wordpress.php`: plugin header, constants, activation (creates the table and a default world map).
- `includes/`: PHP classes. `-database` (the `{prefix}dotted_maps` table and options), `-admin`
  (admin menu, settings, admin AJAX), `-frontend` (shortcode, rendering, cache), `class-dotted-map-wp.php` (core helpers).
- `assets/css/`, `assets/js/`: admin and frontend styles and scripts.
- `assets/js/generate-map.js`: Node CLI the PHP side runs for server-side SVG rendering.

## Traps and don't-touch
- Server-side rendering shells out: `Dotted_Map_WP_Frontend` calls `shell_exec('node …')` on
  `assets/js/generate-map.js` with a temp JSON file. If Node or `node_modules` is missing it
  silently falls back to a "Loading map..." placeholder SVG, so a broken render can look like a slow one.
- `generate-map.js` must keep printing only the SVG to stdout; anything else ends up in the page.
- Rendered SVG is cached in transients keyed on the map config and pins. Clear transients (or
  use `cache="false"`) when testing rendering changes.
- `dotted_map_render` is registered for logged-out users too (`wp_ajax_nopriv_`), so treat its input as public.
- There is no `.gitignore`: don't commit `node_modules/` or `package-lock.json` by accident.
- The README links to `screenshots/` images that are not in the repo.
