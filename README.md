# Dotted Map WordPress Plugin

A modern WordPress plugin for creating beautiful SVG maps filled with dots using the [dotted-world-map](https://dotted-world-map.com) library.

## Features

- 🗺️ **SVG Maps** - Dotted maps of the world or of chosen countries, drawn in your browser when you save them
- 🎨 **Customizable Design** - Choose colors, shapes (circle/hexagon), grid pattern and dot size
- 💾 **Saved SVG** - Each map's SVG is saved with it, so pages serve it with no rendering on the server
- 📦 **Shortcode Support** - Embed maps anywhere with the `[dotted-map]` shortcode
- 🧹 **Clean Uninstall** - Deleting the plugin removes its table, options and cached maps

## Installation

1. Download `dotted-map-wordpress.zip` from the latest [release](https://github.com/setkernel/dotted-map-wordpress/releases) and upload it under **Plugins > Add New > Upload Plugin**, or copy the plugin folder into `/wp-content/plugins/`
2. Activate the plugin through the WordPress admin (on a multisite network, network activation sets it up on every site)
3. Go to **Dotted Maps** in your WordPress admin menu

### No Node.js on the server

The web server needs only PHP: no Node.js, no `npm ci`, no `proc_open`. The admin screens
load `assets/js/dotted-map-render.min.js`, a self-contained build of
[dotted-world-map](https://dotted-world-map.com) that ships in the plugin folder (no CDN).
Your browser draws the map when you preview or save it, the plugin sanitises the SVG (no
scripts, event attributes or external references) and saves it with the map, and the
shortcode serves that SVG.

### Upgrading from 1.1.0 or earlier

Maps saved by 1.1.0 or earlier have no saved SVG. On its first view, such a map is shown from its last
server render if that is still in the cache, and that SVG is saved with the map. Any other old
map shows "Map unavailable" until an admin opens **Dotted Maps > All Maps**: the page draws
each of them in the browser and saves it. Until then, admin screens show a notice saying how
many maps are left.

## Usage

### Creating Maps

1. Navigate to **Dotted Maps > Add New Map** in your WordPress admin
2. Configure your map settings:
   - **Name**: Give your map a descriptive name
   - **Description**: Optional description for reference
   - **Display width and height**: The size the map is shown at, in pixels (100-2000).
     The SVG gets this `width` and `height`, and shrinks to fit narrower containers,
     keeping its aspect ratio
   - **Grid**: Choose vertical or diagonal dot pattern
   - **Shape**: Select circle or hexagon dots
   - **Colors**: Pick dot and background colors
   - **Dot radius**: Dot size in pixels (0.1-10)
   - **Countries**: Two-letter ISO 3166-1 alpha-2 codes to display (comma-separated)
3. Click **Preview Map** to see your creation (it is drawn in your browser)
4. Save the map: the SVG your browser drew is saved with it

### Embedding Maps

Use the shortcode to embed maps in posts, pages, or widgets:

```
[dotted-map id="1"]
```

#### Shortcode Parameters

- `id` (required): Map ID from the admin
- `width`: Override the display width in pixels (the saved SVG is scaled, keeping its aspect ratio)
- `height`: Override the display height in pixels
- `class`: Add custom CSS classes
- `cache`: no longer has an effect (every view serves the saved SVG); still accepted, so
  shortcodes written for 1.1.0 keep working

Examples:
```
[dotted-map id="1" width="600" height="400"]
[dotted-map id="2" class="my-custom-class"]
```

### Supported Countries

Use ISO 3166-1 alpha-2 codes. The plugin turns them into the alpha-3 ids
`dotted-world-map` uses (`US` becomes `USA`); the table is
`assets/js/country-codes.json`, and it lists only countries the library has a
shape for (no small islands or city states such as `HK` or `SG`). Maps saved
with the library's alpha-3 ids (`USA`) still work. Examples:
- `US` - United States
- `CA` - Canada
- `GB` - United Kingdom
- `FR` - France
- `DE` - Germany
- `JP` - Japan
- `AU` - Australia

For multiple countries, use comma-separated values:
```
US, CA, MX
```

## Configuration

### Default Settings

Configure default values for new maps in **Dotted Maps > Settings**:

- Default width and height (100-2000px)
- Default grid pattern (vertical or diagonal)
- Default shape (circle or hexagon)
- Default dot and background colors (`#rrggbb`)
- Default dot radius (0.1-10)
- Enable cache, and cache duration (60 seconds to 30 days). Maps are now served from
  the SVG saved with them, so these two no longer change anything

Each value is checked with the same rules as a map's settings. A rejected value is not
saved, and the page says which one and why.

### Saved SVGs

- The map is drawn in the admin's browser and its SVG is saved with the map, in the `svg` column
- The shortcode, the public render endpoint and the **All Maps** previews serve that SVG; nothing renders on the server
- The SVG is sanitised before it is saved: only the elements and attributes the renderer prints are kept
  (`includes/class-dotted-map-wp-svg.php`), and pin links must be http(s)
- The page adds the map's accessible name (role, `aria-label`, `<title>`) and description when it prints the map,
  so renaming a map needs no new SVG

### How dots are sized

Width, height and dot radius are pixels. The dot radius is a dot's outer
radius: a circle's radius, or the distance from a hexagon's centre to its tips.
The plugin turns them into the library's dot grid with a dot spacing: the
larger of 4 px, 2.5 times the dot radius (so dots of either shape never touch),
and whatever spacing keeps the map at or under 10,000 grid cells. The default 800 × 400 world map with 2 px dots is a
141 × 71 grid of about 3,600 dots, a 185 KB SVG.

## Technical Details

### Requirements

- **WordPress**: 5.0 or higher
- **PHP**: 7.4 or higher
- **PHP DOM extension** (`DOMDocument`, on by default in most PHP builds), to sanitise the saved SVG
- **Browser**: any current browser for the admin screens; the server needs no Node.js

### Architecture

- Object-oriented PHP: one main class (`Dotted_Map_WordPress`) and one class each for the
  database, admin screens, frontend and SVG sanitiser
- On every load the plugin compares the stored schema version (`dotted_map_wp_db_version`)
  with the code's and, when it is older, updates the table with `dbDelta`

### File Structure

```
dotted-map-wordpress/
├── dotted-map-wordpress.php    # Main plugin file
├── uninstall.php               # Removes the table, options and cached maps
├── includes/                   # PHP classes
│   ├── class-dotted-map-wp-admin.php
│   ├── class-dotted-map-wp-frontend.php
│   ├── class-dotted-map-wp-database.php
│   └── class-dotted-map-wp-svg.php
├── assets/                     # CSS/JS files
│   ├── css/
│   │   ├── admin.css
│   │   └── frontend.css
│   └── js/
│       ├── admin.js
│       ├── frontend.js
│       ├── generate-map.js         # The renderer's source (config and pins to SVG)
│       └── dotted-map-render.min.js # Built from it by npm run build; committed
├── scripts/build.js            # Bundles generate-map.js and dotted-world-map for the browser
├── test/                       # Node tests for the renderer and its bundle
├── tests/                      # PHP tests, run with stubs instead of WordPress
├── package.json                # Development dependencies and scripts
├── package-lock.json           # Locked dependency versions
├── AGENTS.md                   # Notes for contributors and coding agents
└── README.md                   # This file
```

## Development

### Setting up Development Environment

Prerequisites, for development only: Node.js 26 (with npm) and the PHP 7.4+ CLI.

1. Clone the repository
2. Install dependencies from the lockfile:
   ```bash
   npm ci
   ```
3. Set up a local WordPress installation
4. Symlink the plugin folder to your WordPress plugins directory

### Lint, Test and Build

```bash
npm run lint    # node --check on the JS, php -l on the PHP
npm test        # node:test suite for the renderer and its bundle, then the PHP scripts in tests/
npm run build   # rebuilds assets/js/dotted-map-render.min.js from generate-map.js (esbuild)
```

After changing `assets/js/generate-map.js` or the `dotted-world-map` version, run
`npm run build` and commit the bundle: `npm test` fails while it is stale.

`npm run lint:js` and `npm run lint:php` run the two halves separately.

### Database Schema

The plugin creates one table: `wp_dotted_maps`

```sql
CREATE TABLE wp_dotted_maps (
    id int(11) NOT NULL AUTO_INCREMENT,
    name varchar(255) NOT NULL,
    description text,
    config longtext NOT NULL,
    pins longtext,
    svg longtext,
    created_at datetime DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
);
```

### Hooks and Filters

The plugin does not provide any actions or filters yet.

## Security

- Admin pages require the `manage_options` capability
- Admin AJAX requests and the Settings form check a nonce
- Map and settings input is sanitized, and settings are validated before they are saved
- Queries with user input use prepared statements

## Performance

- Pages serve the saved SVG: no rendering on the server
- Each card on **All Maps** loads its preview with one request
- Frontend CSS and JS load only on pages that use the shortcode; the renderer loads only on the plugin's admin screens

## Troubleshooting

### Common Issues

**Map not displaying, or "Map unavailable":**
- Check that the map ID exists
- A map saved by 1.1.0 or earlier shows "Map unavailable" until it is drawn once: open
  **Dotted Maps > All Maps** (see Upgrading). With `WP_DEBUG` on, the PHP error log
  names each map that has no saved SVG
- Verify shortcode syntax
- Check browser console for JavaScript errors

**Preview or save not working:**
- The admin screens draw the map in the browser: check the browser console for errors,
  and that `assets/js/dotted-map-render.min.js` loads
- Check for JavaScript conflicts
- Verify AJAX is working properly

**Performance issues:**
- Use smaller map dimensions

### Debug Mode

Add this to your `wp-config.php` to enable debug logging:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

## Uninstalling

Deactivating the plugin clears its cached maps. Deleting it from **Plugins** also drops the
`{prefix}dotted_maps` table and removes its options, on every site of a multisite network.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests if applicable
5. Submit a pull request

## Changelog

### 1.2.0
- Maps are drawn in the admin's browser and their SVG is saved with them: the server needs no Node.js or `npm ci`
- Saved SVGs are sanitised; maps saved before are drawn once from **All Maps**, or kept from their last cached render

### 1.1.0
- Renders with dotted-world-map 2.0.1 (was @setkernel/dotted-map-next 1.1): smaller SVGs, same dot sizes and options

### 1.0.0
- Initial release
- Basic map creation and display
- WordPress admin interface
- Shortcode support
- Caching system

## Support

For support, please:
1. Check the documentation above
2. Search existing issues on GitHub
3. Create a new issue if needed

## License

GPL-2.0-or-later: see [LICENSE](LICENSE).

## Acknowledgments

- Built on the [dotted-world-map](https://dotted-world-map.com) library
- Inspired by the original dotted-map project
- Thanks to the WordPress community for best practices

---

Made with ❤️ for the WordPress community
