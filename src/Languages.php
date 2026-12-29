<?php
/**
 * The only place that speaks to the multilingual plugin (Polylang): the rest of the plugin asks this class. Without
 * Polylang, every method answers as for a site in one language and nothing changes.
 *
 * A route says how its API gives the languages (setting "languages" of the route):
 * - one language: every item becomes a post in that language;
 * - columns: each item holds every language in its own columns ("Title - FR", "Title - EN"); the mapping is written
 *   for the source language, and each field says its column in every other language (an empty one: the same value in
 *   every language). The markers of the languages (" - FR", " - EN") only help to fill these columns.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Languages {

	public static function active(): bool {
		return function_exists('pll_languages_list') && function_exists('pll_set_post_language');
	}

	/** Languages of the site: slug => name, in the order of Polylang. */
	public static function all(): array {
		if (!self::active()) {
			return [];
		}
		$slugs = (array) pll_languages_list(['fields' => 'slug']);
		$names = (array) pll_languages_list(['fields' => 'name']);

		return array_combine($slugs, array_pad($names, count($slugs), '')) ?: [];
	}

	public static function default_language(): string {
		return self::active() && function_exists('pll_default_language') ? (string) pll_default_language() : '';
	}

	public static function translatable_post_type(string $post_type): bool {
		return self::active() && function_exists('pll_is_translated_post_type') && pll_is_translated_post_type($post_type);
	}

	public static function translatable_taxonomy(string $taxonomy): bool {
		return self::active() && function_exists('pll_is_translated_taxonomy') && pll_is_translated_taxonomy($taxonomy);
	}

	/** Address of the settings of Polylang where the post types and taxonomies are made translatable. */
	public static function settings_url(): string {
		return admin_url('admin.php?page=mlang_settings');
	}

	/**
	 * Languages a route imports: language => marker of its columns ('' for one language), the source first. Empty when
	 * Polylang is off or the post type is not translatable: the route imports as on a site in one language.
	 */
	public static function of_route(array $route): array {
		if (!self::translatable_post_type($route['post_type'] ?? '')) {
			return [];
		}
		$all = self::all();
		$settings = $route['languages'] ?? [];
		$source = isset($all[$settings['source'] ?? '']) ? $settings['source'] : self::default_language();
		if (($settings['mode'] ?? 'one') !== 'columns') {
			return [$source => ''];
		}
		$markers = (array) ($settings['markers'] ?? []);
		$languages = [$source => (string) ($markers[$source] ?? '')];
		foreach ($all as $slug => $name) {
			if ($slug !== $source && in_array($slug, (array) ($settings['import'] ?? []), true)) {
				$languages[$slug] = (string) ($markers[$slug] ?? '');
			}
		}

		return $languages;
	}

	/**
	 * How a route gives the languages, when Polylang translates its post type: one (every item in one language, case A
	 * with a route per language), columns (every language in each item), field (one item per language, its language read
	 * in a field). Empty without Polylang.
	 */
	public static function mode(array $route): string {
		if (!self::translatable_post_type($route['post_type'] ?? '')) {
			return '';
		}
		$mode = $route['languages']['mode'] ?? 'one';

		return in_array($mode, ['columns', 'field'], true) ? $mode : 'one';
	}

	/**
	 * The language of a value read in an item: its slug (fr), its locale (fr_FR, fr-FR) or its name (Français), whatever
	 * the case; else the language of its first two letters (fr-CA gives fr when the site has no fr-CA). '' when the site
	 * has no such language.
	 */
	public static function from_value($value): string {
		if (!is_scalar($value) || trim((string) $value) === '' || !self::active()) {
			return '';
		}
		$value = strtolower(str_replace('-', '_', trim((string) $value)));
		$slugs = (array) pll_languages_list(['fields' => 'slug']);
		$locales = (array) pll_languages_list(['fields' => 'locale']);
		$names = (array) pll_languages_list(['fields' => 'name']);
		foreach ($slugs as $i => $slug) {
			if ($value === strtolower($slug) || $value === strtolower((string) ($locales[$i] ?? '')) || $value === strtolower(remove_accents((string) ($names[$i] ?? ''))) || $value === strtolower((string) ($names[$i] ?? ''))) {
				return (string) $slug;
			}
		}
		foreach ($slugs as $i => $slug) {
			if (substr($value, 0, 2) === substr(strtolower((string) ($locales[$i] ?? $slug)), 0, 2)) {
				return (string) $slug;
			}
		}

		return '';
	}

	/** A path of the source language turned into the one of another language: its marker replaced, else unchanged. */
	public static function path(string $path, string $source_marker, string $marker): string {
		if ($path === '' || $source_marker === '' || $marker === '' || $source_marker === $marker) {
			return $path;
		}

		return str_replace($source_marker, $marker, $path);
	}

	/**
	 * The route as seen for one language: its title and fields read in the columns of that language. A field without a
	 * column in that language keeps the one of the mapping (same value). Null when the route has no title in that
	 * language: the language is not imported. The image identifier and the parent term follow the column through the
	 * markers when there are some.
	 */
	public static function localize(array $route, string $language, string $source_marker, string $marker, string $source = ''): ?array {
		$title = (string) ($route['title_langs'][$language] ?? '');
		if ($title === '') {
			return null;
		}
		$route['title_path'] = $title;
		foreach ($route['fields'] as $i => $field) {
			$path = (string) ($field['langs'][$language] ?? '');
			if ($path === '') {
				// Same value: for terms, the translations of the terms of the source language (Importer::translations())
				$route['fields'][$i]['source_language'] = $source;
				continue;
			}
			// The column of the source language stays known: the terms are the translations of its terms (Polylang)
			$route['fields'][$i]['source_path'] = $field['path'];
			$route['fields'][$i]['source_language'] = $source;
			$route['fields'][$i]['path'] = $path;
			$image = (string) ($field['langs_image'][$language] ?? '');
			if ($image !== '') {
				$route['fields'][$i]['image_key'] = $image;
			}
			foreach ($image !== '' ? ['parent_path'] : ['image_key', 'parent_path'] as $key) {
				if (!empty($field[$key])) {
					$route['fields'][$i][$key] = self::path((string) $field[$key], $source_marker, $marker);
				}
			}
		}

		return $route;
	}

	public static function set_post(int $post_id, string $language): void {
		if ($language !== '' && self::active() && (string) pll_get_post_language($post_id) !== $language) {
			pll_set_post_language($post_id, $language);
		}
	}

	/** Links the posts of one item as translations of each other: language => post ID. */
	public static function link_posts(array $posts): void {
		$posts = array_filter($posts);
		if (count($posts) < 2 || !function_exists('pll_save_post_translations')) {
			return;
		}
		// Already linked like this at the last import: nothing to write
		$current = function_exists('pll_get_post_translations') ? array_map('intval', (array) pll_get_post_translations((int) reset($posts))) : [];
		ksort($current);
		$wanted = array_map('intval', $posts);
		ksort($wanted);
		if ($current !== $wanted) {
			pll_save_post_translations($wanted);
		}
	}

	/** A term of a translatable taxonomy in one language, by its name (and parent), or 0. */
	public static function find_term(string $name, string $taxonomy, string $language, ?int $parent): int {
		$args = ['taxonomy' => $taxonomy, 'name' => $name, 'hide_empty' => false, 'fields' => 'ids', 'number' => 1, 'lang' => $language];
		if ($parent !== null) {
			$args['parent'] = $parent;
		}
		$ids = get_terms($args);

		return is_array($ids) && $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Creates a term in one language. Another language may already have a term of the same name: WordPress refuses two
	 * terms of the same name under the same parent, so the term gets a slug with its language (name-en).
	 */
	public static function create_term(string $name, string $taxonomy, string $language, int $parent) {
		$args = ['parent' => $parent];
		if ($language !== self::default_language()) {
			$args['slug'] = sanitize_title($name) . '-' . $language;
		}
		add_filter('wp_insert_term_duplicate_term_check', '__return_false');
		$term = wp_insert_term($name, $taxonomy, $args);
		remove_filter('wp_insert_term_duplicate_term_check', '__return_false');
		if (is_array($term) && function_exists('pll_set_term_language')) {
			pll_set_term_language((int) $term['term_id'], $language);
		}

		return $term;
	}

	/** The translation of a term in a language, or 0. */
	public static function term_translation(int $term_id, string $language): int {
		return function_exists('pll_get_term') ? (int) pll_get_term($term_id, $language) : 0;
	}

}
