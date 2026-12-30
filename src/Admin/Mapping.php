<?php
/**
 * Field mapping of a route, in two columns: the list of the fields, and the settings of the chosen one, one under
 * the other with their explanations. Paths are chosen in lists with a search box, with the example value of each
 * one; the options of a type show as soon as it is chosen. The sample of the API is kept 10 minutes, so that the
 * screen does not call the API at each display.
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Client;
use Sobre\ApiContent\Importer;
use Sobre\ApiContent\Languages;
use Sobre\ApiContent\Settings;

defined('ABSPATH') || exit;

final class Mapping {

	const SAVE = 'sobre_api_content_save_mapping';

	/** The route imports several languages (Polylang): only then the rows of the columns of each language are drawn. */
	private static bool $multilingual = false;

	/** Imported posts of the route that fill each custom field: key => count, '' => number of imported posts. */
	private static array $fill = [];

	public static function hooks(): void {
		add_action('admin_post_' . self::SAVE, [self::class, 'save']);
	}

	/** First page of the route, from the cache unless asked again. */
	private static function sample(string $api_id, array $api, string $route_id, array $route) {
		$key = 'sobre_api_content_sample_' . md5($api_id . '/' . $route_id);
		$refresh = !empty($_GET['refresh']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the API again, changes nothing
		$data = $refresh ? false : get_transient($key);
		if ($data === false) {
			$data = Client::first_page($api_id, $api, $route);
			if (!is_wp_error($data)) {
				set_transient($key, $data, 10 * MINUTE_IN_SECONDS);
			}
		}

		return $data;
	}

	/** Columns of an Airtable table, kept 12 hours (the schema changes rarely), read again with the API. */
	private static function schema(string $api_id, array $api, string $route_id, array $route) {
		if (!Client::airtable_table($route['url'] ?? '')) {
			return null;
		}
		$key = 'sobre_api_content_schema_' . md5($api_id . '/' . $route_id . '/' . ($route['url'] ?? ''));
		$fields = empty($_GET['refresh']) ? get_transient($key) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the API again, changes nothing
		if (!is_array($fields)) {
			$fields = Client::airtable_fields($api_id, $api, $route);
			if (is_array($fields)) {
				set_transient($key, $fields, 12 * HOUR_IN_SECONDS);
			}
		}

		return $fields;
	}

	/** The first item with its linked resources (@name), kept 10 minutes like the sample, for the lists of paths. */
	private static function with_joins(array $item, string $api_id, array $api, string $route_id, array $route): array {
		$key = 'sobre_api_content_joined_' . md5($api_id . '/' . $route_id . '/' . wp_json_encode($route['joins']) . '/' . wp_json_encode($item));
		$joined = empty($_GET['refresh']) ? get_transient($key) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the API again, changes nothing
		if (!is_array($joined)) {
			$cache = [];
			$calls = 0;
			$joined = Client::with_joins($item, $route, $api_id, $api, '', $cache, $calls);
			set_transient($key, $joined, 10 * MINUTE_IN_SECONDS);
		}

		return $joined;
	}

	public static function render(string $api_id, array $api, string $route_id, array $route): void {
		$data = self::sample($api_id, $api, $route_id, $route);
		$items = is_wp_error($data) ? [] : Client::list($data, $route['items_path']);
		if ($items && is_array($items[0]) && !empty($route['joins'])) {
			$items[0] = self::with_joins($items[0], $api_id, $api, $route_id, $route);
		}
		$paths = Client::paths_of($items);
		self::$fill = self::fill($api_id, $route_id, $route);
		// Airtable: every column of the table from its schema, the examples from the records when they have a value
		$schema = self::schema($api_id, $api, $route_id, $route);
		if (is_array($schema)) {
			$paths += Client::airtable_paths($schema);
		}
		$lists = is_wp_error($data) ? [] : array_filter(Client::paths($data), function ($path) {
			return $path[0] === 'list';
		});
		$errors = get_transient('sobre_api_content_mapping_' . get_current_user_id());
		delete_transient('sobre_api_content_mapping_' . get_current_user_id());
		$type = get_post_type_object($route['post_type']);
		?>
		<p><a href="<?php echo esc_url(Page::url(['api' => $api_id]) . '#route-' . $route_id); ?>">&larr; <?php echo esc_html($api['name'] . ' / ' . $route['name']); ?></a></p>
		<h2><?php esc_html_e('Field mapping', 'sobre-api-content'); ?></h2>
		<p>
			<?php
			/* translators: 1: route address, 2: post type */
			printf(esc_html__('Each item of %1$s becomes a post of the type %2$s.', 'sobre-api-content'), '<code>' . esc_html($route['url']) . '</code>', '<strong>' . esc_html($type ? $type->labels->singular_name : $route['post_type']) . '</strong>');
			?>
		</p>
		<?php if (is_array($errors) && $errors) : ?>
			<div class="notice notice-warning inline"><ul>
				<?php foreach ($errors as $error) : ?>
					<li><?php echo esc_html($error); ?></li>
				<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>
		<?php if (is_wp_error($data)) : ?>
			<div class="notice notice-error inline"><p><strong><?php esc_html_e('The API could not be read:', 'sobre-api-content'); ?></strong> <?php echo esc_html($data->get_error_message()); ?> <?php esc_html_e('The paths can still be typed by hand.', 'sobre-api-content'); ?></p></div>
		<?php elseif (!$items) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e('No list of items found in the answer: give its path in "List of items" below.', 'sobre-api-content'); ?></p></div>
		<?php else : ?>
			<details<?php echo $route['title_path'] === '' ? ' open' : ''; ?>>
				<summary>
					<?php
					/* translators: %d: number of items */
					echo esc_html(sprintf(__('Example item, in JSON (%d items on the first page)', 'sobre-api-content'), count($items)));
					?>
				</summary>
				<p class="description"><?php esc_html_e('One example item, made from the first one and completed with the fields found in the next ones (some APIs, like Airtable, leave out the empty fields). [ ] is a list: a path like images.url reads its first entry, images.1.url the second one. Long texts are cut.', 'sobre-api-content'); ?></p>
				<pre class="sobre-api-json"><?php echo esc_html((string) wp_json_encode(Client::shorten(Client::merged($items)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre>
			</details>
		<?php endif; ?>
		<p>
			<a href="<?php echo esc_url(Page::url(['api' => $api_id, 'route' => $route_id, 'refresh' => 1])); ?>" data-sobre-busy="<?php esc_attr_e('Reading the API…', 'sobre-api-content'); ?>"><?php esc_html_e('Read the API again', 'sobre-api-content'); ?></a>
			<?php if (is_array($schema)) : ?>
				<span class="description">
					<?php
					/* translators: %d: number of columns */
					echo esc_html(sprintf(_n('All the %d column of the Airtable table are listed, from its schema.', 'All the %d columns of the Airtable table are listed, from its schema.', count($schema), 'sobre-api-content'), count($schema)));
					?>
				</span>
			<?php elseif (is_wp_error($schema)) : ?>
				<span class="description"><?php esc_html_e('Only the columns filled in the first page are listed: add the scope schema.bases:read to the token to list them all.', 'sobre-api-content'); ?></span>
			<?php endif; ?>
		</p>
		<?php
		// Polylang, every language in columns: the languages and their markers, for the choice of the language shown
		$languages = Languages::of_route($route);
		self::$multilingual = count($languages) > 1;
		if (self::$multilingual) {
			$all = Languages::all();
			$data = ['source' => (string) array_key_first($languages), 'languages' => []];
			foreach ($languages as $slug => $marker) {
				$data['languages'][$slug] = ['name' => $all[$slug] ?? $slug, 'marker' => $marker];
			}
			printf('<script type="application/json" id="sobre-api-languages">%s</script>', wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and & escaped
		}
		// The lists of paths, sent once for every choice of a path on the page (not one copy per field)
		foreach (['items' => $paths, 'lists' => $lists] as $set => $list) {
			$values = [];
			foreach ($list as $path => [$kind, $sample]) {
				$values[(string) $path] = self::sample_text($kind, $sample);
			}
			printf('<script type="application/json" id="%s">%s</script>', esc_attr('sobre-api-paths-' . $set), wp_json_encode((object) $values, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and & escaped
		}
		?>

		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php Page::form_fields(self::SAVE, ['api' => $api_id, 'route' => $route_id]); ?>
			<?php if (count($languages) > 1) : ?>
				<p class="sobre-api-langbar">
					<label for="sobre-api-lang-view"><?php esc_html_e('Language shown', 'sobre-api-content'); ?></label>
					<select id="sobre-api-lang-view" data-sobre-lang-view>
						<?php foreach ($languages as $slug => $marker) : ?>
							<option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($slug === array_key_first($languages) ? sprintf(/* translators: %s: language */ __('%s (language of the mapping)', 'sobre-api-content'), $all[$slug] ?? $slug) : ($all[$slug] ?? $slug)); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="sobre-api-markers" data-sobre-markers hidden>
						<?php $markers = (array) ($route['languages']['markers'] ?? []); ?>
						<?php foreach ($languages as $slug => $marker) : ?>
							<label class="screen-reader-text" for="<?php echo esc_attr('sobre-marker-' . $slug); ?>"><?php echo esc_html(sprintf(/* translators: %s: language */ __('Marker of the columns in %s', 'sobre-api-content'), $all[$slug] ?? $slug)); ?></label>
							<input type="text" id="<?php echo esc_attr('sobre-marker-' . $slug); ?>" name="<?php echo esc_attr('mapping[markers][' . $slug . ']'); ?>" value="<?php echo esc_attr($markers[$slug] ?? ''); ?>" class="small-text code" placeholder="<?php echo esc_attr('- ' . strtoupper($slug)); ?>" data-lang="<?php echo esc_attr($slug); ?>">
						<?php endforeach; ?>
						<button type="button" class="button" data-sobre-fill-lang title="<?php esc_attr_e('Fills the empty columns of this language: the marker of the language of the mapping replaced by the one of this language (Title - FR gives Title - EN). The columns already set stay.', 'sobre-api-content'); ?>"><?php esc_html_e('Fill the empty columns', 'sobre-api-content'); ?></button>
					</span>
					<span class="description" data-sobre-lang-count data-text="<?php /* translators: 1: fields with a column in this language, 2: all the fields */ esc_attr_e('%1$d fields out of %2$d have their own column', 'sobre-api-content'); ?>" data-text-one="<?php /* translators: %2$d: all the fields */ esc_attr_e('1 field out of %2$d has its own column', 'sobre-api-content'); ?>" data-missing-one="<?php esc_attr_e(', 1 not found', 'sobre-api-content'); ?>" data-missing-some="<?php /* translators: %d: columns not found in the API */ esc_attr_e(', %d not found', 'sobre-api-content'); ?>"></span>
				</p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="sobre-map-items"><?php esc_html_e('List of items', 'sobre-api-content'); ?></label></th>
					<td>
						<?php
						$found = is_wp_error($data) ? '' : Client::list_path($data);
						/* translators: %s: path found */
						self::path('sobre-map-items', 'mapping[items_path]', $route['items_path'], $lists, $found !== '' ? sprintf(__('Automatic (%s)', 'sobre-api-content'), $found) : __('Automatic', 'sobre-api-content'), false, 'lists');
						?>
						<p class="description"><?php esc_html_e('The list to go through, in the answer of the API: each of its entries becomes a post. Automatic: the answer itself, or its data, records, items or results key.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="sobre-map-title"><?php esc_html_e('Title', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::path('sobre-map-title', 'mapping[title_path]', $route['title_path'], $paths, __('Choose a field', 'sobre-api-content'), true); ?>
						<p class="description"><?php esc_html_e('Required: the title of the post. An item without a title is not imported.', 'sobre-api-content'); ?></p>
						<?php self::lang_values('mapping[title_langs]', $route['title_langs'] ?? []); ?>
					</td>
				</tr>
				<?php self::lang_row('sobre-map-title-lang', 'title'); ?>
				<tr>
					<th scope="row"><label for="sobre-map-key"><?php esc_html_e('Identifier', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::path('sobre-map-key', 'mapping[key_path]', $route['key_path'], $paths, __('The title', 'sobre-api-content')); ?>
						<p class="description"><?php esc_html_e('Finds the post again at each import, to update it instead of creating another one. Choose a field that never changes (id). With the title, a renamed item becomes a new post.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<?php $mode = Languages::mode($route); ?>
				<?php if ($mode === 'field') : ?>
					<tr>
						<th scope="row"><label for="sobre-map-lang"><?php esc_html_e('Language', 'sobre-api-content'); ?></label></th>
						<td>
							<?php self::path('sobre-map-lang', 'mapping[lang_path]', $route['lang_path'] ?? '', $paths, __('Choose a field', 'sobre-api-content'), true); ?>
							<p class="description"><?php esc_html_e('The field that gives the language of each item: fr, fr_FR, fr-FR or Français all give French. An item in a language the site does not have is skipped.', 'sobre-api-content'); ?></p>
						</td>
					</tr>
				<?php endif; ?>
				<?php if ($mode === 'one' || $mode === 'field') : ?>
					<tr>
						<th scope="row"><label for="sobre-map-translation"><?php esc_html_e('Translation key', 'sobre-api-content'); ?></label></th>
						<td>
							<?php self::path('sobre-map-translation', 'mapping[translation_path]', $route['translation_path'] ?? '', $paths, __('None', 'sobre-api-content')); ?>
							<p class="description"><?php esc_html_e('A field with the same value in an item and in its translations (a reference, a code): the posts that share it are linked as translations, even from another route of this API (a route per language). Optional.', 'sobre-api-content'); ?></p>
						</td>
					</tr>
				<?php endif; ?>
			</table>

			<h3 id="sobre-api-other-fields"><?php esc_html_e('Other fields', 'sobre-api-content'); ?></h3>
			<?php self::fields($route, $paths, array_map(function ($r) {
				return $r['name'];
			}, $api['routes'] ?? [])); ?>
			<?php // Last input of the form: if it does not reach the server, the sending was cut (max_input_vars) ?>
			<input type="hidden" name="mapping[_end]" value="1">
			<input type="hidden" name="mapping_json" value="" data-sobre-mapping-json>
			<?php submit_button(__('Save the field mapping', 'sobre-api-content')); ?>
		</form>
		<?php self::help($route); ?>
		<?php
	}

	private static function sample_text(string $kind, string $sample): string {
		/* translators: %d: number of entries */
		return $kind === 'list' ? sprintf(_n('%d entry', '%d entries', (int) $sample, 'sobre-api-content'), (int) $sample) : $sample;
	}

	/**
	 * Choice of a path, in a list with a search box (the script turns the select into one), with the example value
	 * of each path. A text field when the API could not be read.
	 */
	private static function path(string $id, string $name, string $value, array $paths, string $empty, bool $required = false, string $set = 'items'): void {
		if (!$paths) {
			printf('<input type="text" id="%s" name="%s" value="%s" class="regular-text code"%s>', esc_attr($id), esc_attr($name), esc_attr($value), $required ? ' required' : '');

			return;
		}
		// Only the chosen path in the select: the script offers the others from the list of the page (data-sobre-paths)
		?>
		<select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" class="regular-text" data-sobre-search data-sobre-paths="<?php echo esc_attr($set); ?>" data-missing-text="<?php esc_attr_e('Not found in the API: check its name', 'sobre-api-content'); ?>" data-use="<?php /* translators: %s: path typed */ esc_attr_e('Use "%s"', 'sobre-api-content'); ?>"<?php echo $required ? ' required' : ''; ?>>
			<option value=""><?php echo esc_html($empty); ?></option>
			<?php if ($value !== '') : ?>
				<option value="<?php echo esc_attr($value); ?>" selected><?php echo esc_html($value); ?></option>
			<?php endif; ?>
		</select>
		<?php
	}


	/**
	 * How many imported posts of the route fill each custom field, in one query: shows which blocks of a template will
	 * often be empty (and left out of the page, see EmptyBlocks).
	 */
	private static function fill(string $api_id, string $route_id, array $route): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- counts only, on the admin screen of the route
		$fill = ['' => (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = %s
			INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s AND r.meta_value = %s
			WHERE p.post_status <> 'trash'",
			Importer::SOURCE,
			$api_id,
			Importer::ROUTE,
			$route_id
		))];
		$keys = array_values(array_unique(array_filter(array_column($route['fields'] ?? [], 'key'))));
		if ($fill[''] && $keys) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- same
			$rows = $wpdb->get_results($wpdb->prepare(
				"SELECT m.meta_key, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = %s
				INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s AND r.meta_value = %s
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE p.post_status <> 'trash' AND m.meta_key IN (" . implode(',', array_fill(0, count($keys), '%s')) . ") AND m.meta_value <> ''
				GROUP BY m.meta_key",
				array_merge([Importer::SOURCE, $api_id, Importer::ROUTE, $route_id], $keys)
			));
			foreach ((array) $rows as $row) {
				$fill[$row->meta_key] = (int) $row->n;
			}
		}

		return $fill;
	}

	/** Two columns: the list of the fields, and the settings of the chosen one. */
	private static function fields(array $route, array $paths, array $targets): void {
		// Only the taxonomies shown in the admin: not the internal ones of other plugins (Polylang: language, post_translations)
		$taxonomies = array_filter(get_object_taxonomies($route['post_type'], 'objects'), function ($taxonomy) {
			return $taxonomy->show_ui && $taxonomy->name !== 'post_format';
		});
		$types = Settings::type_labels();
		?>
		<div class="sobre-api-mapping">
			<div class="sobre-api-mapping-list">
				<?php $groups = $route['groups'] ?? []; ?>
				<ul id="sobre-api-field-list" data-group="">
					<?php
					foreach ($route['fields'] as $i => $field) {
						if (!isset($groups[$field['group'] ?? ''])) {
							self::item((string) $i, $field, $types);
						}
					}
					?>
				</ul>
				<div id="sobre-api-groups">
					<?php
					foreach ($groups as $group => $name) {
						self::group($group, $name, array_filter($route['fields'], function ($field) use ($group) {
							return ($field['group'] ?? '') === $group;
						}), $types);
					}
					?>
				</div>
				<p class="sobre-api-list-actions">
					<button type="button" class="button" data-sobre-add-field><?php esc_html_e('Add a field', 'sobre-api-content'); ?></button>
					<button type="button" class="button" data-sobre-add-group data-empty="<?php echo esc_attr_x('Group', 'button: make a group', 'sobre-api-content'); ?>" data-some="<?php /* translators: %d: number of ticked fields */ echo esc_attr_x('Group (%d)', 'button: make a group of the ticked fields', 'sobre-api-content'); ?>" title="<?php esc_attr_e('Make a group, with the ticked fields if any', 'sobre-api-content'); ?>"><?php echo esc_html_x('Group', 'button: make a group', 'sobre-api-content'); ?></button>
					<button type="button" class="button" data-sobre-duplicate hidden data-some="<?php /* translators: %d: number of ticked fields */ esc_attr_e('Duplicate (%d)', 'sobre-api-content'); ?>" title="<?php esc_attr_e('Copy the ticked fields; their numbers go up by one (card 1 gives card 2)', 'sobre-api-content'); ?>"><?php esc_html_e('Duplicate', 'sobre-api-content'); ?></button>
				</p>
				<p class="description"><?php esc_html_e('Tick fields (shift + click for several), then group or duplicate them. Groups only tidy this list and change nothing in the import. A copy takes the next number: Icon card 1 gives Icon card 2, in its label, key and path.', 'sobre-api-content'); ?></p>
				<?php if (!$route['fields']) : ?>
					<p class="description"><?php esc_html_e('Besides the title: post meta (text, number, image…), featured image, publication date, terms.', 'sobre-api-content'); ?></p>
				<?php endif; ?>
			</div>
			<div class="sobre-api-mapping-panels" id="sobre-api-field-panels">
				<?php
				foreach ($route['fields'] as $i => $field) {
					self::panel((string) $i, $field, $paths, $taxonomies, $targets, $groups);
				}
				?>
				<p class="description sobre-api-mapping-empty"><?php esc_html_e('Choose a field in the list, or add one.', 'sobre-api-content'); ?></p>
			</div>
		</div>
		<template id="sobre-api-tpl-item"><?php self::item('__ROW__', ['path' => '', 'type' => 'text'], $types); ?></template>
		<template id="sobre-api-tpl-group"><?php self::group('__GROUP__', '', [], $types); ?></template>
		<template id="sobre-api-tpl-panel"><?php self::panel('__ROW__', ['path' => '', 'type' => 'text'], $paths, $taxonomies, $targets, $groups); ?></template>
		<?php
	}

	/** The columns of the other languages, kept in hidden inputs (only the ones filled): the script edits them. */
	private static function lang_values(string $name, array $values): void {
		echo '<span class="sobre-api-lang-values" data-sobre-lang-name="' . esc_attr($name) . '">';
		foreach ($values as $language => $path) {
			printf('<input type="hidden" name="%s" value="%s" data-lang="%s">', esc_attr($name . '[' . $language . ']'), esc_attr($path), esc_attr($language));
		}
		echo '</span>';
	}

	/**
	 * The column of the language shown (Polylang), one choice whatever the number of languages: it edits the hidden
	 * input of that language. Shown only when another language than the one of the mapping is chosen.
	 */
	private static function lang_row(string $id, string $kind): void {
		if (!self::$multilingual) {
			return;
		}
		$labels = [
			'title' => [__('Title in', 'sobre-api-content'), __('Choose the title column (else this language is not imported)', 'sobre-api-content')],
			'field' => [__('Column in', 'sobre-api-content'), __('Same value as the language of the mapping', 'sobre-api-content')],
			'image' => [__('Image identifier in', 'sobre-api-content'), __('Same as the language of the mapping', 'sobre-api-content')],
		];
		?>
		<tr class="sobre-api-lang-row sobre-api-lang-row-<?php echo esc_attr($kind); ?>">
			<th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($labels[$kind][0]); ?> <span data-sobre-lang-label></span></label></th>
			<td>
				<select id="<?php echo esc_attr($id); ?>" class="regular-text" data-sobre-search data-sobre-paths="items" data-sobre-lang-editor data-missing-text="<?php esc_attr_e('Not found in the API: check its name', 'sobre-api-content'); ?>" data-use="<?php /* translators: %s: path typed */ esc_attr_e('Use "%s"', 'sobre-api-content'); ?>">
					<option value=""><?php echo esc_html($labels[$kind][1]); ?></option>
				</select>
				<p class="description"><?php esc_html_e('In the language of the mapping:', 'sobre-api-content'); ?> <code data-sobre-lang-source></code></p>
			</td>
		</tr>
		<?php
	}


	/** A group of fields: a folding header with its name and number of fields, its name to edit, and its fields. */
	private static function group(string $group, string $name, array $fields, array $types): void {
		$id = 'sobre-group-' . $group;
		?>
		<details class="sobre-api-group" data-group="<?php echo esc_attr($group); ?>">
			<summary>
				<strong data-sobre-group-title data-empty="<?php esc_attr_e('New group', 'sobre-api-content'); ?>"><?php echo esc_html($name !== '' ? $name : __('New group', 'sobre-api-content')); ?></strong>
				<span class="sobre-api-group-move">
					<button type="button" class="button-link" data-sobre-move-group="up" aria-label="<?php esc_attr_e('Move the group up', 'sobre-api-content'); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
					<button type="button" class="button-link" data-sobre-move-group="down" aria-label="<?php esc_attr_e('Move the group down', 'sobre-api-content'); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
				</span>
				<span class="sobre-api-group-count" data-one="<?php esc_attr_e('1 field', 'sobre-api-content'); ?>" data-some="<?php /* translators: %d: number of fields */ esc_attr_e('%d fields', 'sobre-api-content'); ?>" data-none="<?php esc_attr_e('no field', 'sobre-api-content'); ?>"></span>
			</summary>
			<div class="sobre-api-group-body">
				<p class="sobre-api-group-name">
					<label for="<?php echo esc_attr($id . '-name'); ?>"><?php esc_html_e('Name of the group', 'sobre-api-content'); ?></label>
					<input type="text" id="<?php echo esc_attr($id . '-name'); ?>" name="<?php echo esc_attr('mapping[groups][' . $group . ']'); ?>" value="<?php echo esc_attr($name); ?>" class="widefat" placeholder="<?php esc_attr_e('Product card', 'sobre-api-content'); ?>" data-sobre-group-name>
				</p>
				<ul data-group="<?php echo esc_attr($group); ?>">
					<?php
					foreach ($fields as $i => $field) {
						self::item((string) $i, $field, $types);
					}
					?>
				</ul>
				<p class="sobre-api-group-actions">
					<button type="button" class="button-link" data-sobre-add-field="<?php echo esc_attr($group); ?>"><?php esc_html_e('Add a field here', 'sobre-api-content'); ?></button>
					<button type="button" class="button-link button-link-delete" data-sobre-remove-group="<?php echo esc_attr($group); ?>"><?php esc_html_e('Remove the group (its fields are kept)', 'sobre-api-content'); ?></button>
				</p>
			</div>
		</details>
		<?php
	}

	/** Entry of the list of fields: its label, its path and its type, updated while typing. */
	private static function item(string $row, array $field, array $types): void {
		?>
		<li data-sobre-field="<?php echo esc_attr('sobre-field-' . $row); ?>">
			<input type="checkbox" class="sobre-api-pick" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: label of the field */ __('Select "%s"', 'sobre-api-content'), ($field['label'] ?? '') !== '' ? $field['label'] : $field['path'])); ?>">
			<button type="button" class="sobre-api-field-item" data-sobre-show="<?php echo esc_attr('sobre-field-' . $row); ?>">
				<strong data-sobre-label data-empty="<?php esc_attr_e('New field', 'sobre-api-content'); ?>"><?php echo esc_html(($field['label'] ?? '') !== '' ? $field['label'] : ($field['path'] !== '' ? $field['path'] : __('New field', 'sobre-api-content'))); ?></strong>
				<code data-sobre-path data-same="<?php esc_attr_e('same value', 'sobre-api-content'); ?>"><?php echo esc_html($field['path']); ?></code>
				<span data-sobre-type><?php echo esc_html($types[$field['type']] ?? ''); ?></span>
				<?php if (($field['key'] ?? '') !== '' && !empty(self::$fill[''])) : ?>
					<?php $filled = self::$fill[$field['key']] ?? 0; ?>
					<span class="sobre-api-fill<?php echo $filled ? '' : ' is-empty'; ?>">
						<?php
						/* translators: 1: posts where the field has a value, 2: imported posts */
						echo esc_html(sprintf(__('Filled in %1$d of %2$d posts', 'sobre-api-content'), $filled, self::$fill['']));
						?>
					</span>
				<?php endif; ?>
			</button>
			<span class="sobre-api-field-move">
				<button type="button" class="button-link" data-sobre-move-field="up" aria-label="<?php esc_attr_e('Move the field up', 'sobre-api-content'); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
				<button type="button" class="button-link" data-sobre-move-field="down" aria-label="<?php esc_attr_e('Move the field down', 'sobre-api-content'); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
			</span>
		</li>
		<?php
	}

	/** Settings of a field, one under the other, each with its explanation. */
	private static function panel(string $row, array $field, array $paths, array $taxonomies, array $targets, array $groups = []): void {
		$name = 'mapping[fields][' . $row . ']';
		$id = 'sobre-field-' . $row;
		$fallback = (int) ($field['fallback'] ?? 0);
		$descriptions = [
			'text' => __('Plain text, without tags. A list of texts is joined with commas.', 'sobre-api-content'),
			'html' => __('The HTML is kept, filtered by WordPress: no script nor event attribute.', 'sobre-api-content'),
			'markdown' => __('Converts headings (### Title), lists, paragraphs, **bold**, *italics* and [link](address) to HTML, filtered by WordPress. In a bound paragraph, headings become bold lines.', 'sobre-api-content'),
			'content_markdown' => __('The content of the post (Post Content block), converted from Markdown: headings, lists, paragraphs, bold, italics, links. For a long text, better than a bound paragraph.', 'sobre-api-content'),
			'content_html' => __('The content of the post (Post Content block), as HTML filtered by WordPress.', 'sobre-api-content'),
			'excerpt' => __('The excerpt of the post (Post Excerpt block, for the cards of a Query Loop): plain text, without any sign of Markdown (**, ###, links) nor tag. It can come from the same field as the content.', 'sobre-api-content'),
			'url' => __('A cleaned address: javascript: and invalid addresses are removed.', 'sobre-api-content'),
			'number' => __('A whole or decimal number. Any other value leaves the field empty.', 'sobre-api-content'),
			'date' => __('Kept as sent. Shown in the date format of the site through block bindings.', 'sobre-api-content'),
			'json' => __('Kept as JSON text, for a use in PHP (json_decode).', 'sobre-api-content'),
			'image' => __('The address of an image, in a field. With "In the Media Library", the image is downloaded and its attachment ID is also saved, in <key>_attachment_id.', 'sobre-api-content'),
			'file' => __('A document (PDF, Word, Excel…) downloaded to the Media Library: the field keeps its address on the site, for the link of a button, and its attachment ID in <key>_attachment_id. Downloaded again only when it changes (see the identifier), deleted with the post.', 'sobre-api-content'),
			'featured_image' => __('Downloaded to the Media Library and set as the featured image. Downloaded again only when the image changes (see Image identifier): the file is replaced under the same attachment ID, so the references to it stay valid, and its metadata and cache are updated. Deleted with the post.', 'sobre-api-content'),
			'publication_date' => __('The date of the post. A future date schedules the post.', 'sobre-api-content'),
			'taxonomy' => __('The terms of the post in a taxonomy of its post type: a text, a list of texts or a list of objects. They replace the terms of the post at each import.', 'sobre-api-content'),
			'parent' => __('The field gives the identifier of the parent item, in this route or another one: the post is placed under the post imported from it (page hierarchy). Solved after every route of the API is imported.', 'sobre-api-content'),
		];
		?>
		<div class="sobre-api-panel" id="<?php echo esc_attr($id); ?>">
			<table class="form-table" role="presentation">
				<tbody>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr($id . '-path'); ?>"><?php esc_html_e('Field of the item', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::path($id . '-path', $name . '[path]', $field['path'], $paths, __('Choose a field', 'sobre-api-content')); ?>
						<p class="description"><?php esc_html_e('The value of the API to import, read in each item. In a list (Airtable attachments), the first entry: fields.Logo.url; fields.Logo.1.url for the second one. Without a field, the line is not saved.', 'sobre-api-content'); ?></p>
						<?php self::lang_values($name . '[langs]', $field['langs'] ?? []); ?>
					</td>
				</tr>
				<?php self::lang_row($id . '-lang', 'field'); ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr($id . '-index'); ?>"><?php esc_html_e('Index in the list', 'sobre-api-content'); ?></label></th>
					<td>
						<input type="number" id="<?php echo esc_attr($id . '-index'); ?>" name="<?php echo esc_attr($name . '[index]'); ?>" value="<?php echo esc_attr(isset($field['index']) ? (string) $field['index'] : ''); ?>" class="small-text" min="0">
						<p class="description"><?php esc_html_e('If the field gives a list of values like ["value1", "value2"], the one to take: 0 for the first, 1 for the second… Leave empty for a field that is not a list, or to keep the whole list (joined with commas in a text, one term each in a taxonomy).', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr($id . '-type'); ?>"><?php esc_html_e('Type', 'sobre-api-content'); ?></label></th>
					<td class="sobre-api-type">
						<select id="<?php echo esc_attr($id . '-type'); ?>" name="<?php echo esc_attr($name . '[type]'); ?>">
							<?php foreach (Settings::type_groups() as $group => $types) : ?>
								<optgroup label="<?php echo esc_attr($group); ?>">
									<?php foreach ($types as $value => $label) : ?>
										<option value="<?php echo esc_attr($value); ?>" <?php selected($field['type'] ?: 'text', $value); ?>><?php echo esc_html($label); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<?php foreach ($descriptions as $value => $text) : ?>
							<p class="description sobre-api-opt sobre-api-desc-<?php echo esc_attr($value); ?>"><?php echo esc_html($text); ?></p>
						<?php endforeach; ?>
					</td>
				</tr>
				</tbody>
				<tbody>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr($id . '-label'); ?>"><?php esc_html_e('Label', 'sobre-api-content'); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr($id . '-label'); ?>" name="<?php echo esc_attr($name . '[label]'); ?>" value="<?php echo esc_attr($field['label'] ?? ''); ?>" class="regular-text" data-sobre-label-input>
						<p class="description"><?php esc_html_e('A readable name, to find the field in this list. For a post meta, also its description in the REST API.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-meta">
					<th scope="row"><label for="<?php echo esc_attr($id . '-key'); ?>"><?php esc_html_e('Field key', 'sobre-api-content'); ?></label></th>
					<td>
						<?php /* translators: %s: label of another field */ ?>
						<input type="text" id="<?php echo esc_attr($id . '-key'); ?>" name="<?php echo esc_attr($name . '[key]'); ?>" value="<?php echo esc_attr($field['key'] ?? ''); ?>" class="regular-text code" data-sobre-key data-used-text="<?php esc_attr_e('Already used in this route by the field "%s"', 'sobre-api-content'); ?>">
						<p class="description"><?php esc_html_e('The value is saved as a custom field (post meta) under this key, shown in the REST API: usable in block bindings and with get_post_meta(). Lowercase letters, digits, - and _. Empty: made from the label (Opening hours gives opening_hours).', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-native">
					<th scope="row"><?php esc_html_e('Field key', 'sobre-api-content'); ?></th>
					<td><p class="description"><?php esc_html_e('None: this type fills WordPress itself (the content, the excerpt, the terms, the featured image or the date of the post), not a custom field.', 'sobre-api-content'); ?></p></td>
				</tr>
				</tbody>
				<tbody class="sobre-api-options">
				<tr class="sobre-api-opt sobre-api-opt-image">
					<th scope="row"><?php esc_html_e('Media Library', 'sobre-api-content'); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr($name . '[library]'); ?>" value="1" <?php checked($field['library'] ?? true); ?>> <?php esc_html_e('In the Media Library', 'sobre-api-content'); ?></label>
						<p class="description"><?php esc_html_e('The image is downloaded to the site, so it stays visible when the addresses of the API expire (Airtable: after a few hours). It is downloaded again only when the image changes (see Image identifier), under the same attachment ID, and deleted with the post. Unticked: only the address given by the API is kept.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-fallback sobre-api-opt-identity">
					<th scope="row"><label for="<?php echo esc_attr($id . '-image-key'); ?>"><?php esc_html_e('Image identifier', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::path($id . '-image-key', $name . '[image_key]', $field['image_key'] ?? '', $paths, __('Automatic', 'sobre-api-content')); ?>
						<p class="description"><?php esc_html_e('A value that stays the same as long as the image is the same, even when its address changes (Airtable gives a new address every few hours): the image is downloaded again only when this value changes. Airtable: fields.Logo.id. Automatic: the id next to the address (Logo.id for Logo.url) when there is one, else the address without its parameters.', 'sobre-api-content'); ?></p>
						<?php self::lang_values($name . '[langs_image]', $field['langs_image'] ?? []); ?>
					</td>
				</tr>
				<?php self::lang_row($id . '-image-lang', 'image'); ?>
				<tr class="sobre-api-opt sobre-api-opt-fallback">
					<th scope="row"><?php esc_html_e('Fallback image', 'sobre-api-content'); ?></th>
					<td>
						<input type="hidden" id="<?php echo esc_attr($id . '-fallback'); ?>" name="<?php echo esc_attr($name . '[fallback]'); ?>" value="<?php echo esc_attr($fallback ? (string) $fallback : ''); ?>">
						<span class="sobre-api-media-preview" id="<?php echo esc_attr($id . '-preview'); ?>"><?php echo $fallback ? wp_kses_post(wp_get_attachment_image($fallback, [60, 60])) : ''; ?></span>
						<button type="button" class="button" data-sobre-media="<?php echo esc_attr($id . '-fallback'); ?>" data-preview="<?php echo esc_attr($id . '-preview'); ?>" data-title="<?php esc_attr_e('Fallback image', 'sobre-api-content'); ?>"><?php esc_html_e('Choose an image', 'sobre-api-content'); ?></button>
						<button type="button" class="button-link" data-sobre-media-clear="<?php echo esc_attr($id . '-fallback'); ?>" data-preview="<?php echo esc_attr($id . '-preview'); ?>"><?php esc_html_e('Remove the image', 'sobre-api-content'); ?></button>
						<p class="description"><?php esc_html_e('Used when the API sends no image for an item. Optional.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-date">
					<th scope="row"><label for="<?php echo esc_attr($id . '-format'); ?>"><?php esc_html_e('Date format', 'sobre-api-content'); ?></label></th>
					<td>
						<select id="<?php echo esc_attr($id . '-format'); ?>" name="<?php echo esc_attr($name . '[format]'); ?>">
							<?php foreach (Settings::DATE_FORMATS as $format) : ?>
								<option value="<?php echo esc_attr($format); ?>" <?php selected($field['format'] ?? 'auto', $format); ?>><?php echo esc_html($format === 'auto' ? __('Detected', 'sobre-api-content') : ($format === 'timestamp' ? __('Unix timestamp', 'sobre-api-content') : $format)); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('Detected: ISO 8601 (2026-12-15T10:30:00Z) and most usual formats, or a Unix timestamp in seconds or milliseconds. Choose a format only for dates like 15/12/2026, which could be read the other way round.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-parent">
					<th scope="row"><label for="<?php echo esc_attr($id . '-target'); ?>"><?php esc_html_e('Route of the parents', 'sobre-api-content'); ?></label></th>
					<td>
						<select id="<?php echo esc_attr($id . '-target'); ?>" name="<?php echo esc_attr($name . '[target]'); ?>">
							<?php foreach ($targets as $target => $target_name) : ?>
								<option value="<?php echo esc_attr($target); ?>" <?php selected($field['target'] ?? '', $target); ?>><?php echo esc_html($target_name); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('The route of this API that imports the parent items (often this one). The value of the field is compared with the Identifier of that route (id for Airtable): set it in the mapping of that route.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-taxonomy">
					<th scope="row"><label for="<?php echo esc_attr($id . '-taxonomy'); ?>"><?php esc_html_e('Taxonomy', 'sobre-api-content'); ?></label></th>
					<td>
						<select id="<?php echo esc_attr($id . '-taxonomy'); ?>" name="<?php echo esc_attr($name . '[taxonomy]'); ?>">
							<?php foreach ($taxonomies as $taxonomy) : ?>
								<option value="<?php echo esc_attr($taxonomy->name); ?>" <?php selected($field['taxonomy'] ?? '', $taxonomy->name); ?>><?php echo esc_html($taxonomy->labels->name); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html($taxonomies ? __('The taxonomies of the post type of the route.', 'sobre-api-content') : __('This post type has no taxonomy: register one in the theme or with a plugin.', 'sobre-api-content')); ?></p>
						<p><label><input type="checkbox" name="<?php echo esc_attr($name . '[create]'); ?>" value="1" <?php checked($field['create'] ?? true); ?>> <?php esc_html_e('Create missing terms', 'sobre-api-content'); ?></label></p>
						<p class="description"><?php esc_html_e('Unticked: only the terms that already exist are given to the post.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-taxonomy">
					<th scope="row"><label for="<?php echo esc_attr($id . '-object'); ?>"><?php esc_html_e('Key in each object', 'sobre-api-content'); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr($id . '-object'); ?>" name="<?php echo esc_attr($name . '[object_key]'); ?>" value="<?php echo esc_attr($field['object_key'] ?? ''); ?>" class="regular-text code" placeholder="name">
						<p class="description"><?php esc_html_e('When the API sends a list of objects, like [{"name": "Full time"}], the key of the term name in each object. Empty for a text or a list of texts.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-taxonomy">
					<th scope="row"><label for="<?php echo esc_attr($id . '-parent'); ?>"><?php esc_html_e('Field of the parent term', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::path($id . '-parent', $name . '[parent_path]', $field['parent_path'] ?? '', $paths, __('No parent', 'sobre-api-content')); ?>
						<p class="description"><?php esc_html_e('For a hierarchical taxonomy (like categories), when the API sends the parent in another field: Category "Fashion" and Sub-category "Leather goods". The terms of this line are placed under the term of that field (created if asked). The post gets them; map the parent field on its own line too if the post must also get the parent.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-opt sobre-api-opt-taxonomy">
					<th scope="row"><label for="<?php echo esc_attr($id . '-separator'); ?>"><?php esc_html_e('Parent and child separator', 'sobre-api-content'); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr($id . '-separator'); ?>" name="<?php echo esc_attr($name . '[separator]'); ?>" value="<?php echo esc_attr($field['separator'] ?? ''); ?>" class="small-text code" placeholder="&gt;">
						<p class="description"><?php esc_html_e('For a hierarchical taxonomy (like categories), when the API sends the parent and the child in one value, like "Clothes > Women": the sign between them. The post gets the deepest term, placed under its parent (created if asked). Empty: each value is one term. Leave it empty when the names contain the sign, like "Leather goods / Luggage".', 'sobre-api-content'); ?></p>
					</td>
				</tr>
			</tbody>
			</table>
			<p class="sobre-api-panel-group">
				<label for="<?php echo esc_attr($id . '-group'); ?>"><?php esc_html_e('Group', 'sobre-api-content'); ?></label>
				<select id="<?php echo esc_attr($id . '-group'); ?>" name="<?php echo esc_attr($name . '[group]'); ?>" data-sobre-group-select>
					<option value=""><?php esc_html_e('No group', 'sobre-api-content'); ?></option>
					<?php foreach ($groups as $group => $group_name) : ?>
						<option value="<?php echo esc_attr($group); ?>" <?php selected($field['group'] ?? '', $group); ?>><?php echo esc_html($group_name); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p><button type="button" class="button-link button-link-delete" data-sobre-remove-field="<?php echo esc_attr($id); ?>" data-confirm="<?php esc_attr_e('Remove this field? It is deleted when you save.', 'sobre-api-content'); ?>"><?php esc_html_e('Remove this field', 'sobre-api-content'); ?></button></p>
		</div>
		<?php
	}

	/** How to show the fields in the site. */
	private static function help(array $route): void {
		if (!array_filter(array_column($route['fields'], 'key'))) {
			return;
		}
		?>
		<h3><?php esc_html_e('Show the fields in the site', 'sobre-api-content'); ?></h3>
		<ol>
			<li><?php esc_html_e('In Appearance > Editor, open the template of this post type (single), or a Query Loop that lists it (cards).', 'sobre-api-content'); ?></li>
			<li><?php esc_html_e('Select a Paragraph, Heading, Image or Button block, then in its settings, Attributes panel, bind its text, image or link to one of the fields above: they are listed by their label.', 'sobre-api-content'); ?></li>
		</ol>
		<p class="description"><?php esc_html_e('The fields are native custom fields (post meta shown in the REST API): dates show in the date format of the site, HTML and Markdown fit in the block. For a long text, map it to the post content and use the Post Content block. In PHP: get_post_meta( $post_id, \'key\', true ).', 'sobre-api-content'); ?></p>
		<?php
	}

	public static function save(): void {
		Page::can();
		check_admin_referer(self::SAVE);
		$api_id = sanitize_key(wp_unslash($_POST['api'] ?? ''));
		$route_id = sanitize_key(wp_unslash($_POST['route'] ?? ''));
		$apis = Settings::apis();
		if (!isset($apis[$api_id]['routes'][$route_id])) {
			Page::back([], 'missing');
		}
		// The script sends the whole mapping in one field; without it, the inputs one by one
		$json = isset($_POST['mapping_json']) ? (string) wp_unslash($_POST['mapping_json']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded then cleaned field by field in sanitize_mapping()
		$input = $json !== '' ? Settings::from_pairs($json) : (array) wp_unslash($_POST['mapping'] ?? []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in sanitize_mapping()
		// The last input missing: the server cut the sending, saving it would lose the last fields
		if (!is_array($input) || empty($input['_end'])) {
			Page::back(['api' => $api_id, 'route' => $route_id], 'mapping-cut');
		}
		unset($input['_end']);
		[$route, $errors] = Settings::sanitize_mapping($input, $apis[$api_id]['routes'][$route_id], array_map(function ($r) {
			return $r['name'];
		}, $apis[$api_id]['routes']));
		$apis[$api_id]['routes'][$route_id] = $route;
		Settings::save($apis);
		if ($errors) {
			set_transient('sobre_api_content_mapping_' . get_current_user_id(), $errors, 10 * MINUTE_IN_SECONDS);
		}
		Page::back(['api' => $api_id, 'route' => $route_id], $errors ? 'mapping-errors' : 'mapping-saved');
	}
}
