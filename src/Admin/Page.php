<?php
/**
 * Tools > Sobre API Content, in three native tabs: Connections (the APIs, their routes and field mappings), Imports
 * (state of each API and manual actions), History. Every action is a form sent to admin-post.php, checked by a nonce
 * and the manage_options capability. A small stylesheet and script on this page only (lines added with a button).
 */

namespace Sobre\ApiContent\Admin;

defined('ABSPATH') || exit;

final class Page {

	const SLUG = 'sobre-api-content';

	public function __construct() {
		add_action('admin_menu', [$this, 'menu']);
		add_action('admin_enqueue_scripts', [$this, 'assets']);
		add_filter('plugin_action_links_' . plugin_basename(SOBRE_API_CONTENT_FILE), [$this, 'action_link']);
		Connections::hooks();
		Mapping::hooks();
		Imports::hooks();
		History::hooks();
	}

	public function menu(): void {
		add_management_page(__('Sobre API Content', 'sobre-api-content'), __('Sobre API Content', 'sobre-api-content'), 'manage_options', self::SLUG, [$this, 'render']);
	}

	/** A small stylesheet and script, on this page only. */
	public function assets(string $hook): void {
		if ($hook !== 'tools_page_' . self::SLUG) {
			return;
		}
		$url = plugins_url('assets/', SOBRE_API_CONTENT_FILE);
		wp_enqueue_style('sobre-api-content', $url . 'admin.css', [], SOBRE_API_CONTENT_VERSION);
		wp_enqueue_script('sobre-api-content', $url . 'admin.js', [], SOBRE_API_CONTENT_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
		// The Media Library, for the fallback images of the field mapping
		if (!empty($_GET['route'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only
			wp_enqueue_media();
		}
	}

	public function action_link(array $links): array {
		array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(self::url()), esc_html__('Settings', 'sobre-api-content')));

		return $links;
	}

	/** Address of the page, a tab or a screen. */
	public static function url(array $args = []): string {
		return add_query_arg(array_map('rawurlencode', $args), admin_url('tools.php?page=' . self::SLUG));
	}

	/** Back to a screen of the page with a message (key of messages()). */
	public static function back(array $args, string $message = ''): void {
		if ($message !== '') {
			$args['sobre-api-message'] = $message;
		}
		wp_safe_redirect(self::url($args));
		exit;
	}

	/** First check of every action, before its nonce. */
	public static function can(): void {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You are not allowed to do this.', 'sobre-api-content'), 403);
		}
	}

	/** Hidden fields of an action form. */
	public static function form_fields(string $action, array $hidden = []): void {
		printf('<input type="hidden" name="action" value="%s">', esc_attr($action));
		foreach ($hidden as $name => $value) {
			printf('<input type="hidden" name="%s" value="%s">', esc_attr($name), esc_attr($value));
		}
		wp_nonce_field($action);
	}

	private function tabs(): array {
		return [
			'connections' => __('Connections', 'sobre-api-content'),
			'imports' => __('Imports', 'sobre-api-content'),
			'history' => __('History', 'sobre-api-content'),
		];
	}

	public function render(): void {
		if (!current_user_can('manage_options')) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- navigation only
		$tabs = $this->tabs();
		$tab = sanitize_key(wp_unslash($_GET['tab'] ?? 'connections'));
		$tab = isset($tabs[$tab]) ? $tab : 'connections';
		$message = sanitize_key(wp_unslash($_GET['sobre-api-message'] ?? ''));
		// phpcs:enable
		?>
		<div class="wrap">
			<h1><?php esc_html_e('Sobre API Content', 'sobre-api-content'); ?></h1>
			<p class="description">
				<?php
				/* translators: %s: link to the author's site */
				printf(esc_html__('Imports the contents of REST APIs into WordPress posts, on a schedule, by %s.', 'sobre-api-content'), '<a href="https://adoptunsite.fr/" target="_blank" rel="noopener">Adopt\'un site</a>');
				?>
			</p>
			<?php $this->message($message); ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Sections', 'sobre-api-content'); ?>">
				<?php foreach ($tabs as $key => $label) : ?>
					<a href="<?php echo esc_url(self::url(['tab' => $key])); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ($tab === 'imports') {
				Imports::render();
			} elseif ($tab === 'history') {
				History::render();
			} else {
				Connections::render();
			}
			?>
		</div>
		<?php
	}

	private function message(string $key): void {
		$messages = [
			'api-saved' => ['success', __('API saved.', 'sobre-api-content')],
			'token-url' => ['error', __('API saved, but not its token: an address was pasted instead of the key. The addresses go in the routes.', 'sobre-api-content')],
			'api-deleted' => ['success', __('API deleted. Its imported contents are kept: delete them first from the Imports tab if needed.', 'sobre-api-content')],
			'mapping-saved' => ['success', __('Field mapping saved. The contents will be updated at the next import.', 'sobre-api-content')],
			'mapping-cut' => ['error', __('Nothing was saved: the server cut the sending of this long mapping (PHP max_input_vars). Turn JavaScript on, or raise max_input_vars on the server.', 'sobre-api-content')],
			'mapping-errors' => ['warning', __('Field mapping saved, with problems: see below.', 'sobre-api-content')],
			'queued' => ['info', __('Import started in the background: you can leave this page. Its result shows below when it is finished, and in the History tab.', 'sobre-api-content')],
			'imported' => ['success', __('Import finished: see the result below and the details in the History tab.', 'sobre-api-content')],
			'locked' => ['warning', __('Another import is running: try again in a few minutes.', 'sobre-api-content')],
			'deleted' => ['success', __('Imported contents deleted.', 'sobre-api-content')],
			'cleared' => ['success', __('History cleared.', 'sobre-api-content')],
			'join-refused' => ['warning', __('API saved, without some linked resources: each line needs a name, the field of the identifier and an address with {id}, on the same host as the route (the token of the API is never sent to another site).', 'sobre-api-content')],
			'missing' => ['error', __('This API or route no longer exists.', 'sobre-api-content')],
		];
		if (isset($messages[$key])) {
			printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($messages[$key][0]), esc_html($messages[$key][1]));
		}
	}
}
