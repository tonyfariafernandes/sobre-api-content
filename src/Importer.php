<?php
/**
 * Import of an API: every route, every item. A post is found again by the identifier field chosen in the mapping
 * (or its title), and rewritten only when the item or the mapping has changed. After a complete import, the posts of
 * the API that are no longer in its answers are deleted; never after an error or an empty answer.
 * One import at a time (lock of 30 minutes at most).
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Importer {

	const SOURCE = '_sobre_api_source';
	const ROUTE = '_sobre_api_route';
	const KEY = '_sobre_api_key';
	/** Key shared by the translations of an item (Polylang, one item per language): md5 of the API and of its value. */
	const TRANSLATION = '_sobre_api_translation';
	const HASH = '_sobre_api_hash';
	const LOCK = 'sobre_api_content_lock';

	/** Imports an API. Returns the summary (created, updated, unchanged, skipped, deleted, errors) or null when locked. */
	public static function import(string $api_id, string $trigger): ?array {
		$api = Settings::api($api_id);
		if (!$api) {
			return null;
		}
		if (get_transient(self::LOCK)) {
			$run = Log::start($trigger, $api_id);
			Log::step($run, 'warning', __('Another import is running: this one is skipped.', 'sobre-api-content'));
			Log::finish($run, 'skipped');

			return null;
		}
		set_transient(self::LOCK, ['api' => $api_id, 'time' => time()], 30 * MINUTE_IN_SECONDS);
		self::on_fatal();
		// A long import goes on even if the page or the cron request that started it is closed
		ignore_user_abort(true);
		if (function_exists('set_time_limit')) {
			@set_time_limit(15 * MINUTE_IN_SECONDS); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- long imports; may be disabled by the host
		}
		wp_raise_memory_limit('admin');

		$run = Log::start($trigger, $api_id);
		$summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'deleted' => 0, 'errors' => 0];
		$seen = [];
		$complete = true;
		$fetched = 0;
		// Linked resources asked once per import; parents set once every route is imported
		$cache = [];
		$calls = 0;
		$pending = [];
		// Polylang, one item per language: translation keys written, languages of the site not found
		$linked = false;
		$unknown = [];
		try {
			foreach ($api['routes'] ?? [] as $route_id => $route) {
				if (!self::route_ready($route, $run)) {
					$complete = false;
					$summary['errors']++;
					continue;
				}
				$items = Client::items($api_id, $api, $route, $run, $whole);
				if (is_wp_error($items)) {
					/* translators: 1: route name, 2: error message */
					Log::step($run, 'error', sprintf(__('Route "%1$s": %2$s', 'sobre-api-content'), $route['name'], $items->get_error_message()));
					$complete = false;
					$summary['errors']++;
					continue;
				}
				$complete = $whole && $complete;
				$fetched += count($items);
				/* translators: 1: route name, 2: number of items */
				Log::step($run, 'info', sprintf(__('Route "%1$s": %2$d items received.', 'sobre-api-content'), $route['name'], count($items)));
				$parents = array_values(array_filter($route['fields'], function ($field) {
					return $field['type'] === 'parent';
				}));
				$before = $calls;
				// Polylang: the languages of the route (the source first), each one read in its own columns; else one pass
				$mode = Languages::mode($route);
				$languages = $mode === 'field' ? [] : (Languages::of_route($route) ?: ['' => '']);
				$source = (string) array_key_first($languages);
				$routes = [];
				foreach ($languages as $language => $marker) {
					$routes[$language] = $language === $source ? $route : Languages::localize($route, (string) $language, $languages[$source], $marker, $source);
					if ($routes[$language] === null) {
						unset($routes[$language]);
						/* translators: 1: route name, 2: language */
						Log::step($run, 'warning', sprintf(__('Route "%1$s": no title column in %2$s in the mapping, this language is not imported.', 'sobre-api-content'), $route['name'], Languages::all()[$language] ?? $language));
					}
				}
				foreach ($items as $item) {
					if (is_array($item) && !empty($route['joins'])) {
						$item = Client::with_joins($item, $route, $api_id, $api, $run, $cache, $calls);
					}
					$posts = [];
					$item_routes = $routes;
					if ($mode === 'field') {
						// One item per language: its language is read in a field; an item in no language of the site is skipped
						$value = is_array($item) ? Client::value($item, (string) ($route['lang_path'] ?? '')) : null;
						$language = Languages::from_value($value);
						if ($language === '') {
							$summary['skipped']++;
							$shown = is_scalar($value) ? (string) $value : '';
							if (empty($unknown[$route_id][$shown])) {
								$unknown[$route_id][$shown] = true;
								/* translators: 1: route name, 2: value of the language field */
								Log::step($run, 'warning', sprintf(__('Route "%1$s": the language "%2$s" is not a language of the site (Polylang), its items are skipped.', 'sobre-api-content'), $route['name'], $shown));
							}
							continue;
						}
						$item_routes = [$language => $route];
						$source = $language;
					}
					foreach ($item_routes as $language => $localized) {
						// The source language keeps the key of a site in one language: the posts imported before stay the same
						$suffix = $language === $source ? '' : (string) $language;
						[$action, $post_id, $images] = is_array($item) ? self::item($item, $api_id, $route_id, $localized, $run, $suffix, (string) $language) : ['skipped', 0, true];
						// Unchanged items too: the parent may have been imported (or imported again) since
						foreach ($post_id ? $parents : [] as $field) {
							// The identifier of the parent is the same in every language; its post is the one of this language
							$pending[] = [$post_id, $field, Client::field($item, $field), $suffix];
						}
						$summary[$action === 'error' ? 'errors' : $action]++;
						// An image not downloaded is an error, but the post itself is there
						$summary['errors'] += $images ? 0 : 1;
						if ($post_id) {
							$seen[$post_id] = true;
							if ($language !== '') {
								Languages::set_post($post_id, (string) $language);
								$posts[$language] = $post_id;
								if ($mode !== 'columns') {
									$linked = self::translation_key($post_id, $item, $route, $api_id) || $linked;
								}
								// Unchanged post of another language: its terms follow the translations made in Polylang since
								if ($action === 'unchanged' && $suffix !== '') {
									self::translated_terms_of($post_id, $item, $localized, $run, (string) $language);
								}
							}
						}
					}
					Languages::link_posts($posts);
				}
				if ($calls > $before) {
					/* translators: 1: route name, 2: number of calls */
					Log::step($run, 'info', sprintf(__('Route "%1$s": %2$d linked resources read.', 'sobre-api-content'), $route['name'], min($calls, Client::MAX_JOIN_CALLS) - min($before, Client::MAX_JOIN_CALLS)));
				}
			}
			if ($complete && ($fetched > 0 || !self::count($api_id))) {
				$summary['deleted'] = self::delete($api_id, array_keys($seen));
			} elseif ($complete) {
				Log::step($run, 'warning', __('The API sent no item: the imported contents are kept.', 'sobre-api-content'));
			} else {
				Log::step($run, 'warning', __('Incomplete import: no content deleted.', 'sobre-api-content'));
			}
			// After the deletion: a post is never placed under a post that has just been deleted
			self::parents($pending, $run);
			if ($linked) {
				self::link_translations($api_id, $run);
			}
		} catch (\Throwable $e) {
			Log::step($run, 'error', $e->getMessage());
			$summary['errors']++;
		}
		$status = $summary['errors'] ? 'error' : 'success';
		Settings::set_status($api_id, ['result' => $status] + $summary);
		// The next automatic import comes one frequency after this one, manual or automatic
		Cron::schedule($api_id, $api, time());
		Log::finish($run, $status, $summary);
		delete_transient(self::LOCK);

		return $summary;
	}

	private static function route_ready(array $route, string $run): bool {
		$problem = '';
		if (empty($route['url'])) {
			$problem = __('no address.', 'sobre-api-content');
		} elseif (empty($route['post_type']) || !post_type_exists($route['post_type'])) {
			$problem = __('the post type does not exist.', 'sobre-api-content');
		} elseif (empty($route['title_path'])) {
			$problem = __('no field mapping (the title is needed).', 'sobre-api-content');
		}
		if ($problem) {
			/* translators: 1: route name, 2: problem */
			Log::step($run, 'error', sprintf(__('Route "%1$s" skipped: %2$s', 'sobre-api-content'), $route['name'] ?? '', $problem));
		}

		return $problem === '';
	}

	/** Creates or updates the post of an item. Returns [created|updated|unchanged|skipped|error, post ID, images all downloaded]. */
	private static function item(array $item, string $api_id, string $route_id, array $route, string $run, string $suffix = '', string $language = ''): array {
		$title = Client::value($item, $route['title_path']);
		$title = is_scalar($title) ? sanitize_text_field((string) $title) : '';
		if ($title === '') {
			return ['skipped', 0, true];
		}
		$identifier = $route['key_path'] ? Client::value($item, $route['key_path']) : null;
		$identifier = $identifier === null || $identifier === '' ? $title : (is_scalar($identifier) ? (string) $identifier : wp_json_encode($identifier));
		$key = self::key($route_id, $identifier, $suffix);
		$hash = self::hash($item, $title, $identifier, $route);
		$post_id = self::find($key);
		if ($post_id && get_post_meta($post_id, self::HASH, true) === $hash) {
			return ['unchanged', $post_id, true];
		}

		$data = ['post_title' => $title, 'post_type' => $route['post_type']];
		foreach ($route['fields'] as $field) {
			if ($field['type'] === 'publication_date') {
				$date = self::date(Client::field($item, $field), $field['format'] ?? 'auto');
				if ($date) {
					$data['post_date'] = $date;
					$data['post_date_gmt'] = get_gmt_from_date($date);
					$data['edit_date'] = true;
				}
			} elseif (in_array($field['type'], ['content_markdown', 'content_html', 'excerpt'], true)) {
				$text = self::text(Client::field($item, $field));
				if ($field['type'] === 'excerpt') {
					$data['post_excerpt'] = Markdown::text($text);
				} else {
					$data['post_content'] = $field['type'] === 'content_markdown' ? Markdown::html($text) : wp_kses_post($text);
				}
			}
		}
		$future = isset($data['post_date_gmt']) && strtotime($data['post_date_gmt'] . ' UTC') > time();
		if ($post_id) {
			$data['ID'] = $post_id;
			$status = get_post_status($post_id);
			// The status chosen by hand (draft, private) is kept; only the scheduling follows the date
			if ($future && $status === 'publish') {
				$data['post_status'] = 'future';
			} elseif (!$future && $status === 'future') {
				$data['post_status'] = 'publish';
			}
			$result = wp_update_post(wp_slash($data), true);
			$action = 'updated';
		} else {
			$data['post_status'] = $future ? 'future' : 'publish';
			$result = wp_insert_post(wp_slash($data), true);
			$action = 'created';
		}
		if (is_wp_error($result)) {
			/* translators: 1: title, 2: error message */
			Log::step($run, 'error', sprintf(__('"%1$s" not saved: %2$s', 'sobre-api-content'), $title, $result->get_error_message()));

			return ['error', $post_id, true];
		}
		$post_id = (int) $result;
		update_post_meta($post_id, self::SOURCE, $api_id);
		update_post_meta($post_id, self::ROUTE, $route_id);
		update_post_meta($post_id, self::KEY, $key);

		$terms = [];
		$complete = true;
		foreach ($route['fields'] as $field) {
			$value = Client::field($item, $field);
			switch ($field['type']) {
				case 'publication_date':
				case 'content_markdown':
				case 'content_html':
				case 'excerpt':
					break;
				case 'taxonomy':
					if (!empty($field['taxonomy']) && is_object_in_taxonomy($route['post_type'], $field['taxonomy'])) {
						$terms[$field['taxonomy']] = array_merge($terms[$field['taxonomy']] ?? [], self::terms($value, $field, $item, $run, $language));
					}
					break;
				case 'parent':
					// Set by parents() once every route of the API is imported
					break;
				case 'featured_image':
					$complete = Media::featured($post_id, $item, $field, $run) && $complete;
					break;
				case 'image':
					$complete = Media::field($post_id, $item, $field, $run) && $complete;
					break;
				case 'file':
					$complete = Media::document($post_id, $item, $field, $run) && $complete;
					break;
				default:
					self::meta($post_id, $field, $value);
			}
		}
		foreach ($terms as $taxonomy => $ids) {
			wp_set_object_terms($post_id, array_values(array_unique($ids)), $taxonomy);
		}
		// An image not downloaded: the item will be imported again next time
		if ($complete) {
			update_post_meta($post_id, self::HASH, $hash);
		} else {
			delete_post_meta($post_id, self::HASH);
		}

		return [$action, $post_id, $complete];
	}

	/**
	 * Fingerprint of what the import writes for an item: its mapped values (an image counts by its identity, not by
	 * its address, which may change at each request) and the mapping itself. The other fields of the API are ignored.
	 */
	private static function hash(array $item, string $title, string $identifier, array $route): string {
		// The group of a field only tidies the mapping screen: moving a field does not rewrite the posts
		// The columns of the other languages neither: editing them does not rewrite the posts of this language
		$values = [$title, $identifier, $route['post_type'], array_map(function ($field) {
			unset($field['group'], $field['langs'], $field['langs_image'], $field['source_language'], $field['source_path']);
			return $field;
		}, $route['fields'])];
		foreach ($route['fields'] as $field) {
			$images = in_array($field['type'], ['featured_image', 'file'], true) || ($field['type'] === 'image' && !empty($field['library']));
			$values[] = $images ? Media::identity($item, $field) : Client::field($item, $field);
			if (!empty($field['parent_path'])) {
				$values[] = Client::value($item, $field['parent_path']);
			}
		}

		return md5((string) wp_json_encode($values));
	}

	/**
	 * Parents of the imported posts: the identifier of the parent item is looked for among the posts of the target
	 * route (the same one or another), by the same key as the import (route and identifier), so the target route may
	 * come before or after. A parent that finds no post is reported in the history and tried again at the next import.
	 */
	private static function parents(array $pending, string $run): void {
		$posts = [];
		$missing = [];
		foreach ($pending as $entry) {
			[$post_id, $field, $reference] = $entry;
			$suffix = (string) ($entry[3] ?? '');
			if (is_array($reference) && Client::is_list($reference)) {
				$reference = $reference[0] ?? null;
			}
			if (is_array($reference)) {
				$reference = $reference['id'] ?? null;
			}
			$parent = 0;
			if (is_scalar($reference) && !is_bool($reference) && (string) $reference !== '') {
				$key = self::key($field['target'], (string) $reference, $suffix);
				$posts[$key] = $posts[$key] ?? self::find($key);
				if (!$posts[$key]) {
					$missing[$field['label']][(string) $reference] = true;
				} elseif ($posts[$key] !== $post_id) {
					$parent = $posts[$key];
				}
			}
			if ((int) wp_get_post_parent_id($post_id) !== $parent) {
				wp_update_post(['ID' => $post_id, 'post_parent' => $parent]);
			}
		}
		foreach ($missing as $label => $references) {
			$references = array_keys($references);
			/* translators: 1: label of the field, 2: number of references, 3: some of them */
			Log::step($run, 'warning', sprintf(__('Field "%1$s": %2$d references point to no imported item (%3$s). They are tried again at each import.', 'sobre-api-content'), $label, count($references), implode(', ', array_slice($references, 0, 5)) . (count($references) > 5 ? '…' : '')));
		}
	}

	/**
	 * A post of another language left unchanged: the terms of its translated taxonomies are given again when they differ,
	 * so that a translation made in Polylang after an import is used without waiting for the item to change.
	 */
	private static function translated_terms_of(int $post_id, array $item, array $route, string $run, string $language): void {
		$terms = [];
		foreach ($route['fields'] as $field) {
			if ($field['type'] === 'taxonomy' && !empty($field['taxonomy']) && !empty($field['source_language']) && Languages::translatable_taxonomy($field['taxonomy']) && is_object_in_taxonomy($route['post_type'], $field['taxonomy'])) {
				$terms[$field['taxonomy']] = array_merge($terms[$field['taxonomy']] ?? [], self::terms(Client::field($item, $field), $field, $item, $run, $language));
			}
		}
		foreach ($terms as $taxonomy => $ids) {
			$ids = array_values(array_unique($ids));
			$current = wp_get_object_terms($post_id, $taxonomy, ['fields' => 'ids', 'lang' => '']);
			sort($ids);
			sort($current);
			if (is_array($current) && array_map('intval', $current) !== $ids) {
				wp_set_object_terms($post_id, $ids, $taxonomy);
			}
		}
	}

	/** Key of an item: route and identifier, plus the language for the languages other than the source. */
	/** The translation key of a post (one item per language): written when the route has one. True when it has one. */
	private static function translation_key(int $post_id, array $item, array $route, string $api_id): bool {
		$value = ($route['translation_path'] ?? '') !== '' ? Client::value($item, $route['translation_path']) : null;
		if (!is_scalar($value) || trim((string) $value) === '') {
			delete_post_meta($post_id, self::TRANSLATION);

			return false;
		}
		$key = md5($api_id . '|' . trim((string) $value));
		if (get_post_meta($post_id, self::TRANSLATION, true) !== $key) {
			update_post_meta($post_id, self::TRANSLATION, $key);
		}

		return true;
	}

	/**
	 * Links as translations the posts of an API that share a translation key, whatever their route (case A: a route per
	 * language; case C: the language in a field). Two posts of the same language under one key: the first one is kept.
	 */
	private static function link_translations(string $api_id, string $run): void {
		$ids = self::query($api_id, ['posts_per_page' => -1, 'no_found_rows' => true, 'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => [['key' => self::TRANSLATION, 'compare' => 'EXISTS']]])->posts; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the posts of one API
		update_meta_cache('post', $ids);
		$groups = [];
		$twice = 0;
		foreach ($ids as $id) {
			$language = function_exists('pll_get_post_language') ? (string) pll_get_post_language($id) : '';
			$key = (string) get_post_meta($id, self::TRANSLATION, true);
			if ($language === '' || $key === '') {
				continue;
			}
			if (isset($groups[$key][$language])) {
				$twice++;
				continue;
			}
			$groups[$key][$language] = (int) $id;
		}
		foreach ($groups as $posts) {
			Languages::link_posts($posts);
		}
		if ($twice) {
			/* translators: %d: number of posts */
			Log::step($run, 'warning', sprintf(_n('%d post shares its translation key with another post of the same language: it is not linked.', '%d posts share their translation key with another post of the same language: they are not linked.', $twice, 'sobre-api-content'), $twice));
		}
	}

	public static function key(string $route_id, string $identifier, string $suffix = ''): string {
		return md5($route_id . '|' . $identifier . ($suffix !== '' ? '|' . $suffix : ''));
	}

	/** Post of an identifier, or 0. */
	private static function find(string $key): int {
		$ids = get_posts([
			'post_type' => array_values(get_post_types()),
			'post_status' => 'any',
			'meta_key' => self::KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- indexed key, one post
			'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			// Every language: Polylang would keep only the current one
			'lang' => '',
			'fields' => 'ids',
			'no_found_rows' => true,
		]);

		return $ids ? (int) $ids[0] : 0;
	}

	/** Saves a field as post meta, cleaned for its type. An empty value removes the meta. */
	private static function meta(int $post_id, array $field, $value): void {
		if ($value === null || $value === '' || $value === []) {
			delete_post_meta($post_id, $field['key']);

			return;
		}
		switch ($field['type']) {
			case 'html':
				$value = wp_kses_post(self::text($value));
				break;
			case 'markdown':
				$value = Markdown::html(self::text($value));
				break;
			case 'url':
				$value = esc_url_raw(self::text($value));
				break;
			case 'number':
				$value = is_numeric($value) ? $value + 0 : null;
				break;
			case 'json':
				$value = wp_json_encode($value);
				break;
			default:
				$value = sanitize_text_field(self::text($value));
		}
		if ($value === null || $value === '') {
			delete_post_meta($post_id, $field['key']);

			return;
		}
		update_post_meta($post_id, $field['key'], wp_slash($value));
	}

	/** Text of a value: a list of texts is joined with commas. */
	private static function text($value): string {
		if (is_array($value)) {
			return implode(', ', array_filter($value, 'is_scalar'));
		}

		return is_scalar($value) ? (string) $value : '';
	}

	/**
	 * IDs of the terms of a value: a text, a list of texts, or a list of objects with the given key. In a
	 * hierarchical taxonomy, the terms go under the term named by the parent field of the item (Category: Fashion,
	 * Sub-category: Leather goods), and a value split by the separator ("Fashion > Leather goods") goes level by level.
	 */
	private static function terms($value, array $field, array $item, string $run, string $language = ''): array {
		if ($language !== '' && ($field['source_language'] ?? '') !== '' && $field['source_language'] !== $language && Languages::translatable_taxonomy($field['taxonomy'])) {
			return self::translations($value, $field, $item, $run, $language);
		}
		$names = [];
		foreach (is_array($value) && Client::is_list($value) ? $value : [$value] as $entry) {
			if (is_array($entry) && !empty($field['object_key'])) {
				$entry = Client::value($entry, $field['object_key']);
			}
			if (is_scalar($entry) && trim((string) $entry) !== '') {
				$names[] = sanitize_text_field(trim((string) $entry));
			}
		}
		$hierarchical = is_taxonomy_hierarchical($field['taxonomy']);
		$separator = ($field['separator'] ?? '') !== '' && $hierarchical ? $field['separator'] : '';
		$top = $hierarchical ? self::parent_term($item, $field, $language) : 0;
		$placed = $separator !== '' || $top > 0;
		$ids = [];
		foreach ($names as $name) {
			// Each level under the previous one; the post gets the deepest term
			$parent = $top;
			$term = null;
			foreach ($separator !== '' ? array_filter(array_map('trim', explode($separator, $name)), 'strlen') : [$name] as $level) {
				$term = self::term($level, $field['taxonomy'], $placed ? $parent : null, !empty($field['create']), $language, (string) ($field['source_language'] ?? ''));
				if (!is_array($term)) {
					// Said once per run and term, so that a silent empty taxonomy is understood
					static $said = [];
					if (empty($said[$run . $field['taxonomy'] . $level])) {
						$said[$run . $field['taxonomy'] . $level] = true;
						/* translators: 1: term name, 2: taxonomy name */
						Log::step($run, 'warning', sprintf(__('The term "%1$s" does not exist in %2$s and is not created: tick "Create missing terms" on its line of the field mapping.', 'sobre-api-content'), $level, $field['taxonomy']));
					}
					$term = null;
					break;
				}
				$parent = (int) $term['term_id'];
			}
			if ($term) {
				$ids[] = (int) $term['term_id'];
			}
		}

		return $ids;
	}

	/** ID of the parent term named by the parent field of the item (found anywhere, else created at the top if asked), or 0. */
	private static function parent_term(array $item, array $field, string $language = ''): int {
		if (($field['parent_path'] ?? '') === '') {
			return 0;
		}
		$name = Client::value($item, $field['parent_path']);
		$name = is_array($name) ? reset($name) : $name;
		$name = is_scalar($name) ? sanitize_text_field(trim((string) $name)) : '';
		if ($name === '') {
			return 0;
		}
		$term = self::term($name, $field['taxonomy'], null, !empty($field['create']), $language);

		return is_array($term) ? (int) $term['term_id'] : 0;
	}

	/** Local date (Y-m-d H:i:s) of a value, or null. */
	private static function date($value, string $format): ?string {
		if (!is_scalar($value) || (string) $value === '') {
			return null;
		}
		$value = (string) $value;
		$timezone = wp_timezone();
		if ($format === 'timestamp' || ($format === 'auto' && ctype_digit($value) && strlen($value) >= 9)) {
			// Milliseconds (13 digits) are common in JavaScript APIs
			$timestamp = strlen($value) >= 13 ? (int) substr($value, 0, -3) : (int) $value;

			return wp_date('Y-m-d H:i:s', $timestamp, $timezone);
		}
		if ($format !== 'auto') {
			$date = \DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
		} else {
			try {
				$date = new \DateTimeImmutable($value, $timezone);
			} catch (\Exception $e) {
				$date = false;
			}
		}

		return $date ? $date->setTimezone($timezone)->format('Y-m-d H:i:s') : null;
	}

	/**
	 * A term by its name (under a parent if given), created if asked. In a taxonomy translated by Polylang, the term of
	 * the language of the post: two languages may have a term of the same name.
	 *
	 * @return array{term_id: int}|null
	 */
	private static function term(string $name, string $taxonomy, ?int $parent, bool $create, string $language): ?array {
		if ($language !== '' && Languages::translatable_taxonomy($taxonomy)) {
			$id = Languages::find_term($name, $taxonomy, $language, $parent);
			if (!$id && $create) {
				$term = Languages::create_term($name, $taxonomy, $language, (int) $parent);
				$id = is_array($term) ? (int) $term['term_id'] : 0;
			}

			return $id ? ['term_id' => $id] : null;
		}
		$term = term_exists($name, $taxonomy, $parent);
		if (!$term && $create) {
			$term = wp_insert_term($name, $taxonomy, ['parent' => (int) $parent]);
		}

		return is_array($term) ? ['term_id' => (int) $term['term_id']] : null;
	}

	/** Names of the terms in a value: a text, a list of texts, or a list of objects with the given key. */
	private static function names($value, array $field): array {
		$names = [];
		foreach (is_array($value) && Client::is_list($value) ? $value : [$value] as $entry) {
			if (is_array($entry) && !empty($field['object_key'])) {
				$entry = Client::value($entry, $field['object_key']);
			}
			if (is_scalar($entry) && trim((string) $entry) !== '') {
				$name = sanitize_text_field(trim((string) $entry));
				// "Clothes > Women": the deepest term
				if (($field['separator'] ?? '') !== '' && strpos($name, $field['separator']) !== false) {
					$levels = array_values(array_filter(array_map('trim', explode($field['separator'], $name)), 'strlen'));
					$name = (string) end($levels);
				}
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Terms of a post in another language than the one of the mapping, in a taxonomy translated by Polylang: Polylang is
	 * the reference. Each term of the source language gives its translation in this language, as set in Polylang. A
	 * term without translation is reported; the post then gets the term of its own column at the same place (found or
	 * created in this language, not linked), or nothing when the field has no column in this language.
	 */
	private static function translations($value, array $field, array $item, string $run, string $language): array {
		$source = (string) $field['source_language'];
		$sources = self::names(isset($field['source_path']) ? Client::value($item, $field['source_path']) : $value, $field);
		$own = isset($field['source_path']) ? self::names($value, $field) : [];
		$ids = [];
		foreach ($sources as $i => $name) {
			$original = Languages::find_term($name, $field['taxonomy'], $source, null);
			$translation = $original ? Languages::term_translation($original, $language) : 0;
			if ($translation) {
				$ids[] = $translation;
				continue;
			}
			static $said = [];
			if (empty($said[$run . $field['taxonomy'] . $name . $language])) {
				$said[$run . $field['taxonomy'] . $name . $language] = true;
				$taxonomy = get_taxonomy($field['taxonomy']);
				/* translators: 1: taxonomy, 2: term, 3: language */
				Log::step($run, 'warning', sprintf(__('%1$s: "%2$s" has no translation in %3$s in Polylang. Translate the term once in Polylang: the next imports use it.', 'sobre-api-content'), $taxonomy ? $taxonomy->labels->name : $field['taxonomy'], $name, Languages::all()[$language] ?? $language));
			}
			if (isset($own[$i])) {
				$term = self::term($own[$i], $field['taxonomy'], null, !empty($field['create']), $language);
				if ($term) {
					$ids[] = (int) $term['term_id'];
				}
			}
		}

		return $ids;
	}

	/** Query of the posts of an API. */
	private static function query(string $api_id, array $extra = []): \WP_Query {
		return new \WP_Query($extra + [
			'post_type' => array_values(get_post_types()),
			'post_status' => 'any',
			'meta_key' => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => $api_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'fields' => 'ids',
			'lang' => '',
		]);
	}

	public static function count(string $api_id): int {
		return (int) self::query($api_id, ['posts_per_page' => 1])->found_posts;
	}

	/** Deletes the posts of an API except the given ones (with their images). Returns the number deleted. */
	public static function delete(string $api_id, array $keep = []): int {
		$deleted = 0;
		foreach (self::query($api_id, ['posts_per_page' => -1, 'no_found_rows' => true])->posts as $post_id) {
			if (!in_array((int) $post_id, $keep, true) && wp_delete_post((int) $post_id, true)) {
				$deleted++;
			}
		}

		return $deleted;
	}

	/** A fatal error during an import: the history keeps what was done and the lock is released. */
	private static function on_fatal(): void {
		static $registered = false;
		if ($registered) {
			return;
		}
		$registered = true;
		register_shutdown_function(function () {
			$error = error_get_last();
			if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
				Log::finish_all($error['message']);
				delete_transient(self::LOCK);
			}
		});
	}
}
