=== Dotted Map WordPress ===
Contributors: setkernel
Tags: map, world map, svg, dotted map, shortcode
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build dotted SVG maps of the world or chosen countries, with pins, and embed them with a shortcode. No Node.js or map service on the server.

== Description ==

Dotted Map WordPress draws maps made of dots: the whole world or a set of countries. You pick the size, the dot shape (circle or hexagon), the grid (vertical or diagonal), the dot radius and the colors, add pins with labels and links, and embed the map anywhere with `[dotted-map id="1"]`.

Maps are drawn with the open-source [dotted-world-map](https://dotted-world-map.com) library, which ships inside the plugin. Your browser draws the map when you preview or save it in the admin, and the plugin saves the SVG with the map. Pages then print that saved SVG: nothing renders on the server, and no external service or CDN is called.

= Features =

* World maps, or maps of the countries you choose (ISO 3166-1 alpha-2 codes such as `US, CA, MX`)
* Circle or hexagon dots, on a vertical or diagonal grid
* Dot and background colors, display size and dot radius in pixels
* Up to 100 pins per map, each with a color, a label shown on hover and focus, and an optional link
* One shortcode, `[dotted-map]`, with optional `width`, `height` and `class` attributes
* Accessible output: each map has a role, an accessible name and a title; linked pins are keyboard-reachable links
* Sanitised SVG: only the elements and attributes the renderer prints are saved, and pin links must be http or https
* Default settings for new maps, checked with the same rules as each map
* Multisite: network activation sets up every site
* Clean uninstall: deleting the plugin removes its table, options and cached maps

= Requirements =

* WordPress 5.0 or later and PHP 7.4 or later, with the PHP DOM extension (on in most PHP builds)
* Any current browser for the admin screens. The server needs only PHP: no Node.js, no command-line tools.

== Installation ==

1. Download `dotted-map-wordpress.zip` from the latest release at https://github.com/setkernel/dotted-map-wordpress/releases, then in your admin go to **Plugins > Add New > Upload Plugin** and choose it. Or upload the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin from **Plugins**. On a multisite network, network activation sets it up on every site.
3. Go to **Dotted Maps > Add New Map**, choose the map's settings and pins, click **Preview Map**, then save it.
4. On **Dotted Maps > All Maps**, click the map's **Copy Shortcode** button and paste the shortcode, such as `[dotted-map id="1"]`, into a post, page or widget.

== Frequently Asked Questions ==

= How do I put a map on a page? =

Save a map under **Dotted Maps**, then add its shortcode to any post, page or text widget: `[dotted-map id="1"]`. Each map's card on **Dotted Maps > All Maps** has a **Copy Shortcode** button. Optional attributes: `width` and `height` change the display size in pixels (the map keeps its aspect ratio), and `class` adds CSS classes, for example `[dotted-map id="1" width="600" class="my-map"]`. The map shrinks to fit narrower containers.

= Which countries can I show, and how do I enter them? =

Enter two-letter ISO 3166-1 alpha-2 codes, separated by commas, such as `US, CA, MX` or `FR, DE, ES`. Leave the field empty for the whole world. The map fits the countries you list. Most countries are available; very small islands and city states (such as `HK` or `SG`) have no shape in the map data and are refused with a message naming them.

= How do pins work? =

In the map's **Pins** table, add a row for each place: latitude, longitude, a label, an optional link and a color. The label shows on hover and keyboard focus. A pin with a link (http or https only) needs a label, and becomes a real link that works without JavaScript. A map can have up to 100 pins.

= Does the plugin slow down my pages, or need caching? =

No rendering happens on page views. The map is drawn once, in your browser, when you save it, and its SVG is stored in the database with the map. Each page view prints that stored SVG, so the map works with any page cache. The plugin's CSS and JavaScript load only on pages that show a map. The cache settings from version 1.1.0 and earlier no longer change anything and can be left as they are.

= Are the maps accessible? =

Yes. Each map is printed with a role, an accessible name and a `<title>` taken from the map's name, and its description is linked with `aria-describedby`. A map with linked pins is a group of links that a keyboard can reach, each named by its pin's label; other pins show their label on focus as well as on hover.

= Does it need Node.js, an API key or an external map service? =

No. The map library is bundled in the plugin and runs in your browser on the admin screens. The server needs only PHP, and the plugin calls no external service, CDN or font host.

= What happens to maps saved by version 1.1.0 or earlier? =

They had no saved SVG. On its first view, such a map is shown from its last cached render if there is one, and that SVG is saved. Any other old map shows "Map unavailable" until an admin opens **Dotted Maps > All Maps**, which draws and saves each one. Admin screens show a notice with how many are left.

== Screenshots ==

1. A world map with the default settings: circle dots on a vertical grid.
2. A map of ten European countries with pins for Paris, Berlin and Madrid.
3. A world map in hexagons on a diagonal grid, with a dark background and pinned cities.

== Changelog ==

= 1.2.0 =
* Maps are drawn in the admin's browser and their SVG is saved with them: the server needs no Node.js.
* Saved SVGs are sanitised; maps saved before are drawn once from All Maps, or kept from their last cached render.

= 1.1.0 =
* Renders with dotted-world-map 2.0.1 (was @setkernel/dotted-map-next 1.1): smaller SVGs, same dot sizes and options.

= 1.0.0 =
* Initial release: map creation and display, admin interface, shortcode and caching.
