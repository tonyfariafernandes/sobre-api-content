# Sobre API Content

Imports the contents of REST APIs into WordPress posts, on a schedule: field mapping without code, images in the Media Library, block bindings. No script on the public site; in the admin, native WordPress screens with a small stylesheet and script (no jQuery) on the plugin's page only.

Requires WordPress 6.7 and PHP 7.4.

## How it works

Everything is in **Tools > Sobre API Content**, in three tabs.

### Connections

* **An API**: a name, an authentication and the frequency of its automatic import.
  * Authentication: none (public API), a token sent in the `Authorization: Bearer` header, or OAuth 2 client credentials (the plugin asks the token address for an access token and keeps it until it expires).
  * Secrets (token, client secret) are never shown again once saved: a field left empty keeps them.
  * Frequency: disabled (manual import only), every 20 minutes, every hour, three times a day, twice a day, once a day, once a week, once a month.
* **Its routes**, on the same page and saved with it, one folding block each: an address of the API that gives a list of contents, imported into one post type. Routes, parameters and fields are added with a button.
  * Parameters added to the address (`?key=value`), with an optional description; each one can be turned off without deleting it.
  * Pagination: none, page number (`?page=1`, `?page=2`… until the first empty page), or a token given by each answer (`offset` for Airtable, `meta.next_cursor`…, until there is none). Optional maximum of pages, safety limit of 500. Choosing the token fills the parameter with `offset`. A page identical to the previous one (the API ignores the parameter) stops the import with a warning in the history, and nothing is deleted.
  * **Save and test**: asks the API for the first page and shows its first item. Nothing is imported.
* **The field mapping of a route** (button **Save and map the fields**): the first item of the API is shown as a list of paths with an example value. Two columns: the list of the fields, and the settings of the chosen one, one under the other with their explanations. Paths are chosen in lists with a search box, showing the example value of each one (a text field when the API cannot be read); the options of a type show as soon as it is chosen; the fallback image is chosen in the Media Library.
  * **List of items**: path of the list in the answer. Automatic: the answer itself, or its `data`, `records`, `items` or `results` key.
  * **Title** (required) and **identifier**: a field that never changes (`id`) finds the post again at each import. Without it, the title is used, so a renamed item becomes a new post.
  * **Other fields**, with a dotted path read in each item (`fields.Price`). In a list of objects, like Airtable attachments, a key is read in the first entry: `fields.Logo.url` (`fields.Logo.1.url` for the second one). For a list of values (`["value1", "value2"]`), an optional **index in the list** takes one of them (0 for the first); without it the whole list is used:

Types come in two groups in the list: the ones that **fill the post** (native content, excerpt, featured image, date, terms, shown by their own blocks), and the **custom fields** (a value of its own, shown by binding a block to it).

A custom field is saved under its **key**, unique in the route: a key used twice (or taken by the attachment ID of an Image or File field, `<key>_attachment_id`) shows in orange on the screen, and at the save gets the next number (`texte_cta_2`) instead of losing the field. The same key in two routes is fine: each post keeps its own value.

| Type | Saved as |
|---|---|
| Text | post meta, plain text (a list of texts is joined with commas) |
| Text with HTML | post meta, filtered by `wp_kses_post()` |
| Markdown, converted to HTML | post meta: headings (`### Title`), lists, paragraphs, bold, italics, inline code, links, then filtered by `wp_kses_post()` |
| Address (URL) | post meta, cleaned URL (`javascript:` and the like are removed) |
| Number | post meta, number |
| Date | post meta, as sent; shown in the date format of the site through block bindings |
| JSON (kept as is) | post meta, JSON text |
| Image | post meta: the address of the image, and the attachment ID in `<key>_attachment_id` when it is in the Media Library (option, on by default); fallback image |
| File (document) | post meta: the address on the site of a document downloaded to the Media Library (PDF, Word, Excel, PowerPoint, OpenDocument, text, checked on the file itself), for the link of a button, and its attachment ID in `<key>_attachment_id`; downloaded again only when it changes, deleted with the post |
| Post content, from Markdown | the content of the post (Post Content block), converted like above |
| Post content, from HTML | the content of the post, filtered by `wp_kses_post()` |
| Post excerpt (plain text) | the excerpt of the post (Post Excerpt block, for the cards): plain text without any sign of Markdown nor tag |
| Featured image | the featured image of the post, from the Media Library; fallback image |
| Publication date | the date of the post (detected, Unix timestamp in seconds or milliseconds, or a given format); a future date schedules the post |
| Terms of a taxonomy | the terms of the post in a taxonomy of its post type: a text, a list of texts, or a list of objects with the given key; missing terms created if asked; in a hierarchical taxonomy, the terms go under the term of a **parent field** (Category `Fashion`, Sub-category `Leather goods`), or level by level with a **separator** (`Clothes > Women`). They replace the terms of the post at each import: a term removed in the API is removed from the post |
| Parent post (item of a route) | the field gives the identifier of the parent item, in the same route or another one: the post is placed under the post imported from it (page hierarchy) |

### Linked resources and parents

* **Linked resource** (in the route): when an item only gives the identifier of another resource of the API. Give an alias (`customer`), the field of the identifier (`customer_id`) and the route of the resource, with `{id}` in place of its identifier (`https://api.example.com/customers/{id}`): the resource is asked for each identifier and nested under `@customer` in the item, so the mapping reads `@customer.name`. Same host and same authentication as the route (another host is refused: the token is never sent elsewhere); the identifier is encoded in the address; each resource is asked once per import, 500 calls at most per import; 5 lines at most per route. A change in the resource updates the post.
* **Example, Airtable linked records**: a Products table whose `Categories` field links to a Categories table gives `["recC1", "recC2"]`. Add the linked resource with the alias `cat`, field `fields.Categories`, route `https://api.airtable.com/v0/<base>/Categories/{id}`, then map `@cat` to **Terms of a taxonomy** with `fields.Nom` as **Key in each object**: the products get real WordPress categories, with their archive pages. An Airtable lookup field does the same without any call.
* **The paths offered in the mapping**: the fields of the items of the first page (an API that leaves out the empty fields is completed by the next items), shown as one example item in JSON. For an **Airtable** route, every column of the table comes from the schema of its base, even the columns empty in every record: the token needs the scope `schema.bases:read` (else the page says so and keeps to the first page). The schema is kept 12 hours, read again with « Read the API again ». A path that the API does not offer can be typed as it is; it shows in orange, like a saved path that the API no longer has (a renamed column).
* **Parent post** (a field type): the field gives the identifier of the parent item, in the same route or another one of the API; the post is placed under the post imported from it (page hierarchy, addresses like `/services/web-design/`). Parents are set at the end of the import, once every route is imported, and again at each import; a parent that finds no post is reported in the history.
* **For developers**: a linked resource is a join done by the plugin, its result embedded under `@name` in the item; nothing is flattened, so no name can collide with a field of the API. When the API offers expansion (a parameter like `expand=customer` or `_embed`), use it instead: the resource comes embedded in the answer and the mapping reads `customer.name`, without any extra call.

### Languages (Polylang)

With Polylang, a route of a translated post type has a **Languages** setting (without Polylang, nothing changes):

* **One language**: every item becomes a post in the chosen language. With a **translation key** (mapping), the posts of several routes of the API, one route per language, are linked as translations.
* **One item per language, its language given by a field** (`"lang": "en"`): the mapping says which field gives the **language** (`fr`, `fr_FR`, `fr-FR` or `Français` give French; an item in a language the site does not have is skipped and reported) and which field is the **translation key** shared by an item and its translations (a reference, a code). Two posts of the same language under one key: the first one is linked, the other is reported.
* **Every language in each item, one column per language** (Airtable: "Title - FR", "Title - EN"): the mapping is done once, in the **language of the mapping**. Above the mapping, **Language shown** switches to another language: the screen then only shows, for the title and each field, its **column in that language** (one choice per field, whatever the number of languages); the rest of the mapping is set once, in the language of the mapping. An empty column gives the same value in every language (price, image). **Fill with the markers** fills the empty columns from the markers set in the route (`- FR`, `- EN`: `fields.Title - FR` gives `fields.Title - EN`), without touching the ones already set; a column the API does not have shows in orange. Without a title column, a language is not imported.
* Each item becomes one post per ticked language, linked as translations of each other. A language whose title is empty in an item is skipped for that item. The posts of the language of the mapping keep the key of a site in one language: turning the languages on later keeps the posts already imported.
* **Terms** of a taxonomy translated by Polylang: Polylang is the reference. A post in another language gets the translations of the terms of the language of the mapping, as set in Polylang (Terms > translations column). A term without translation is reported in the history; the post then gets the term of its own column in its language (created if asked, never linked), or nothing for a field without column in that language. The plugin never links terms itself: translate a term once in Polylang, the next imports use it, even for posts that did not change.
* An item that disappears from the API is deleted in every language.

### Imports

The state of each API: last import and its result (created, updated, unchanged, skipped, deleted, errors), next automatic import (its last import, manual or automatic, plus its frequency: imported by hand at 18:10 every 20 minutes, next at 18:30), a warning when an import is more than 10 minutes late (the WordPress cron only runs when the site gets visits), number of imported contents, and two actions: **Import now** and **Delete the imported contents** (with their images).

**Import now** runs in the background, through the WordPress cron started at once: the page does not wait, so a long import cannot be cut by the timeout of the web server, and the tab shows the import running until it is finished. If it has not started after a minute (WordPress cron disabled, or a server that blocks the requests of the site to itself), a button runs it in the page instead.

### Imports on time

The WordPress cron runs when the site gets visits. A section of the Imports tab gives three ways to call it every 5 minutes, with the address and the commands of the site, none needing a dedicated server: an online cron service (cron-job.org…), a scheduled task of the host (cPanel, Plesk, also on shared hosting), or a line of the server crontab with WP-CLI. Then `DISABLE_WP_CRON` can go in `wp-config.php`. A test of **Tools > Site Health** warns when imports are more than 30 minutes late, or when the WordPress cron is disabled and nothing has been imported for twice the frequency of an API.

### Import on demand

To import as soon as the data change, without waiting for the automatic import: another service calls a secret address of the site, and the import of that API starts at once (a webhook). Off by default: in the API settings, under the frequency, tick "Also import when another service asks for it" and the secret address shows, with a Copy button and how to use it.

* Address: `/wp-json/sobre-api-content/v1/import/<API>?key=<key>` (GET or POST, or the key in an `X-Sobre-Key` header instead of `key=`). It answers at once (`202`) and the import runs in the background. The automatic import at the frequency goes on.
* Airtable: Automations, trigger "When a record is created" or "When a record is updated", action "Run a script": `await fetch('<secret address>', { method: 'POST' });`
* Make or Zapier: an HTTP module or Webhooks by Zapier, POST to the secret address. Cron of the server: `curl -X POST '<secret address>'`.
* One key of 32 characters per API, compared in constant time, a new one on request (the old address stops working); a wrong key gets a `401` and starts nothing.

### History

The last 50 imports, newest first: their result, their errors shown at once, their steps (pages read, errors, images refused) and a text file to download for each one. Steps of debugging (each page and its address, secret parameters hidden) are kept when `WP_DEBUG` is on.

## What an import does

* Each API has its own WordPress cron event, at its frequency, set again after each of its imports; a lost event is recreated as soon as an administrator opens the admin.
* One import at a time: a lock of 30 minutes at most; an automatic import that finds another one running is tried again 5 minutes later. A fatal error writes what was done to the history and releases the lock.
* A post is rewritten only when a mapped value or the mapping has changed (an image counts by its identity, not by its address): an unchanged item touches nothing (no new modification date, no notification to IndexNow or other plugins).
* The status chosen by hand (draft, private) is kept. Only the scheduling follows the publication date.
* After a complete import, the posts of the API no longer in its answers are deleted, with their images. Never after an error (a route that fails, a wrong token, a refusal for quota or rate limit, HTTP 429, tried again once after the wait asked by the API) nor after an empty answer.
* A field that the API no longer sends (many APIs leave out the empty fields) is emptied: custom field removed, content or excerpt emptied, terms removed, featured image removed or replaced by the fallback image.
* Images:
  * each image belongs to its post (one file per post and per field) and is deleted with it;
  * it is downloaded again only when the image changes: the value of the **image identifier** chosen in the mapping, else the `id` next to its address (Airtable: `fields.Logo.id` next to `fields.Logo.url`), else its address without query string. Addresses that change at each request (Airtable, signed addresses) do not download the image again;
  * when the file changes, the attachment keeps its ID;
  * only real images are kept (JPEG, PNG, GIF, WebP, AVIF), checked on the file itself; an **SVG** is kept once cleaned (scripts and events removed) by the library enshrined/svg-sanitize, bundled by Sobre Utilities and Safe SVG, or by a cleaner plugged on the filter `sobre_api_content_sanitize_svg`; without a cleaner, it is refused;
  * no intermediate sizes by default, to keep the imports light (filter `sobre_api_content_image_sizes`). An image not downloaded counts as an error and is tried again at the next import.
* Requests go through `wp_safe_remote_get()`: addresses of the local network are refused.

## Show the fields in the site

The fields are native custom fields: post meta registered for their post type, with their label, shown in the REST API and in the Custom fields panel of the editor. They are chosen in the editor, without code:

1. In Appearance > Editor, open the template of the post type (single), or a Query Loop that lists it (cards).
2. Select a Paragraph, Heading, Image or Button block, then in its settings, **Attributes** panel, bind its text, image or link to a field: they are listed by their label (native "Post meta" source, `core/post-meta`).

Through block bindings, dates show in the date format of the site, and HTML or Markdown fields fit in the bound block: paragraphs become line breaks, headings bold lines, list items lines. For a long text, map it to the **post content** and use the Post Content block; for the cards, map it to the **post excerpt** (plain text). In PHP: `get_post_meta( $post_id, 'price', true )`.

**Empty fields.** Many APIs do not fill every field of every item. On the site, a block bound to a field that is empty on the post shown (text, button text or link, image address) is left out of the page, like a block hidden with the Hide option of the editor: nothing in the HTML, not a CSS rule. A group, columns, buttons, details or cover left empty by it go too; the summary of a Details block does not count. A container that holds no bound block (spacer, decoration) is never touched. On for each route, turned off with "Hide the blocks bound to an empty field" in the settings of the route. The editor still shows every block. In the field mapping, each field shows in how many imported posts it is filled: the blocks of a field seldom filled will often be left out.

Each imported post has a small "Imported from an API" box on its edit screen.

## Frequently asked questions

**The automatic imports do not run.** They go through the WordPress cron, which runs when the site gets visits. If it is disabled (`DISABLE_WP_CRON`), a server cron must call `wp-cron.php`: the Imports tab says so.

**My API is on the local network and is refused.** Requests go through `wp_safe_remote_get()`, which refuses local addresses. Allow its host with the WordPress filter `http_request_host_is_external`.

## Data

* Settings: option `sobre_api_content_apis`; import results: `sobre_api_content_status`; history: `sobre_api_content_log` (not loaded on every page).
* Imported posts: meta `_sobre_api_source` (API), `_sobre_api_route`, `_sobre_api_key` (identifier), `_sobre_api_hash` (to skip unchanged items).
* Imported images: meta `_sobre_api_post` (their post) and `_sobre_api_image` (identity of the image).
* Deactivation removes the schedule. Deleting the plugin removes its settings, results, history and temporary data; the imported contents and their images stay.

## Filters

* `sobre_api_content_image_sizes` (bool, default `false`): generate the intermediate sizes of the imported images.
* `sobre_api_content_sanitize_svg` (`null`, string `$svg`): return the cleaned SVG, or `''` to refuse it, to use another cleaner than enshrined/svg-sanitize.

## Translations

English, French included (`languages/`).

## Changelog

### 1.5.0
* Empty fields: a block bound to a field left empty by the API is left out of the page on the site (not hidden in CSS), with the group, columns, buttons, details or cover left empty by it. On for each route, can be turned off in its settings.
* Field mapping: each field shows in how many imported posts it is filled.

### 1.4.0
* Polylang: a route per language, its posts linked as translations by a translation key shared by the routes of the API (case A).
* Polylang: one item per language, its language read in a field (fr, fr_FR, fr-FR or Français give French; an unknown language is skipped and reported), linked by a translation key (case C).

### 1.3.2
* WordPress 7.2+: an imported post shows "Sobre API" and its route in the summary of the editor (Entity Fields API, no meta box), with a native popover for the administrators: where the fields come from, and links to the imports and to the mapping. Before 7.2, the meta box stays.

### 1.3.1
* The screen of the plugin names its author, like the other Sobre plugins.

### 1.3.0
* Polylang: each item becomes one post per language, linked as translations, with a column per language for the title and each field, a "Language shown" view and filling from the markers (- FR, - EN). Terms take the translations set in Polylang; a term without translation is reported, the plugin never links terms itself.
* New type File (document): PDF, office files and text downloaded to the Media Library, checked on the file itself.
* SVG images accepted once cleaned (enshrined/svg-sanitize from Sobre Utilities or Safe SVG, or the filter sobre_api_content_sanitize_svg).
* A field key used twice in a route shows in orange and gets the next number at the save, instead of losing the field.

### 1.2.0
* Mapping: example item shown as JSON, paths of every item of the first page, every Airtable column read from the schema, a path can be typed, paths missing from the example in orange.
* Groups of fields (tick several, shift + click), reordered with arrows; fields reordered and duplicated with the next number.
* A long mapping is sent in one field, so PHP max_input_vars no longer cuts it.

### 1.1.0
* Linked resources (one more call per item, same host) and parent post.
* Import on demand by a secret address; cron help folded, shown at once when imports are late.
* Simpler screens: cards for parameters and linked resources.

### 1.0.1
* Pagination: stops on a repeated page and suggests offset for token pagination.

### 1.0.0
* First version, rewritten from WP API Content Manager.

## Licence

GPL-2.0-or-later. Author: Tony Faria-Fernandes ([Adopt'un site](https://adoptunsite.fr/)).
