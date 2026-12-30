<?php
/**
 * The connected APIs, in one option: each API has its authentication, its frequency and its routes; each route its
 * address, its parameters, its pagination, the post type it fills and its field mapping.
 * The import results live in a separate option, so that an import never rewrites the settings.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Settings {

	const OPTION = 'sobre_api_content_apis';
	const STATUS = 'sobre_api_content_status';

	/** Schedule name => seconds. The 20-minute and monthly schedules are added by the plugin, the others are native. */
	const FREQUENCIES = [
		'disabled' => 0,
		'sobre_api_content_20min' => 1200,
		'hourly' => 3600,
		'sobre_api_content_8h' => 28800,
		'twicedaily' => 43200,
		'daily' => 86400,
		'weekly' => 604800,
		'sobre_api_content_monthly' => 2592000,
	];

	/** Field types saved as post meta (usable in block bindings), then the ones that fill the post itself. */
	const META_TYPES = ['text', 'html', 'markdown', 'url', 'number', 'date', 'json', 'image', 'file'];
	const POST_TYPES = ['content_markdown', 'content_html', 'excerpt', 'featured_image', 'publication_date', 'taxonomy', 'parent'];
	/** Linked resources of a route: at most this many lines. */
	const MAX_JOINS = 5;

	const DATE_FORMATS = ['auto', 'timestamp', 'd/m/Y', 'd/m/Y H:i', 'Y-m-d', 'Y-m-d H:i:s'];

	public static function frequency_labels(): array {
		return [
			'disabled' => __('Disabled (manual import only)', 'sobre-api-content'),
			'sobre_api_content_20min' => __('Every 20 minutes', 'sobre-api-content'),
			'hourly' => __('Every hour', 'sobre-api-content'),
			'sobre_api_content_8h' => __('Three times a day', 'sobre-api-content'),
			'twicedaily' => __('Twice a day', 'sobre-api-content'),
			'daily' => __('Once a day', 'sobre-api-content'),
			'weekly' => __('Once a week', 'sobre-api-content'),
			'sobre_api_content_monthly' => __('Once a month', 'sobre-api-content'),
		];
	}

	/** Types in two groups: the ones that fill the post itself, and the custom fields. */
	public static function type_groups(): array {
		$labels = self::type_labels();
		$group = function (array $types) use ($labels) {
			return array_intersect_key($labels, array_flip($types));
		};

		return [
			__('Fills the post (native WordPress)', 'sobre-api-content') => $group(self::POST_TYPES),
			__('Custom field (for block bindings)', 'sobre-api-content') => $group(self::META_TYPES),
		];
	}

	public static function type_labels(): array {
		return [
			'text' => __('Text', 'sobre-api-content'),
			'html' => __('Text with HTML', 'sobre-api-content'),
			'markdown' => __('Markdown, converted to HTML', 'sobre-api-content'),
			'url' => __('Address (URL)', 'sobre-api-content'),
			'number' => __('Number', 'sobre-api-content'),
			'date' => __('Date', 'sobre-api-content'),
			'json' => __('JSON (kept as is)', 'sobre-api-content'),
			'image' => __('Image', 'sobre-api-content'),
			'file' => __('File (document)', 'sobre-api-content'),
			'content_markdown' => __('Post content, from Markdown', 'sobre-api-content'),
			'content_html' => __('Post content, from HTML', 'sobre-api-content'),
			'excerpt' => __('Post excerpt (plain text)', 'sobre-api-content'),
			'featured_image' => __('Featured image', 'sobre-api-content'),
			'publication_date' => __('Publication date', 'sobre-api-content'),
			'taxonomy' => __('Terms of a taxonomy', 'sobre-api-content'),
			'parent' => __('Parent post (item of a route)', 'sobre-api-content'),
		];
	}

	public static function apis(): array {
		$apis = get_option(self::OPTION, []);

		return is_array($apis) ? $apis : [];
	}

	public static function api(string $id): ?array {
		return self::apis()[$id] ?? null;
	}

	public static function route(string $api_id, string $route_id): ?array {
		return self::apis()[$api_id]['routes'][$route_id] ?? null;
	}

	public static function save(array $apis): void {
		update_option(self::OPTION, $apis);
		Cron::reschedule();
	}

	public static function new_id(): string {
		return strtolower(wp_generate_password(10, false));
	}

	/** Key of the secret address: 32 letters and digits, so it fits in any address. */
	public static function new_key(): string {
		return wp_generate_password(32, false);
	}

	public static function status(string $api_id): array {
		$status = get_option(self::STATUS, []);

		return is_array($status) && isset($status[$api_id]) && is_array($status[$api_id]) ? $status[$api_id] : [];
	}

	public static function set_status(string $api_id, array $result): void {
		$status = get_option(self::STATUS, []);
		$status = is_array($status) ? $status : [];
		$status[$api_id] = $result + ['time' => time()];
		update_option(self::STATUS, $status, false);
	}

	/** Seconds between two imports of an API, 0 when disabled. */
	public static function interval(array $api): int {
		return self::FREQUENCIES[$api['frequency'] ?? ''] ?? 0;
	}

	/** API from the connection form. Secrets left empty keep their saved value. */
	public static function sanitize_api(array $input, array $saved): array {
		$auth = in_array($input['auth'] ?? '', ['none', 'bearer', 'oauth'], true) ? $input['auth'] : 'bearer';
		$frequency = sanitize_key($input['frequency'] ?? '');
		$api = [
			'name' => sanitize_text_field($input['name'] ?? ''),
			'auth' => $auth,
			'token' => '',
			'client_id' => '',
			'client_secret' => '',
			'token_url' => '',
			'frequency' => isset(self::FREQUENCIES[$frequency]) ? $frequency : 'hourly',
			'routes' => $saved['routes'] ?? [],
			// Secret address that starts an import (Airtable automation, external cron): a key made once, kept
			'webhook' => !empty($input['webhook']),
			'webhook_key' => ($saved['webhook_key'] ?? '') !== '' ? $saved['webhook_key'] : self::new_key(),
		];
		if ($auth === 'bearer') {
			$token = trim(sanitize_text_field($input['token'] ?? ''));
			$api['token'] = $token !== '' ? $token : ($saved['token'] ?? '');
		}
		if ($auth === 'oauth') {
			$secret = trim(sanitize_text_field($input['client_secret'] ?? ''));
			$api['client_id'] = trim(sanitize_text_field($input['client_id'] ?? ''));
			$api['client_secret'] = $secret !== '' ? $secret : ($saved['client_secret'] ?? '');
			$api['token_url'] = esc_url_raw(trim($input['token_url'] ?? ''), ['https', 'http']);
		}

		return $api;
	}

	/** Route from the route form; its field mapping is kept. */
	public static function sanitize_route(array $input, array $saved): array {
		$pagination = (array) ($input['pagination'] ?? []);
		$type = in_array($pagination['type'] ?? '', ['none', 'page', 'token'], true) ? $pagination['type'] : 'none';
		$route = [
			'name' => sanitize_text_field($input['name'] ?? ''),
			'url' => esc_url_raw(trim($input['url'] ?? ''), ['https', 'http']),
			'post_type' => sanitize_key($input['post_type'] ?? ''),
			'hide_empty' => !empty($input['hide_empty']),
			'parameters' => [],
			'pagination' => [
				'type' => $type,
				'param' => sanitize_text_field($pagination['param'] ?? '') ?: ($type === 'token' ? 'offset' : 'page'),
				'start' => (int) ($pagination['start'] ?? 1),
				'max' => max(0, (int) ($pagination['max'] ?? 0)),
				'token_path' => self::path($pagination['token_path'] ?? '') ?: 'offset',
			],
			'items_path' => $saved['items_path'] ?? '',
			'key_path' => $saved['key_path'] ?? '',
			'title_path' => $saved['title_path'] ?? '',
			'lang_path' => $saved['lang_path'] ?? '',
			'translation_path' => $saved['translation_path'] ?? '',
			// The mapping is saved by its own form: kept as it is when the route is saved
			'fields' => $saved['fields'] ?? [],
			'groups' => $saved['groups'] ?? [],
			'title_langs' => $saved['title_langs'] ?? [],
			'joins' => [],
			// Shown only when Polylang is active: kept as saved when the form does not have it
			'languages' => isset($input['languages']) ? self::sanitize_languages((array) $input['languages'], $saved['languages'] ?? []) : ($saved['languages'] ?? []),
		];
		$names = [];
		foreach (array_slice((array) ($input['joins'] ?? []), 0, self::MAX_JOINS) as $join) {
			$name = sanitize_key($join['name'] ?? '');
			$path = self::path($join['path'] ?? '');
			$url = trim(sanitize_text_field($join['url'] ?? ''));
			if ($name === '' || $path === '' || isset($names[$name]) || !self::join_url_ok($url, $route['url'])) {
				continue;
			}
			$names[$name] = true;
			$route['joins'][] = ['name' => $name, 'path' => $path, 'url' => $url];
		}
		foreach ((array) ($input['parameters'] ?? []) as $parameter) {
			$key = sanitize_text_field($parameter['key'] ?? '');
			if ($key === '') {
				continue;
			}
			$route['parameters'][] = [
				'key' => $key,
				'value' => sanitize_text_field($parameter['value'] ?? ''),
				'description' => sanitize_text_field($parameter['description'] ?? ''),
				'enabled' => !empty($parameter['enabled']),
			];
		}

		return $route;
	}

	/** Markers of the columns of each language (" - FR", " - EN"), only for the languages of the site. */
	public static function sanitize_markers(array $input): array {
		$all = Languages::all();
		$markers = [];
		foreach ($input as $language => $marker) {
			if (isset($all[$language]) && is_scalar($marker)) {
				$markers[$language] = substr(sanitize_text_field((string) $marker), 0, 40);
			}
		}

		return $markers;
	}

	/**
	 * Languages of a route (Polylang): one language, or every language in columns of each item. Only the languages of
	 * the site are kept.
	 */
	public static function sanitize_languages(array $input, array $saved = []): array {
		$all = Languages::all();
		// The markers are set in the mapping, where they fill the columns: kept as saved when the input has none
		$markers = isset($input['markers']) ? self::sanitize_markers((array) $input['markers']) : (array) ($saved['markers'] ?? []);

		return [
			'mode' => in_array($input['mode'] ?? '', ['columns', 'field'], true) ? $input['mode'] : 'one',
			'source' => isset($all[$input['source'] ?? '']) ? $input['source'] : Languages::default_language(),
			'markers' => $markers,
			'import' => array_values(array_intersect(array_map('strval', (array) ($input['import'] ?? [])), array_keys($all))),
		];
	}

	/**
	 * The mapping form sent as one JSON field ([[name, value], ...]): a long mapping has more inputs than PHP accepts
	 * (max_input_vars, 1000 by default), and PHP drops the last ones without a word. The names (mapping[fields][3][path])
	 * are turned back into the same nested array as $_POST['mapping']; parse_str() is not used, it has the same limit.
	 */
	public static function from_pairs(string $json): ?array {
		$pairs = strlen($json) <= 4 * MB_IN_BYTES ? json_decode($json, true, 4) : null;
		if (!is_array($pairs)) {
			return null;
		}
		$out = [];
		foreach ($pairs as $pair) {
			if (!is_array($pair) || count($pair) !== 2 || !is_string($pair[0]) || !is_scalar($pair[1]) || !preg_match('/^mapping((?:\[[^\[\]]*\])+)$/', $pair[0], $m)) {
				continue;
			}
			preg_match_all('/\[([^\[\]]*)\]/', $m[1], $keys);
			if (count($keys[1]) > 4 || in_array('', $keys[1], true)) {
				continue;
			}
			$node = &$out;
			foreach ($keys[1] as $key) {
				if (!isset($node[$key]) || !is_array($node[$key])) {
					$node[$key] = [];
				}
				$node = &$node[$key];
			}
			$node = (string) $pair[1];
			unset($node);
		}

		return $out;
	}

	/**
	 * Address of a linked resource: an address with {id} once, on the same scheme and host (and port) as the route,
	 * so that the token of the API is never sent elsewhere.
	 */
	public static function join_url_ok(string $url, string $route_url): bool {
		if (substr_count($url, '{id}') !== 1) {
			return false;
		}
		$join = wp_parse_url(str_replace('{id}', 'id', $url));
		$route = wp_parse_url($route_url);
		if (!is_array($join) || !is_array($route) || !in_array($join['scheme'] ?? '', ['https', 'http'], true) || !isset($join['host'], $route['host'])) {
			return false;
		}

		return strtolower($join['scheme']) === strtolower($route['scheme'] ?? '') && strtolower($join['host']) === strtolower($route['host']) && ($join['port'] ?? null) === ($route['port'] ?? null)
			&& esc_url_raw(str_replace('{id}', 'id', $url), ['https', 'http']) !== '';
	}

	/**
	 * Field mapping from the mapping form. Returns the route and the list of errors. $targets: the routes of the API
	 * (id => name), the only ones a parent field can point to.
	 */
	public static function sanitize_mapping(array $input, array $route, array $targets = []): array {
		$errors = [];
		$route['items_path'] = self::path($input['items_path'] ?? '');
		$route['key_path'] = self::path($input['key_path'] ?? '');
		$route['title_path'] = self::path($input['title_path'] ?? '');
		// Polylang, one item per language: the field that gives its language, the field shared by its translations
		$route['lang_path'] = self::path($input['lang_path'] ?? '');
		$route['translation_path'] = self::path($input['translation_path'] ?? '');
		$route['fields'] = [];
		$keys = [];
		// Columns of the other languages (Polylang): language => path, only the ones filled. Polylang turned off for a
		// while: the columns are kept as they are (any language code), not lost at the next saving
		$languages = Languages::active() ? array_keys(Languages::all()) : null;
		$columns = function ($input) use ($languages) {
			$out = [];
			foreach ((array) $input as $language => $path) {
				$path = self::path(is_scalar($path) ? (string) $path : '');
				$language = (string) $language;
				if ($path !== '' && ($languages === null ? sanitize_key($language) === $language && $language !== '' : in_array($language, $languages, true))) {
					$out[$language] = $path;
				}
			}
			return $out;
		};
		$route['title_langs'] = $columns($input['title_langs'] ?? []);
		if (isset($input['markers'])) {
			$route['languages']['markers'] = self::sanitize_markers((array) $input['markers']);
		}
		// Groups of fields: only to tidy the mapping screen, never read by the import
		$route['groups'] = [];
		foreach (array_slice((array) ($input['groups'] ?? []), 0, 30, true) as $group => $name) {
			$group = sanitize_key((string) $group);
			if ($group !== '' && $group !== '__group__') {
				/* translators: %d: number of the group */
				$route['groups'][$group] = sanitize_text_field((string) $name) ?: sprintf(__('Group %d', 'sobre-api-content'), count($route['groups']) + 1);
			}
		}
		foreach ((array) ($input['fields'] ?? []) as $field) {
			$path = self::path($field['path'] ?? '');
			$type = sanitize_key($field['type'] ?? '');
			if ($path === '' || !in_array($type, array_merge(self::META_TYPES, self::POST_TYPES), true)) {
				continue;
			}
			$clean = ['path' => $path, 'type' => $type];
			if (isset($field['index']) && $field['index'] !== '') {
				$clean['index'] = absint($field['index']);
			}
			if (in_array($type, self::META_TYPES, true)) {
				$key = sanitize_key($field['key'] ?? '');
				if ($key === '') {
					// From the label ("Heures d'ouverture" gives heures_d_ouverture), else from the path
					$source = sanitize_text_field($field['label'] ?? '') !== '' ? $field['label'] : $path;
					$key = trim(sanitize_key(preg_replace('/[^A-Za-z0-9]+/', '_', remove_accents(sanitize_text_field($source)))), '_');
				}
				if (self::reserved_key($key)) {
					/* translators: %s: field key */
					$errors[] = sprintf(__('The field key "%s" is reserved by WordPress: that field was not saved.', 'sobre-api-content'), $key);
					continue;
				}
				$clean['key'] = $key;
			}
			$langs = $columns($field['langs'] ?? []);
			if ($langs) {
				$clean['langs'] = $langs;
			}
			$langs_image = $columns($field['langs_image'] ?? []);
			if ($langs_image) {
				$clean['langs_image'] = $langs_image;
			}
			$group = sanitize_key($field['group'] ?? '');
			if ($group !== '' && isset($route['groups'][$group])) {
				$clean['group'] = $group;
			}
			// Every field has a label, to find it in the list; it also describes the post meta in the REST API
			$clean['label'] = sanitize_text_field($field['label'] ?? '') ?: ($clean['key'] ?? '');
			if (in_array($type, ['image', 'featured_image'], true)) {
				$clean['fallback'] = absint($field['fallback'] ?? 0);
			}
			if (in_array($type, ['image', 'featured_image', 'file'], true)) {
				$clean['image_key'] = self::path($field['image_key'] ?? '');
			}
			if ($type === 'image') {
				$clean['library'] = !empty($field['library']);
			}
			if ($type === 'publication_date') {
				$clean['format'] = in_array($field['format'] ?? '', self::DATE_FORMATS, true) ? $field['format'] : 'auto';
			}
			if ($type === 'parent') {
				$target = sanitize_key($field['target'] ?? '');
				if (!isset($targets[$target])) {
					/* translators: %s: label or path of the field */
					$errors[] = sprintf(__('The field "%s" points to no route of this API: that field was not saved.', 'sobre-api-content'), $clean['label'] ?: $path);
					continue;
				}
				$clean['target'] = $target;
			}
			if ($type === 'taxonomy') {
				$clean['taxonomy'] = sanitize_key($field['taxonomy'] ?? '');
				$clean['create'] = !empty($field['create']);
				$clean['object_key'] = self::path($field['object_key'] ?? '');
				$clean['separator'] = trim(sanitize_text_field($field['separator'] ?? ''));
				$clean['parent_path'] = self::path($field['parent_path'] ?? '');
			}
			$route['fields'][] = $clean;
		}
		$route['fields'] = self::unique_keys($route['fields'], $errors);
		if ($route['title_path'] === '') {
			$errors[] = __('Choose the field of the title: without it, nothing can be imported.', 'sobre-api-content');
		}

		return [$route, $errors];
	}

	/** Dotted path in the JSON (records.0.fields.Name): letters, digits, spaces and a few signs, no markup. */
	public static function path($value): string {
		$value = trim(sanitize_text_field((string) $value), " .\t");

		return (string) preg_replace('/\.{2,}/', '.', $value);
	}

	/** Meta keys the plugin or WordPress uses itself. */
	/**
	 * The keys of a route made unique: a key used twice, or taken by the attachment ID of an Image or File field
	 * (<key>_attachment_id), gets the next free number (texte_cta_2) instead of losing the field. Each change is told.
	 */
	public static function unique_keys(array $fields, array &$errors): array {
		$taken = [];
		foreach ($fields as $field) {
			if (in_array($field['type'], ['image', 'file'], true) && !empty($field['key'])) {
				$taken[$field['key'] . '_attachment_id'] = $field['label'] ?? $field['key'];
			}
		}
		foreach ($fields as $i => $field) {
			$key = $field['key'] ?? '';
			if ($key === '') {
				continue;
			}
			if (isset($taken[$key])) {
				$base = $key;
				$n = 2;
				while (isset($taken[$base . '_' . $n])) {
					$n++;
				}
				$fields[$i]['key'] = $base . '_' . $n;
				/* translators: 1: label of the field, 2: its key, 3: its new key */
				$errors[] = sprintf(__('The field "%1$s": the key "%2$s" was already used in this route, it became "%3$s".', 'sobre-api-content'), $field['label'] ?? $key, $key, $fields[$i]['key']);
				$key = $fields[$i]['key'];
			}
			$taken[$key] = $field['label'] ?? $key;
		}

		return $fields;
	}

		private static function reserved_key(string $key): bool {
		return in_array($key, ['post_title', 'post_content', 'post_date'], true)
			|| strpos($key, '_sobre_api') === 0 || strpos($key, '_wp_') === 0 || strpos($key, '_edit_') === 0 || $key === '_thumbnail_id';
	}
}
