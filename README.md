# Dotted Map WordPress Plugin

A modern WordPress plugin for creating beautiful SVG maps filled with dots using the [dotted-world-map](https://dotted-world-map.com) library.

## Features

- 🗺️ **SVG Maps** - Dotted maps of the world or of chosen countries, rendered on the server
- 🎨 **Customizable Design** - Choose colors, shapes (circle/hexagon), grid pattern and dot size
- 💾 **Cached Rendering** - Rendered SVGs are kept in WordPress transients
- 📦 **Shortcode Support** - Embed maps anywhere with the `[dotted-map]` shortcode
- 🧹 **Clean Uninstall** - Deleting the plugin removes its table, options and cached maps

## Installation

1. Copy the plugin folder into your WordPress `/wp-content/plugins/` directory
2. Install the renderer's dependencies from the lockfile, in the plugin folder:
   ```bash
   cd /path/to/wp-content/plugins/dotted-map-wordpress
   npm ci
   ```
3. Activate the plugin through the WordPress admin (on a multisite network, network activation sets it up on every site)
4. Go to **Dotted Maps** in your WordPress admin menu

### Rendering needs Node.js

Maps are rendered on the server by `assets/js/generate-map.js`, which PHP runs with `node`.
The server needs Node.js 24 on the web server user's `PATH` and the plugin's `node_modules`
(step 2 above). Without them, every map shows a "Map unavailable" placeholder instead.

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
3. Click **Preview Map** to see your creation
4. Save the map

### Embedding Maps

Use the shortcode to embed maps in posts, pages, or widgets:

```
[dotted-map id="1"]
```

#### Shortcode Parameters

- `id` (required): Map ID from the admin
- `width`: Override the display width in pixels
- `height`: Override the display height in pixels
- `class`: Add custom CSS classes
- `cache`: `cache="false"` skips the cache, but only for users who can manage options
  (administrators checking a change); everyone else still gets the cached map

Examples:
```
[dotted-map id="1" width="600" height="400"]
[dotted-map id="2" class="my-custom-class"]
[dotted-map id="3" cache="false"]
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
- Enable cache, and cache duration (60 seconds to 30 days)

Each value is checked with the same rules as a map's settings. A rejected value is not
saved, and the page says which one and why.

### Caching

The plugin includes built-in caching for better performance:
- SVG output is cached using WordPress transients
- Cache duration is configurable (default: 1 hour)
- Caching can be turned off in Settings; `cache="false"` on a shortcode skips the cache for administrators only
- The public render endpoint and the map previews on **All Maps** always use the cache
- Saving or deleting a map clears its cached SVGs; deactivating the plugin clears all of them
- A failed render is never cached: the page shows "Map unavailable" and the next view tries again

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
- **Node.js**: 24, for server-side rendering (see Installation)

### Architecture

- Object-oriented PHP: one main class (`Dotted_Map_WordPress`) and one class each for the
  database, admin screens and frontend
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
│   └── class-dotted-map-wp-database.php
├── assets/                     # CSS/JS files
│   ├── css/
│   │   ├── admin.css
│   │   └── frontend.css
│   └── js/
│       ├── admin.js
│       ├── frontend.js
│       └── generate-map.js
├── test/                       # Node tests for generate-map.js
├── tests/                      # PHP tests, run with stubs instead of WordPress
├── package.json                # Node.js dependencies and scripts
├── package-lock.json           # Locked dependency versions
├── AGENTS.md                   # Notes for contributors and coding agents
└── README.md                   # This file
```

## Development

### Setting up Development Environment

Prerequisites: Node.js 24+ (with npm) and the PHP 7.4+ CLI.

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
npm test        # node:test suite for generate-map.js, then the PHP scripts in tests/
npm run build   # no-op: the plugin ships as plain PHP/JS/CSS
```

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

- SVG output is cached using WordPress transients
- Each card on **All Maps** loads its preview with one request, from the cache
- Frontend CSS and JS load only on pages that use the shortcode

## Troubleshooting

### Common Issues

**Map not displaying, or "Map unavailable":**
- Check that the map ID exists
- Server-side rendering needs Node.js and `npm ci` in the plugin folder, and `proc_open`
  allowed in PHP. With `WP_DEBUG` on, a failed render logs `generate-map.js`'s exit
  status and error output to the PHP error log
- Check that `node --version` works for the web server user and prints v24
- Check that `node_modules/` exists in the plugin folder (run `npm ci` there)
- Verify shortcode syntax
- Check browser console for JavaScript errors

**Preview not working:**
- Ensure PHP requirements are met
- Check for JavaScript conflicts
- Verify AJAX is working properly

**Performance issues:**
- Enable caching in plugin settings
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

## Acknowledgments

- Built on the [dotted-world-map](https://dotted-world-map.com) library
- Inspired by the original dotted-map project
- Thanks to the WordPress community for best practices

---

Made with ❤️ for the WordPress community
