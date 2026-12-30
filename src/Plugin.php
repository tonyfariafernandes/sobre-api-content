<?php
/**
 * Boot: the fields of the imported contents and the schedule run everywhere, the screens only in the admin.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Plugin {

	public static function boot(): void {
		// Regular plugins: WordPress loads the bundled translations itself (Domain Path header). Not for must-use plugins.
		if (strpos(wp_normalize_path(SOBRE_API_CONTENT_FILE), wp_normalize_path(WPMU_PLUGIN_DIR) . '/') === 0) {
			add_action('init', function () {
				load_textdomain('sobre-api-content', SOBRE_API_CONTENT_DIR . '/languages/sobre-api-content-' . determine_locale() . '.mo');
			}, 0);
		}

		new Cron();
		new Fields();
		new EmptyBlocks();
		new Media();
		new Webhook();
		new Health();

		new Admin\MetaBox();
		if (is_admin()) {
			new Admin\Page();
		}
	}
}
