<?php
/**
 * Small box on the edit screen of an imported post: where it comes from and when it was imported, with a warning:
 * its imported fields are rewritten at the next import where the API sends a change.
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Importer;
use Sobre\ApiContent\Settings;

defined('ABSPATH') || exit;

final class MetaBox {

	/** Id of the field in the editor and in the REST API of the posts. */
	const FIELD = 'sobre_api_source';
	/** Content of the popover of the field (administrators only), in the REST API of the posts. */
	const LINKS = 'sobre_api_panel';
	/** Script module of the field: its popover (Edit), the only part of a field that is JavaScript. */
	const MODULE = 'sobre-api-content/entity-fields';

	public function __construct() {
		// WordPress 7.2+: a read-only field of the post summary, declared in PHP (Entity Fields API); before, a meta box
		if (function_exists('wp_register_entity_fields')) {
			add_action('init', function () {
				wp_register_script_module(self::MODULE, plugins_url('assets/entity-fields.js', SOBRE_API_CONTENT_FILE), [], SOBRE_API_CONTENT_VERSION);
			});
			add_action('wp_entity_fields_api_init', [self::class, 'register_field']);
			add_action('rest_api_init', [self::class, 'register_rest']);
			foreach (self::post_types() as $post_type) {
				add_filter('get_entity_view_config_posttype_' . strtolower($post_type), [self::class, 'form']);
			}

			return;
		}
		if (is_admin()) {
			add_action('add_meta_boxes', [$this, 'add'], 10, 2);
		}
	}

	/** Post types that a route imports into. */
	private static function post_types(): array {
		$types = [];
		foreach (Settings::apis() as $api) {
			foreach ($api['routes'] ?? [] as $route) {
				if (!empty($route['post_type'])) {
					$types[$route['post_type']] = true;
				}
			}
		}

		return array_keys($types);
	}

	public static function register_field(): void {
		foreach (self::post_types() as $post_type) {
			wp_register_entity_fields('sobre-api-content', 'postType', $post_type, [[
				'id' => self::FIELD,
				'type' => 'text',
				'label' => __('Sobre API', 'sobre-api-content'),
				'description' => __('The title and the imported fields are rewritten when the API sends a change. Your status (draft, private) is kept.', 'sobre-api-content'),
				// The popover gives the links to the screens of the plugin: for the administrators only
				'readOnly' => !current_user_can('manage_options'),
				'enableSorting' => false,
				'filterBy' => false,
			]], self::MODULE);
		}
	}

	/** The value of the field: the route of an imported post, nothing for a post written by hand. */
	public static function register_rest(): void {
		foreach (self::post_types() as $post_type) {
			register_rest_field($post_type, self::FIELD, [
				'get_callback' => function (array $post) {
					return self::source((int) $post['id']);
				},
				'schema' => ['type' => 'string', 'context' => ['edit'], 'readonly' => true],
			]);
			register_rest_field($post_type, self::LINKS, [
				'get_callback' => function (array $post) {
					return self::panel((int) $post['id']);
				},
				'schema' => ['type' => ['object', 'null'], 'context' => ['edit'], 'readonly' => true],
			]);
		}
	}

	/**
	 * The field shown in the summary of the post, after the other ones (merged, so core and other plugins keep theirs),
	 * as a panel: a pencil on hover opens the native popover, like Slug and Template.
	 */
	public static function form($data) {
		if (is_object($data) && method_exists($data, 'merge')) {
			$data->merge(['form' => ['fields' => [['id' => self::FIELD, 'layout' => ['type' => 'panel']]]]], 1);
		}

		return $data;
	}

	/**
	 * The popover of an imported post, for the administrators: where its fields come from, and the links to the imports
	 * of the API and to the mapping of its route, each with a label above it. Null otherwise.
	 */
	public static function panel(int $post_id): ?array {
		$api_id = (string) get_post_meta($post_id, Importer::SOURCE, true);
		$route_id = (string) get_post_meta($post_id, Importer::ROUTE, true);
		$api = Settings::api($api_id);
		$route = $api ? Settings::route($api_id, $route_id) : null;
		if (!current_user_can('manage_options') || !get_post_meta($post_id, Importer::KEY, true) || !$route) {
			return null;
		}

		return [
			/* translators: 1: route name, 2: API name */
			'description' => sprintf(__('The custom fields bound to the blocks of the template come from the route "%1$s" of the API "%2$s". Changed here, they are replaced at the next import where the API sends a change.', 'sobre-api-content'), $route['name'], $api['name']),
			'links' => [
				['label' => __('Imports', 'sobre-api-content'), 'text' => __('See the imports', 'sobre-api-content'), 'url' => Page::url(['tab' => 'imports'])],
				['label' => __('Field mapping', 'sobre-api-content'), 'text' => __('Edit the field mapping', 'sobre-api-content'), 'url' => Page::url(['tab' => 'mapping', 'api' => $api_id, 'route' => $route_id])],
			],
		];
	}

	public static function source(int $post_id): string {
		if (!get_post_meta($post_id, Importer::KEY, true)) {
			return '';
		}
		$api_id = (string) get_post_meta($post_id, Importer::SOURCE, true);
		$route = Settings::api($api_id) ? Settings::route($api_id, (string) get_post_meta($post_id, Importer::ROUTE, true)) : null;

		return $route ? (string) $route['name'] : __('Deleted', 'sobre-api-content');
	}

	public function add(string $post_type, $post): void {
		if ($post instanceof \WP_Post && get_post_meta($post->ID, Importer::KEY, true)) {
			add_meta_box('sobre-api-content', __('Imported from an API', 'sobre-api-content'), [$this, 'render'], $post_type, 'side');
		}
	}

	public function render(\WP_Post $post): void {
		$api_id = (string) get_post_meta($post->ID, Importer::SOURCE, true);
		$api = Settings::api($api_id);
		$route = Settings::route($api_id, (string) get_post_meta($post->ID, Importer::ROUTE, true));
		?>
		<p>
			<?php if ($api) : ?>
				<strong><?php echo esc_html($api['name']); ?></strong><?php echo $route ? esc_html(' / ' . $route['name']) : ''; ?>
			<?php else : ?>
				<?php esc_html_e('The API of this content has been deleted.', 'sobre-api-content'); ?>
			<?php endif; ?>
		</p>
		<p class="description"><?php esc_html_e('The title and the imported fields are rewritten when the API sends a change. Your status (draft, private) is kept.', 'sobre-api-content'); ?></p>
		<?php
	}
}
