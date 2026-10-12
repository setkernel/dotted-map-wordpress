# AGENTS.md

Notes for anyone (human or coding agent) working in this repo. See README.md for what the plugin does and how users install it.

## What this repo is

A WordPress plugin (PHP 7.4+, WordPress 5.0+) that stores dotted-map configs in a custom table (`wp_dotted_maps`) and renders them with the `[dotted-map]` shortcode.

- `dotted-map-wordpress.php`: plugin bootstrap (constants, includes, activation hooks)
- `includes/`: PHP classes for core, admin UI and AJAX, frontend shortcode, and database access
- `assets/js/admin.js`, `assets/js/frontend.js`: browser-side jQuery
- `assets/js/generate-map.js`: Node script for server-side SVG rendering. The frontend class runs it with `shell_exec("node generate-map.js <tmp-json>")` when `node` is on the server's PATH, and falls back to a placeholder SVG otherwise.
- `test/`: `node:test` tests for `generate-map.js`

There is no PHP test suite and no WordPress test harness yet.

## Commands

Prerequisites: Node.js 18+ and the PHP CLI (`php`) on PATH.

```bash
npm ci          # install from package-lock.json
npm run lint    # lint:js (node --check) + lint:php (php -l on every .php file)
npm test        # node --test test/generate-map.test.js  (about 10 s; renders real maps)
npm run build   # no-op, nothing to compile
```

Run `npm run lint && npm test` before you commit.

## Conventions

- Keep changes small and focused, with one issue per PR. End commit messages with `(#<issue>)`.
- Every change needs review from @realRaghavGupta (see `.github/CODEOWNERS`). Raghav merges.
- Agents must not edit `.github/workflows/`. Put any proposed workflow YAML in the PR description instead.
- Don't commit secrets or `.env` files. `.gitignore` excludes them.
- There is no deploy pipeline in this repo. Merging to `master` runs no deploy.
- Treat input from the admin UI and shortcode attributes as hostile. Sanitize on input and escape on output. `generate-map.js` re-validates everything it gets because its output goes straight into the page.

## Known gaps

- Country codes: the plugin validates ISO-3166 alpha-2 codes (`US`), but `@setkernel/dotted-map-next` expects alpha-3 codes (`USA`). Country-filtered maps fail server-side (`Invalid country codes: US`) and fall back to the placeholder.
- `generate-map.js` writes errors to stderr, which `shell_exec` drops. Any server-side render failure therefore turns into a silent placeholder.
