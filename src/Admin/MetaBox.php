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

	public function __construct() {
		add_action('add_meta_boxes', [$this, 'add'], 10, 2);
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
