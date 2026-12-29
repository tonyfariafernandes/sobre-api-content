<?php
/**
 * Fields of the imported posts: registered as post meta of their post type, with a label and shown in the REST API.
 * So they are native custom fields: chosen in the editor with the native "Post meta" source of block bindings
 * (Attributes panel of a Paragraph, Heading, Image or Button block, in a template or a Query Loop), listed in the
 * Custom fields panel, read with get_post_meta().
 * Through block bindings, dates show in the date format of the site, and HTML or Markdown fields fit in the bound
 * block (paragraphs and headings become line breaks and bold text, list items become lines).
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Fields {

	public function __construct() {
		add_action('init', [self::class, 'register'], 20);
		add_filter('block_bindings_source_value', [self::class, 'value'], 10, 5);
	}

	/** Meta fields of the mappings: post type => key => field. */
	public static function all(): array {
		$all = [];
		foreach (Settings::apis() as $api) {
			foreach ($api['routes'] ?? [] as $route) {
				foreach ($route['fields'] ?? [] as $field) {
					if (!empty($field['key']) && !empty($route['post_type'])) {
						$all[$route['post_type']][$field['key']] = $field;
					}
				}
			}
		}

		return $all;
	}

	public static function register(): void {
		$auth = function () {
			return current_user_can('edit_posts');
		};
		foreach (self::all() as $post_type => $fields) {
			if (!post_type_exists($post_type)) {
				continue;
			}
			$registered = get_registered_meta_keys('post', $post_type);
			foreach ($fields as $key => $field) {
				if (isset($registered[$key])) {
					continue;
				}
				$label = ($field['label'] ?? '') !== '' ? $field['label'] : $key;
				register_post_meta($post_type, $key, [
					'type' => $field['type'] === 'number' ? 'number' : 'string',
					'label' => $label,
					'description' => $label,
					'single' => true,
					'show_in_rest' => true,
					'auth_callback' => $auth,
				]);
				if (in_array($field['type'], ['image', 'file'], true)) {
					register_post_meta($post_type, $key . '_attachment_id', [
						/* translators: %s: label of an image field */
						'label' => sprintf(__('%s (attachment ID)', 'sobre-api-content'), $label),
						'type' => 'integer',
						'single' => true,
						'show_in_rest' => true,
						'auth_callback' => $auth,
					]);
				}
			}
		}
	}

	/** Value of a field for a block bound with the native core/post-meta source. */
	public static function value($value, string $source, array $args, $block, string $attribute) {
		if ($source !== 'core/post-meta' || !is_string($value) || $value === '') {
			return $value;
		}
		$post_type = get_post_type((int) ($block->context['postId'] ?? 0));
		$field = self::all()[$post_type][$args['key'] ?? ''] ?? null;
		if (!$field) {
			return $value;
		}
		if ($field['type'] === 'date') {
			$time = strtotime($value);

			return $time ? date_i18n(get_option('date_format'), $time) : $value;
		}
		if (in_array($field['type'], ['html', 'markdown'], true)) {
			return self::inline($value);
		}

		return $value;
	}

	/** HTML that fits inside a paragraph: blocks become line breaks, headings bold text, list items lines. */
	public static function inline(string $html): string {
		$html = preg_replace('#>\s*\n\s*<#', '><', trim($html));
		$html = preg_replace('#<h[1-6][^>]*>(.*?)</h[1-6]>#s', '<strong>$1</strong><br>', $html);
		$html = preg_replace('#<li[^>]*>(.*?)</li>#s', '- $1<br>', $html);
		$html = preg_replace(['#</(ul|ol)>#', '#<(ul|ol)[^>]*>#', '#</p>#', '#<p[^>]*>#'], ['<br>', '', '<br><br>', ''], $html);
		$html = preg_replace('#(<br>){3,}#', '<br><br>', $html);

		return (string) preg_replace('#(<br>)+$#', '', $html);
	}
}
