=== Options Table Manager ===
Contributors: apgyorfi
Tags: options, admin, database, tools
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Admin tool for viewing and editing entries in the WordPress options table.

== Description ==

Options Table Manager adds a Tools submenu for administrators with the manage_options capability. It lets administrators view, search, add, update and delete entries from the WordPress options table.

This plugin is intended for advanced users. Wrong changes to wp_options can break a WordPress site.

== Features ==

* Admin-only access using manage_options.
* Search by option name or value.
* Pagination with 20 rows by default.
* First, previous, next and last pagination buttons.
* Optional display of all rows on one page.
* Add single options without exposing the autoload field.
* Sanitized plain-text option editing for safer admin-side updates.
* Row-by-row AJAX save buttons without full page reload.
* Row-by-row delete buttons.
* Confirmation prompts before destructive or modifying actions.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Tools > Options Table Manager.

== Frequently Asked Questions ==

= Can this break my site? =

Yes. This plugin edits wp_options values directly. Only change options you understand.

== Changelog ==

= 1.1.0 =
* Moved admin CSS and JavaScript to properly enqueued asset files.
* Replaced short internal prefixes with a unique `apgotm` prefix and namespace-based structure.
* Hardened request handling, validation, sanitization, escaping, and redirects for WordPress.org review readiness.

= 1.0.0 =
* Initial public release.
