# Dotted Map WordPress Plugin

A modern WordPress plugin for creating beautiful SVG maps filled with dots using the enhanced [dotted-map-next](https://github.com/setkernel/dotted-map-next) library.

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
(step 2 above). Without them, every map shows a "Loading map..." placeholder instead.

## Usage

### Creating Maps

1. Navigate to **Dotted Maps > Add New Map** in your WordPress admin
2. Configure your map settings:
   - **Name**: Give your map a descriptive name
   - **Description**: Optional description for reference
   - **Dimensions**: Set width and height (100-2000px)
   - **Grid**: Choose vertical or diagonal dot pattern
   - **Shape**: Select circle or hexagon dots
   - **Colors**: Pick dot and background colors
   - **Radius**: Adjust dot size (0.1-10)
   - **Countries**: Specify countries to display (comma-separated)
3. Click **Preview Map** to see your creation
4. Save the map

### Embedding Maps

Use the shortcode to embed maps in posts, pages, or widgets:

```
[dotted-map id="1"]
```

#### Shortcode Parameters

- `id` (required): Map ID from the admin
- `width`: Override map width
- `height`: Override map height
- `class`: Add custom CSS classes
- `cache`: Enable/disable caching (default: true)

Examples:
```
[dotted-map id="1" width="600" height="400"]
[dotted-map id="2" class="my-custom-class"]
[dotted-map id="3" cache="false"]
```

### Supported Countries

The plugin supports all countries with ISO-3166-1 codes. Examples:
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
- Caching can be turned off in Settings, or per shortcode with `cache="false"`
- The public render endpoint and the map previews on **All Maps** always use the cache
- Saving or deleting a map clears its cached SVGs; deactivating the plugin clears all of them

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

**Map not displaying:**
- Check that the map ID exists
- Verify shortcode syntax
- Check browser console for JavaScript errors

**Preview not working:**
- Ensure PHP requirements are met
- Check for JavaScript conflicts
- Verify AJAX is working properly

**Map shows "Loading map..." and never renders:**
- Check that `node --version` works for the web server user and prints v24
- Check that `node_modules/` exists in the plugin folder (run `npm ci` there)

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

- Built on the excellent [dotted-map-next](https://github.com/setkernel/dotted-map-next) library
- Inspired by the original dotted-map project
- Thanks to the WordPress community for best practices

---

Made with ❤️ for the WordPress community
