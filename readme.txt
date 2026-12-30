=== Sobre API Content ===
Contributors: ruraweb
Tags: api, import, rest api, airtable, block bindings
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Imports the contents of REST APIs into WordPress posts, on a schedule: field mapping without code, images in the Media Library, block bindings.

== Description ==

Imports the contents of REST APIs into WordPress posts, on a schedule: field mapping without code, images in the Media Library, block bindings. No script on the public site; in the admin, native WordPress screens. Everything is in Tools > Sobre API Content.

* **Connections**: an API with its authentication (none, a Bearer token, or OAuth 2 client credentials), the frequency of its automatic import, and its routes: each route is an address that gives a list of contents, imported into one post type, with its parameters and its pagination (page number or token). Secrets are never shown again once saved.
* **Field mapping without code**: the paths of the first item of the API, with an example value, in lists with a search box. Fields become native custom fields (text, HTML, Markdown, URL, number, date, JSON, image, document), or fill the post: content, excerpt, featured image, publication date, terms, parent post. Each field shows in how many imported posts it is filled.
* **Linked resources and Polylang**: a linked resource is read for each item (an Airtable linked record, a customer); with Polylang, one post per language, linked as translations.
* **Imports**: on a schedule (WordPress cron), on demand, or as soon as the data change through a secret address (webhook, for Airtable, Make or Zapier). A post is rewritten only when its data change; the posts no longer sent by the API are deleted, never after an error. A history of the last 50 imports.
* **Images and documents** in the Media Library, downloaded again only when they change, real images only.
* **On the site**: bind a Paragraph, Heading, Image or Button block of a template to a field (native "Post meta" source). A block bound to a field left empty by the API is left out of the page, with the group left empty by it (can be turned off for each route).

The full documentation (every type of field, linked resources, languages, what an import does) is in the README of the development repository: https://github.com/tonyfariafernandes/sobre-api-content

== External services ==

Sobre API Content has no service of its own: it only connects to the addresses that the administrator of the site types in its settings, to import their contents. Nothing is sent before an API is added.

* **The APIs you add** (any REST API that answers in JSON: Airtable, a CRM, a product catalogue…). At each import (on its schedule, on demand, or when the API calls the secret address of the site, if enabled), and when the field mapping screen reads an example, the plugin asks each route of the API for its contents, with the parameters and the authentication you set: a token, or OAuth 2 client credentials sent to the token address you give. It sends no data about the site, its users or its visitors. The terms of use and the privacy policy that apply are the ones of each API you add.
* **Images and documents of the items**: when a field is set to keep its image or document in the Media Library, the file is downloaded from the address given by the API, without your token.
* **Airtable**: for a route on api.airtable.com, the plugin also reads the schema of the base (`https://api.airtable.com/v0/meta/bases/<base>/tables`) with the same token, to list every column of the table. Airtable terms of service: https://www.airtable.com/company/tos, privacy policy: https://www.airtable.com/company/privacy

Addresses of the local network are refused. The token of an API is sent only to the addresses of its routes and to its linked resources, which must be on the same server as their route.

== Installation ==

1. Upload the plugin to `wp-content/plugins/`, or install it from Plugins > Add New.
2. Activate it, then open Tools > Sobre API Content.

Deactivation removes the schedule. Deleting the plugin removes its settings, results, history and temporary data; the imported contents and their images stay.

== Frequently Asked Questions ==

= The automatic imports do not run =

They go through the WordPress cron, which runs when the site gets visits. If it is disabled (`DISABLE_WP_CRON`), a server cron must call `wp-cron.php`: the Imports tab says so.

= My API is on the local network and is refused =

Requests go through `wp_safe_remote_get()`, which refuses local addresses. Allow its host with the WordPress filter `http_request_host_is_external`.

== For developers ==

* Options: `sobre_api_content_apis` (settings), `sobre_api_content_status` (import results), `sobre_api_content_log` (history, not loaded on every page).
* Imported posts: meta `_sobre_api_source` (API), `_sobre_api_route`, `_sobre_api_key` (identifier), `_sobre_api_hash` (to skip unchanged items).
* Imported images: meta `_sobre_api_post` (their post) and `_sobre_api_image` (identity of the image).
* Block bindings: the native `core/post-meta` source; the plugin formats its values through the `block_bindings_source_value` filter.
* Filter `sobre_api_content_image_sizes` (bool, default `false`): generate the intermediate sizes of the imported images.
* Filter `sobre_api_content_sanitize_svg` (`null`, string `$svg`): return the cleaned SVG, or `''` to refuse it.

== Translations ==

English, French.

== Changelog ==

= 1.5.0 =
* Empty fields: a block bound to a field left empty by the API is left out of the page on the site (not hidden in CSS), with the group, columns, buttons, details or cover left empty by it. On for each route, can be turned off in its settings.
* Field mapping: each field shows in how many imported posts it is filled.

= 1.4.0 =
* Polylang: a route per language, its posts linked as translations by a translation key shared by the routes of the API (case A).
* Polylang: one item per language, its language read in a field (fr, fr_FR, fr-FR or Français give French; an unknown language is skipped and reported), linked by a translation key (case C).

= 1.3.2 =
* WordPress 7.2+: an imported post shows "Sobre API" and its route in the summary of the editor (Entity Fields API, no meta box), with a native popover for the administrators: where the fields come from, and links to the imports and to the mapping. Before 7.2, the meta box stays.

= 1.3.1 =
* The screen of the plugin names its author, like the other Sobre plugins.

= 1.3.0 =
* Polylang: each item becomes one post per language, linked as translations, with a column per language for the title and each field, a "Language shown" view and filling from the markers (- FR, - EN). Terms take the translations set in Polylang; a term without translation is reported, the plugin never links terms itself.
* New type File (document): PDF, office files and text downloaded to the Media Library, checked on the file itself.
* SVG images accepted once cleaned (enshrined/svg-sanitize from Sobre Utilities or Safe SVG, or the filter sobre_api_content_sanitize_svg).
* A field key used twice in a route shows in orange and gets the next number at the save, instead of losing the field.

= 1.2.0 =
* Mapping: example item shown as JSON, paths of every item of the first page, every Airtable column read from the schema, a path can be typed, paths missing from the example in orange.
* Groups of fields (tick several, shift + click), reordered with arrows; fields reordered and duplicated with the next number.
* A long mapping is sent in one field, so PHP max_input_vars no longer cuts it.

= 1.1.0 =
* Linked resources (one more call per item, same host) and parent post.
* Import on demand by a secret address; cron help folded, shown at once when imports are late.
* Simpler screens: cards for parameters and linked resources.

= 1.0.1 =
* Pagination: stops on a repeated page and suggests offset for token pagination.

= 1.0.0 =
* First version, rewritten from WP API Content Manager: native screens in Tools > Sobre API Content, an API and its routes on one page, a frequency per API, unchanged items skipped, images downloaded again only when they change, Markdown and HTML always filtered, history with its steps.
