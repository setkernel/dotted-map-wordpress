# Dotted Map WordPress Plugin

A modern WordPress plugin for creating beautiful SVG maps filled with dots using the enhanced [dotted-map-next](https://github.com/setkernel/dotted-map-next) library.

## Features

- 🗺️ **Beautiful SVG Maps** - Create stunning dotted maps for the world or specific countries
- 🎨 **Customizable Design** - Choose colors, shapes (circle/hexagon), grid patterns, and more
- 📱 **Responsive Design** - Maps automatically adapt to different screen sizes
- 🚀 **High Performance** - Built with modern web standards and optimized for speed
- 🔒 **Security First** - All inputs are sanitized and validated
- 🎯 **Easy to Use** - Intuitive WordPress admin interface
- 📦 **Shortcode Support** - Embed maps anywhere with simple shortcodes
- 🎭 **No Dependencies** - Pure SVG output, no external services required

## Installation

1. Download the plugin files
2. Upload to your WordPress `/wp-content/plugins/` directory
3. Activate the plugin through the WordPress admin
4. Go to **Dotted Maps** in your WordPress admin menu

### Optional: Server-side Rendering

For better performance, you can install Node.js and the dotted-map-next library:

```bash
cd /path/to/your/plugin
npm install @setkernel/dotted-map-next
```

This enables server-side SVG generation for faster loading times.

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
`@setkernel/dotted-map-next` uses (`US` becomes `USA`); the table is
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

- Default width and height
- Default grid pattern
- Default shape
- Default colors
- Cache settings

### Caching

The plugin includes built-in caching for better performance:
- SVG output is cached using WordPress transients
- Cache duration is configurable (default: 1 hour)
- `cache="false"` on a shortcode skips the cache for administrators only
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
- **Optional**: Node.js 14+ for server-side rendering

### Architecture

The plugin follows WordPress best practices:
- Object-oriented PHP code
- Proper sanitization and validation
- Responsive admin interface
- SEO-friendly SVG output
- Accessibility support

### File Structure

```
dotted-map-wordpress/
├── dotted-map-wordpress.php    # Main plugin file
├── includes/                   # PHP classes
│   ├── class-dotted-map-wp.php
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
npm test        # node:test suite for the server-side renderer (assets/js/generate-map.js)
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

**Actions:**
- `dotted_map_wp_loaded` - Fired when plugin is fully loaded

The plugin does not provide any filters yet.

## Security

The plugin follows WordPress security best practices:
- All inputs are sanitized using WordPress functions
- Database queries use prepared statements
- Nonce verification for all AJAX requests
- Capability checks for admin functions
- XSS protection through proper escaping

## Performance

- SVG output is cached using WordPress transients
- Lazy loading support for maps below the fold
- Optimized database queries
- Minimal JavaScript footprint
- No external dependencies

## Troubleshooting

### Common Issues

**Map not displaying, or "Map unavailable":**
- Check that the map ID exists
- Server-side rendering needs Node.js and `npm ci` in the plugin folder, and `proc_open`
  allowed in PHP. With `WP_DEBUG` on, a failed render logs `generate-map.js`'s exit
  status and error output to the PHP error log
- Verify shortcode syntax
- Check browser console for JavaScript errors

**Preview not working:**
- Ensure PHP requirements are met
- Check for JavaScript conflicts
- Verify AJAX is working properly

**Performance issues:**
- Enable caching in plugin settings
- Install Node.js for server-side rendering
- Optimize map dimensions

### Debug Mode

Add this to your `wp-config.php` to enable debug logging:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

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
- Responsive design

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
