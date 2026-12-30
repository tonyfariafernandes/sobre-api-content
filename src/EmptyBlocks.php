<?php
/**
 * Empty fields: a block bound to a field of the imported posts (native "Post meta" source) that is empty on the post
 * shown is not rendered at all, like a block hidden with the Hide option of the editor: nothing in the page, not a
 * CSS rule. A container left empty by it (group, columns, buttons, details, cover…) goes too. A container that held
 * no bound block is kept as it is (spacer, decoration). On for each route, turned off in the settings of the route.
 * The HTML is read with the HTML API of WordPress.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class EmptyBlocks {

	/** Attributes that make the block: when one of them is bound to an empty field, the block has nothing to show. */
	const MAIN = ['content', 'text', 'url'];

	/** Blocks that only hold other blocks. */
	const CONTAINERS = ['core/group', 'core/columns', 'core/column', 'core/buttons', 'core/details', 'core/cover', 'core/media-text'];

	/** Tags that show something without text. */
	const MEDIA = ['IMG', 'PICTURE', 'VIDEO', 'AUDIO', 'IFRAME', 'SVG', 'OBJECT', 'EMBED', 'CANVAS', 'INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'];

	/** @var array|null post type => [field key => true], for the routes that hide empty fields */
	private static $keys = null;

	public function __construct() {
		add_filter('render_block', [self::class, 'render'], 20, 3);
	}

	/** Field keys of the post type whose route hides empty fields. */
	public static function keys(string $post_type): array {
		if (self::$keys === null) {
			self::$keys = [];
			foreach (Settings::apis() as $api) {
				foreach ($api['routes'] ?? [] as $route) {
					if (empty($route['post_type']) || !($route['hide_empty'] ?? true)) {
						continue;
					}
					foreach ($route['fields'] ?? [] as $field) {
						if (!empty($field['key'])) {
							self::$keys[$route['post_type']][$field['key']] = true;
						}
					}
				}
			}
		}

		return self::$keys[$post_type] ?? [];
	}

	public static function flush(): void {
		self::$keys = null;
	}

	public static function render($html, $block, $instance = null) {
		if (!is_string($html) || !is_array($block) || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
			return $html;
		}
		// The post of the block, else the current post (a group does not ask for the post in its context; a Query Loop sets
		// each of its posts as the current one)
		$post_id = (int) ($instance instanceof \WP_Block ? ($instance->context['postId'] ?? 0) : 0) ?: (int) get_the_ID();
		$keys = $post_id ? self::keys((string) get_post_type($post_id)) : [];
		if (!$keys) {
			return $html;
		}

		foreach (self::bindings($block, $keys) as $attribute => $key) {
			if (in_array($attribute, self::MAIN, true) && trim((string) get_post_meta($post_id, $key, true)) === '') {
				return '';
			}
		}

		if (in_array($block['blockName'] ?? '', self::CONTAINERS, true) && self::holds_binding($block, $keys) && self::is_empty($html, $block['blockName'] === 'core/details')) {
			return '';
		}

		return $html;
	}

	/** Attributes of the block bound to a field of $keys: attribute => field key. */
	private static function bindings(array $block, array $keys): array {
		$bound = [];
		foreach ((array) ($block['attrs']['metadata']['bindings'] ?? []) as $attribute => $binding) {
			$key = $binding['args']['key'] ?? '';
			if (is_array($binding) && ($binding['source'] ?? '') === 'core/post-meta' && is_string($key) && isset($keys[$key])) {
				$bound[$attribute] = $key;
			}
		}

		return $bound;
	}

	/** The block or one of its inner blocks is bound to a field of $keys. */
	private static function holds_binding(array $block, array $keys): bool {
		foreach ($block['innerBlocks'] ?? [] as $inner) {
			if (self::bindings($inner, $keys) || self::holds_binding($inner, $keys)) {
				return true;
			}
		}

		return false;
	}

	/** No text and no media in $html; the summary of a details block does not count (it is only its label). */
	public static function is_empty(string $html, bool $skip_summary = false): bool {
		$processor = new \WP_HTML_Tag_Processor($html);
		$in_summary = false;
		while ($processor->next_token()) {
			$token = $processor->get_token_name();
			if ($token === 'SUMMARY') {
				$in_summary = $skip_summary && !$processor->is_tag_closer();
				continue;
			}
			if ($in_summary) {
				continue;
			}
			if ($token === '#text') {
				if (trim(str_replace("\u{00A0}", ' ', $processor->get_modifiable_text())) !== '') {
					return false;
				}
				continue;
			}
			if ($processor->get_token_type() !== '#tag' || $processor->is_tag_closer()) {
				continue;
			}
			if (in_array($token, self::MEDIA, true)) {
				return false;
			}
			$style = $processor->get_attribute('style');
			if (is_string($style) && stripos($style, 'background-image') !== false) {
				return false;
			}
		}

		return true;
	}
}
