=== EasySecure Custom Fields ===
Contributors: imminentsoftware
Tags: custom fields, repeater, flexible content, options page, field groups
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.18.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom fields for posts, terms, users, comments, menus and options pages, with a visual field group editor.

== Description ==

EasySecure Custom Fields lets you add your own fields to WordPress screens without writing code. Build a field group in the editor, choose where it appears, and read the values in your theme.

**Field types**

Text, text area, number, range, email, URL, password, image, file, gallery, rich text, oEmbed, select, checkbox, radio, button group, true / false, link, post object, page link, relationship, taxonomy, user, date, date and time, time, color, map, message, tab, accordion, group, repeater, flexible content and clone.

**What you can do**

* Show a group on posts, pages, custom post types, taxonomies, users, comments, attachments, menu items and options pages, with location rules.
* Show or hide a field with conditional logic.
* Validate required values, lengths, limits and patterns in the browser and on the server.
* Build custom post types, taxonomies, options pages and blocks in the admin.
* Read values with `escf_get_field()`, `escf_the_field()`, `escf_have_rows()` and `escf_the_row()`, or with the `[escf_field]` shortcode.
* Use values in the block editor with Block Bindings, and in the REST API.
* Save field groups as JSON files, export them as PHP, and import them again.

== Installation ==

1. Upload the `easysecure-custom-fields` folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New > Upload Plugin.
2. Activate it from the Plugins screen.
3. Open **EasySecure Fields** in the admin menu and choose **Add field group**.

== Frequently Asked Questions ==

= Does it need another plugin? =

No. It works by itself.

= Where are my values stored? =

In the normal WordPress meta tables, under the field names you choose, so they stay in your database if you remove the plugin.

= Where does the JSON file feature save files? =

Only if you switch on Local JSON under Tools, field groups are also saved as `.json` files in a private folder inside `wp-content/uploads/easysecure-custom-fields/`. The folder has a random name and is protected from direct access. Nothing is ever written to a theme. Files in a theme's `escf-json` folder are read, never written to.

= Can my block template print scripts or styles? =

What a block outputs is filtered before WordPress prints it. Ordinary markup, frames, form controls and simple SVG are kept; `<script>` and `<style>` elements and event handler attributes are removed. Add scripts and styles with `wp_enqueue_script()` and `wp_enqueue_style()`. If a template needs another element, add it with the `escf/allowed_html` filter.

= Which templates do blocks use? =

A block made in the editor is printed by `escf-blocks/{slug}.php` in your theme, or by each field's own output if there is no such file.

== External services ==

This plugin can use two outside services, only when the field that needs them is used.

**Google Maps (map field)**

The map field stores an address and coordinates. It uses Google Maps in two ways.

1. On the edit screen, an "Open in Google Maps" button is a plain link to `https://www.google.com/maps/`. Nothing is sent until someone clicks it; then the address or coordinates are in the link that opens in a new tab.
2. On the website, when a theme prints the map field, the page includes a Google Maps embed (`https://maps.google.com/maps?output=embed`). When a visitor loads that page, their browser asks Google for the map, so Google receives the address or coordinates, the visitor's IP address and browser details.

The service is provided by Google LLC: [Google Maps Additional Terms of Service](https://www.google.com/intl/en/help/terms_maps/), [Google Privacy Policy](https://policies.google.com/privacy).

**oEmbed providers (oEmbed field)**

The oEmbed field stores a link, for example to a video. When a theme prints the field, WordPress's own oEmbed feature sends that link from your server to the site that owns it (for example YouTube or Vimeo) to get the embed code, and the result is kept for a day. Only providers on WordPress's built-in list are contacted, and only for links someone entered in the field. No other data is sent. The code a provider sends back is filtered before it is shown: scripts, event handlers and anything but a player, quote, link or picture are removed. Each provider has its own terms and privacy policy; for YouTube, see [YouTube Terms of Service](https://www.youtube.com/t/terms) and [Google Privacy Policy](https://policies.google.com/privacy).

== Changelog ==

= 0.18.3 =
* Everything the plugin returns or prints for a field or block is filtered with `wp_kses()`: block output, the editor's block preview, the `[escf_field]` shortcode, `escf_the_field()` and `escf_the_sub_field()`.
* The markup oEmbed providers send is filtered with a strict list, and a frame must point at a web address.
* Scripts and styles written inside a block template are now removed; enqueue them instead.

= 0.18.2 =
* Local JSON saves only to a private folder with a random name inside the plugin's uploads folder, protected from direct access. Nothing is written to a theme; a theme's `escf-json` folder is only read.
* The editor's block routes only show posts, terms and users the current user may see.
* A block's template is always `escf-blocks/{slug}.php` in the theme; the setting for a custom path was removed.
* Hide-on-screen rules use the standard inline style and script functions instead of printing tags.
* Documented the map and oEmbed outside services.

= 0.17.1 =
* Fixed the points raised by Plugin Check.

== Upgrade Notice ==

= 0.18.3 =
Block output is now filtered. A block template that prints its own script or style tags must enqueue them instead.

= 0.18.2 =
Local JSON files now go to a private folder in the uploads folder, and block templates are always escf-blocks/{slug}.php in your theme.
