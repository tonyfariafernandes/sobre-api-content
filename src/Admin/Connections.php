<?php
/**
 * Connections tab: the list of APIs, then one page per API with its authentication, its frequency and all its
 * routes (one folding block each: address, parameters, pagination, post type), saved together. Lines are added
 * with buttons. Secrets are never shown again: a field left empty keeps them.
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Client;
use Sobre\ApiContent\Settings;
use Sobre\ApiContent\Webhook;

defined('ABSPATH') || exit;

final class Connections {

	const SAVE = 'sobre_api_content_save_api';
	const DELETE = 'sobre_api_content_delete_api';

	public static function hooks(): void {
		add_action('admin_post_' . self::SAVE, [self::class, 'save']);
		add_action('admin_post_' . self::DELETE, [self::class, 'delete']);
	}

	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- navigation only
		$api_id = sanitize_key(wp_unslash($_GET['api'] ?? ''));
		$route_id = sanitize_key(wp_unslash($_GET['route'] ?? ''));
		// phpcs:enable
		$api = $api_id === 'new' ? [] : Settings::api($api_id);
		if ($api_id === '' || $api === null) {
			self::list();
		} elseif ($route_id !== '' && Settings::route($api_id, $route_id)) {
			Mapping::render($api_id, $api, $route_id, Settings::route($api_id, $route_id));
		} else {
			self::form($api_id, $api);
		}
	}

	private static function list(): void {
		$apis = Settings::apis();
		$frequencies = Settings::frequency_labels();
		?>
		<h2><?php esc_html_e('Connected APIs', 'sobre-api-content'); ?></h2>
		<?php if (!$apis) : ?>
			<p><?php esc_html_e('No API yet. Add one with its authentication, then add a route for each list of contents to import.', 'sobre-api-content'); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e('API', 'sobre-api-content'); ?></th>
					<th scope="col"><?php esc_html_e('Routes', 'sobre-api-content'); ?></th>
					<th scope="col"><?php esc_html_e('Frequency', 'sobre-api-content'); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ($apis as $id => $api) : ?>
					<tr>
						<td><strong><a href="<?php echo esc_url(Page::url(['api' => $id])); ?>"><?php echo esc_html($api['name'] ?: __('(no name)', 'sobre-api-content')); ?></a></strong></td>
						<td>
							<?php foreach ($api['routes'] ?? [] as $rid => $route) : ?>
								<?php echo esc_html($route['name'] ?: $route['url']); ?>
								<?php if (empty($route['title_path'])) : ?>
									<a href="<?php echo esc_url(Page::url(['api' => $id, 'route' => $rid])); ?>">(<?php esc_html_e('mapping to do', 'sobre-api-content'); ?>)</a>
								<?php endif; ?>
								<br>
							<?php endforeach; ?>
						</td>
						<td><?php echo esc_html($frequencies[$api['frequency'] ?? ''] ?? ''); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p><a class="button button-primary" href="<?php echo esc_url(Page::url(['api' => 'new'])); ?>"><?php esc_html_e('Add an API', 'sobre-api-content'); ?></a></p>
		<?php
	}

	private static function form(string $id, array $api): void {
		$auth = $api['auth'] ?? 'bearer';
		$test = self::test_result();
		$routes = $api['routes'] ?? [];
		?>
		<p><a href="<?php echo esc_url(Page::url()); ?>">&larr; <?php esc_html_e('All APIs', 'sobre-api-content'); ?></a></p>
		<h2><?php echo esc_html($id === 'new' ? __('New API', 'sobre-api-content') : $api['name']); ?></h2>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php Page::form_fields(self::SAVE, ['api' => $id]); ?>
			<table class="form-table sobre-api-auth" role="presentation">
				<tr>
					<th scope="row"><label for="sobre-api-name"><?php esc_html_e('Name', 'sobre-api-content'); ?></label></th>
					<td><input type="text" id="sobre-api-name" name="sobre_api[name]" value="<?php echo esc_attr($api['name'] ?? ''); ?>" class="regular-text" required></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Authentication', 'sobre-api-content'); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e('Authentication', 'sobre-api-content'); ?></legend>
							<?php
							$methods = [
								'none' => __('None (public API)', 'sobre-api-content'),
								'bearer' => __('Token (Authorization: Bearer header)', 'sobre-api-content'),
								'oauth' => __('OAuth 2, client credentials (the token is requested and renewed by the plugin)', 'sobre-api-content'),
							];
							foreach ($methods as $value => $label) :
								?>
								<label><input type="radio" name="sobre_api[auth]" value="<?php echo esc_attr($value); ?>" <?php checked($auth, $value); ?>> <?php echo esc_html($label); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr class="sobre-api-bearer">
					<th scope="row"><label for="sobre-api-token"><?php esc_html_e('Token', 'sobre-api-content'); ?></label></th>
					<td>
						<?php self::secret('sobre-api-token', 'sobre_api[token]', !empty($api['token'])); ?>
						<p class="description"><?php esc_html_e('The key given by the API, not its address. Airtable: a personal access token, which starts with "pat".', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-oauth">
					<th scope="row"><label for="sobre-api-client"><?php esc_html_e('Client ID', 'sobre-api-content'); ?></label></th>
					<td><input type="text" id="sobre-api-client" name="sobre_api[client_id]" value="<?php echo esc_attr($api['client_id'] ?? ''); ?>" class="regular-text" autocomplete="off"></td>
				</tr>
				<tr class="sobre-api-oauth">
					<th scope="row"><label for="sobre-api-secret"><?php esc_html_e('Client secret', 'sobre-api-content'); ?></label></th>
					<td><?php self::secret('sobre-api-secret', 'sobre_api[client_secret]', !empty($api['client_secret'])); ?></td>
				</tr>
				<tr class="sobre-api-oauth">
					<th scope="row"><label for="sobre-api-token-url"><?php esc_html_e('Token address', 'sobre-api-content'); ?></label></th>
					<td><input type="url" id="sobre-api-token-url" name="sobre_api[token_url]" value="<?php echo esc_attr($api['token_url'] ?? ''); ?>" class="large-text" placeholder="https://api.example.com/oauth/token"></td>
				</tr>
				<tr>
					<th scope="row"><label for="sobre-api-frequency"><?php esc_html_e('Automatic import', 'sobre-api-content'); ?></label></th>
					<td>
						<select id="sobre-api-frequency" name="sobre_api[frequency]">
							<?php foreach (Settings::frequency_labels() as $value => $label) : ?>
								<option value="<?php echo esc_attr($value); ?>" <?php selected($api['frequency'] ?? 'hourly', $value); ?>><?php echo esc_html($label); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('Through the WordPress cron: it runs when the site gets visits, or from a server cron if WordPress\'s is disabled.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Secret address', 'sobre-api-content'); ?></th>
					<td>
						<label><input type="checkbox" name="sobre_api[webhook]" value="1" <?php checked(!empty($api['webhook'])); ?>> <?php esc_html_e('Allow an import started by a secret address', 'sobre-api-content'); ?></label>
						<p class="description"><?php esc_html_e('Calling this address starts the import at once, in the background. For an Airtable automation (when a record is created or updated, send a request to this address) or an external cron. The automatic import at the frequency goes on.', 'sobre-api-content'); ?></p>
						<?php if (!empty($api['webhook']) && $id !== 'new') : ?>
							<p><input type="text" class="large-text code" value="<?php echo esc_attr(Webhook::url($id, $api)); ?>" readonly onfocus="this.select()" aria-label="<?php esc_attr_e('Secret address', 'sobre-api-content'); ?>"></p>
							<p class="description"><?php esc_html_e('Keep it private: anyone with it can start an import (nothing else). If it leaked, make a new key: the old address stops working.', 'sobre-api-content'); ?></p>
							<p><button type="submit" class="button" name="sobre_go" value="newkey" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e('Make a new key? The current secret address will stop working.', 'sobre-api-content'); ?>"><?php esc_html_e('Make a new key', 'sobre-api-content'); ?></button></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e('Routes', 'sobre-api-content'); ?></h2>
			<p class="description"><?php esc_html_e('A route is an address of the API that gives a list of contents, imported into one post type.', 'sobre-api-content'); ?></p>
			<div id="sobre-api-routes">
				<?php
				foreach ($routes as $rid => $route) {
					self::route($rid, $route, count($routes) === 1 || ($test['route'] ?? '') === $rid || empty($route['title_path']), ($test['route'] ?? '') === $rid ? $test : []);
				}
				?>
			</div>
			<p><button type="button" class="button" data-sobre-add="sobre-api-tpl-route" data-sobre-target="sobre-api-routes"><?php esc_html_e('Add a route', 'sobre-api-content'); ?></button></p>
			<?php submit_button($id === 'new' ? __('Add the API', 'sobre-api-content') : __('Save', 'sobre-api-content')); ?>
		</form>

		<template id="sobre-api-tpl-route"><?php self::route('__ROUTE__', [], true); ?></template>
		<template id="sobre-api-tpl-parameter"><?php self::parameter('__ROUTE__', '__ROW__', []); ?></template>

		<?php if ($id !== 'new') : ?>
			<h2><?php esc_html_e('Delete this API', 'sobre-api-content'); ?></h2>
			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<?php Page::form_fields(self::DELETE, ['api' => $id]); ?>
				<p class="description"><?php esc_html_e('The settings of the API and its routes are deleted; the contents already imported stay (delete them first from the Imports tab if needed).', 'sobre-api-content'); ?></p>
				<p><button type="submit" class="button button-link-delete" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e('Delete this API and its routes?', 'sobre-api-content'); ?>"><?php esc_html_e('Delete the API', 'sobre-api-content'); ?></button></p>
			</form>
		<?php endif; ?>
		<?php
	}

	private static function secret(string $id, string $name, bool $saved): void {
		?>
		<input type="password" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="" class="regular-text" autocomplete="new-password"<?php echo $saved ? ' placeholder="' . esc_attr__('Saved: leave empty to keep it', 'sobre-api-content') . '"' : ''; ?>>
		<p class="description"><?php esc_html_e('Never shown again once saved. Stored in the database of the site, like the other settings.', 'sobre-api-content'); ?></p>
		<?php
	}

	/** Folding block of a route, inside the form of its API. */
	private static function route(string $id, array $route, bool $open, array $test = []): void {
		$name = 'sobre_routes[' . $id . ']';
		$pagination = ($route['pagination'] ?? []) + ['type' => 'none', 'param' => 'page', 'start' => 1, 'max' => 0, 'token_path' => 'offset'];
		$mapped = !empty($route['title_path']);
		?>
		<details class="sobre-api-route" id="route-<?php echo esc_attr($id); ?>"<?php echo $open ? ' open' : ''; ?>>
			<summary>
				<strong data-empty="<?php esc_attr_e('New route', 'sobre-api-content'); ?>"><?php echo esc_html(($route['name'] ?? '') !== '' ? $route['name'] : __('New route', 'sobre-api-content')); ?></strong>
				<?php if ($route) : ?>
					<span class="description">
						&nbsp;
						<?php
						echo esc_html($mapped
							/* translators: %d: number of fields */
							? sprintf(_n('title and %d field', 'title and %d fields', count($route['fields']), 'sobre-api-content'), count($route['fields']))
							: __('field mapping to do', 'sobre-api-content'));
						?>
					</span>
				<?php endif; ?>
			</summary>
			<?php self::show_test($test); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr('sobre-name-' . $id); ?>"><?php esc_html_e('Name', 'sobre-api-content'); ?></label></th>
					<td><input type="text" id="<?php echo esc_attr('sobre-name-' . $id); ?>" name="<?php echo esc_attr($name . '[name]'); ?>" value="<?php echo esc_attr($route['name'] ?? ''); ?>" class="regular-text" required placeholder="<?php esc_attr_e('Job offers', 'sobre-api-content'); ?>" data-sobre-name></td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr('sobre-url-' . $id); ?>"><?php esc_html_e('Address', 'sobre-api-content'); ?></label></th>
					<td><input type="url" id="<?php echo esc_attr('sobre-url-' . $id); ?>" name="<?php echo esc_attr($name . '[url]'); ?>" value="<?php echo esc_attr($route['url'] ?? ''); ?>" class="large-text code" required placeholder="https://api.example.com/v1/items"></td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr('sobre-type-' . $id); ?>"><?php esc_html_e('Imported into', 'sobre-api-content'); ?></label></th>
					<td>
						<select id="<?php echo esc_attr('sobre-type-' . $id); ?>" name="<?php echo esc_attr($name . '[post_type]'); ?>" required>
							<option value=""><?php esc_html_e('Choose a post type', 'sobre-api-content'); ?></option>
							<?php foreach (get_post_types(['show_ui' => true], 'objects') as $type) : ?>
								<?php
								if ($type->name === 'attachment' || strpos($type->name, 'wp_') === 0) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr($type->name); ?>" <?php selected($route['post_type'] ?? '', $type->name); ?>><?php echo esc_html($type->labels->name); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('Register the post type in your theme or with a plugin before, if it does not exist yet.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Parameters', 'sobre-api-content'); ?></th>
					<td>
						<table class="widefat striped sobre-api-rows">
							<thead><tr>
								<th scope="col"><?php esc_html_e('Active', 'sobre-api-content'); ?></th>
								<th scope="col"><?php esc_html_e('Name', 'sobre-api-content'); ?></th>
								<th scope="col"><?php esc_html_e('Value', 'sobre-api-content'); ?></th>
								<th scope="col"><?php esc_html_e('Description (optional)', 'sobre-api-content'); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e('Remove', 'sobre-api-content'); ?></span></th>
							</tr></thead>
							<tbody id="<?php echo esc_attr('sobre-params-' . $id); ?>">
							<?php
							foreach ($route['parameters'] ?? [] as $i => $parameter) {
								self::parameter($id, (string) $i, $parameter);
							}
							?>
							</tbody>
						</table>
						<p><button type="button" class="button" data-sobre-add="sobre-api-tpl-parameter" data-sobre-target="<?php echo esc_attr('sobre-params-' . $id); ?>" data-route="<?php echo esc_attr($id); ?>"><?php esc_html_e('Add a parameter', 'sobre-api-content'); ?></button></p>
						<p class="description"><?php esc_html_e('Added to the address (?name=value). An unticked line is kept but not sent.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr class="sobre-api-paging">
					<th scope="row"><?php esc_html_e('Pagination', 'sobre-api-content'); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e('Pagination', 'sobre-api-content'); ?></legend>
							<?php
							$types = [
								'none' => __('None: everything comes in one answer', 'sobre-api-content'),
								'page' => __('Page number (?page=1, ?page=2…)', 'sobre-api-content'),
								'token' => __('Token given by each answer (offset, cursor: Airtable, Stripe…)', 'sobre-api-content'),
							];
							foreach ($types as $value => $label) :
								?>
								<label><input type="radio" name="<?php echo esc_attr($name . '[pagination][type]'); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($pagination['type'], $value); ?>> <?php echo esc_html($label); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr class="sobre-api-paged">
					<th scope="row"><label for="<?php echo esc_attr('sobre-param-' . $id); ?>"><?php esc_html_e('Parameter of the page or token', 'sobre-api-content'); ?></label></th>
					<td><input type="text" id="<?php echo esc_attr('sobre-param-' . $id); ?>" name="<?php echo esc_attr($name . '[pagination][param]'); ?>" value="<?php echo esc_attr($pagination['param']); ?>" class="regular-text code"></td>
				</tr>
				<tr class="sobre-api-page">
					<th scope="row"><label for="<?php echo esc_attr('sobre-start-' . $id); ?>"><?php esc_html_e('First page', 'sobre-api-content'); ?></label></th>
					<td><input type="number" id="<?php echo esc_attr('sobre-start-' . $id); ?>" name="<?php echo esc_attr($name . '[pagination][start]'); ?>" value="<?php echo (int) $pagination['start']; ?>" class="small-text" min="0">
					<p class="description"><?php esc_html_e('Some APIs start at 0, others at 1. The import stops at the first empty page.', 'sobre-api-content'); ?></p></td>
				</tr>
				<tr class="sobre-api-token">
					<th scope="row"><label for="<?php echo esc_attr('sobre-tpath-' . $id); ?>"><?php esc_html_e('Token in the answer', 'sobre-api-content'); ?></label></th>
					<td><input type="text" id="<?php echo esc_attr('sobre-tpath-' . $id); ?>" name="<?php echo esc_attr($name . '[pagination][token_path]'); ?>" value="<?php echo esc_attr($pagination['token_path']); ?>" class="regular-text code">
					<p class="description"><?php esc_html_e('Path of the next token in the answer: offset (Airtable), meta.next_cursor… The import stops when there is none.', 'sobre-api-content'); ?></p></td>
				</tr>
				<tr class="sobre-api-paged">
					<th scope="row"><label for="<?php echo esc_attr('sobre-max-' . $id); ?>"><?php esc_html_e('Maximum pages', 'sobre-api-content'); ?></label></th>
					<td><input type="number" id="<?php echo esc_attr('sobre-max-' . $id); ?>" name="<?php echo esc_attr($name . '[pagination][max]'); ?>" value="<?php echo (int) $pagination['max']; ?>" class="small-text" min="0">
					<p class="description">
						<?php
						/* translators: %d: safety limit of pages */
						printf(esc_html__('0: no maximum (safety limit of %d pages).', 'sobre-api-content'), (int) Client::MAX_PAGES);
						?>
					</p></td>
				</tr>
			</table>
			<p>
				<button type="submit" class="button button-primary" name="sobre_go" value="<?php echo esc_attr('map:' . $id); ?>" data-sobre-busy="<?php esc_attr_e('Reading the API…', 'sobre-api-content'); ?>"><?php esc_html_e('Save and map the fields', 'sobre-api-content'); ?></button>
				<button type="submit" class="button" name="sobre_go" value="<?php echo esc_attr('test:' . $id); ?>" data-sobre-busy="<?php esc_attr_e('Reading the API…', 'sobre-api-content'); ?>"><?php esc_html_e('Save and test', 'sobre-api-content'); ?></button>
				<button type="button" class="button-link button-link-delete" data-sobre-remove=".sobre-api-route" data-confirm="<?php esc_attr_e('Remove this route? It is deleted when you save.', 'sobre-api-content'); ?>"><?php esc_html_e('Remove the route', 'sobre-api-content'); ?></button>
			</p>
		</details>
		<?php
	}

	private static function parameter(string $route, string $row, array $parameter): void {
		$name = 'sobre_routes[' . $route . '][parameters][' . $row . ']';
		?>
		<tr>
			<td><input type="checkbox" name="<?php echo esc_attr($name . '[enabled]'); ?>" value="1" <?php checked($parameter['enabled'] ?? true); ?> aria-label="<?php esc_attr_e('Active', 'sobre-api-content'); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr($name . '[key]'); ?>" value="<?php echo esc_attr($parameter['key'] ?? ''); ?>" class="widefat code" aria-label="<?php esc_attr_e('Name', 'sobre-api-content'); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr($name . '[value]'); ?>" value="<?php echo esc_attr($parameter['value'] ?? ''); ?>" class="widefat code" aria-label="<?php esc_attr_e('Value', 'sobre-api-content'); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr($name . '[description]'); ?>" value="<?php echo esc_attr($parameter['description'] ?? ''); ?>" class="widefat" aria-label="<?php esc_attr_e('Description (optional)', 'sobre-api-content'); ?>"></td>
			<td><button type="button" class="button-link button-link-delete" data-sobre-remove="tr"><?php esc_html_e('Remove', 'sobre-api-content'); ?></button></td>
		</tr>
		<?php
	}

	/** Result of the last test by this user (kept 10 minutes), read once. */
	private static function test_result(): array {
		$key = 'sobre_api_content_test_' . get_current_user_id();
		$test = get_transient($key);
		delete_transient($key);

		return is_array($test) ? $test : [];
	}

	private static function show_test(array $test): void {
		if (!$test) {
			return;
		}
		if (!empty($test['error'])) {
			printf('<div class="notice notice-error inline"><p><strong>%s</strong> %s</p></div>', esc_html__('Test failed.', 'sobre-api-content'), esc_html($test['error']));

			return;
		}
		?>
		<div class="notice notice-success inline">
			<p>
				<strong><?php esc_html_e('Test passed.', 'sobre-api-content'); ?></strong>
				<?php
				/* translators: 1: number of items, 2: path of the list */
				echo esc_html(sprintf(__('%1$d items on the first page, list found at: %2$s', 'sobre-api-content'), $test['count'], $test['path'] === '' ? __('the answer itself', 'sobre-api-content') : $test['path']));
				?>
			</p>
		</div>
		<?php if ($test['sample'] !== '') : ?>
			<details open>
				<summary><?php esc_html_e('First item', 'sobre-api-content'); ?></summary>
				<pre style="max-height: 24em; overflow: auto; background: #f6f7f7; padding: 1em;"><?php echo esc_html($test['sample']); ?></pre>
			</details>
		<?php endif; ?>
		<?php
	}

	public static function save(): void {
		Page::can();
		check_admin_referer(self::SAVE);
		$id = sanitize_key(wp_unslash($_POST['api'] ?? ''));
		$apis = Settings::apis();
		if ($id !== 'new' && !isset($apis[$id])) {
			Page::back([], 'missing');
		}
		$id = $id === 'new' ? Settings::new_id() : $id;
		$saved = $apis[$id] ?? [];
		$input = (array) wp_unslash($_POST['sobre_api'] ?? []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in sanitize_api()
		// An address pasted in the token field: refused, the saved token stays
		$wrong = preg_match('#^\s*https?://#i', (string) ($input['token'] ?? ''));
		if ($wrong) {
			$input['token'] = '';
		}
		[$go, $route_id] = array_pad(explode(':', sanitize_text_field(wp_unslash($_POST['sobre_go'] ?? '')), 2), 2, '');
		if ($go === 'newkey') {
			$saved['webhook_key'] = '';
		}
		$api = Settings::sanitize_api($input, $saved);
		// The routes are the ones of the form: a route removed from it is deleted
		$api['routes'] = [];
		foreach ((array) wp_unslash($_POST['sobre_routes'] ?? []) as $route_id => $route) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in sanitize_route()
			$route_id = sanitize_key($route_id);
			if ($route_id === '' || $route_id === '__route__' || !is_array($route)) {
				continue;
			}
			$api['routes'][$route_id] = Settings::sanitize_route($route, $saved['routes'][$route_id] ?? []);
		}
		$apis[$id] = $api;
		Settings::save($apis);
		Client::forget_token($id);

		$route_id = sanitize_key($route_id);
		if ($wrong) {
			Page::back(['api' => $id], 'token-url');
		}
		if ($go === 'map' && isset($api['routes'][$route_id])) {
			Page::back(['api' => $id, 'route' => $route_id], 'api-saved');
		}
		if ($go === 'test' && isset($api['routes'][$route_id])) {
			self::test($id, $api, $route_id, $api['routes'][$route_id]);
		}
		wp_safe_redirect(Page::url(['api' => $id, 'sobre-api-message' => 'api-saved']) . ($route_id ? '#route-' . $route_id : ''));
		exit;
	}

	/** Asks the API for the first page of a route and keeps the result for the next display. */
	private static function test(string $api_id, array $api, string $route_id, array $route): void {
		$data = Client::first_page($api_id, $api, $route);
		$test = ['route' => $route_id];
		if (is_wp_error($data)) {
			$test['error'] = $data->get_error_message();
		} else {
			$items = Client::list($data, $route['items_path'] ?? '');
			$sample = $items ? wp_json_encode($items[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
			$test += [
				'count' => count($items),
				'path' => ($route['items_path'] ?? '') !== '' ? $route['items_path'] : Client::list_path($data),
				'sample' => mb_strlen((string) $sample) > 20000 ? mb_substr($sample, 0, 20000) . "\n…" : (string) $sample,
			];
		}
		set_transient('sobre_api_content_test_' . get_current_user_id(), $test, 10 * MINUTE_IN_SECONDS);
	}

	public static function delete(): void {
		Page::can();
		check_admin_referer(self::DELETE);
		$id = sanitize_key(wp_unslash($_POST['api'] ?? ''));
		$apis = Settings::apis();
		unset($apis[$id]);
		Settings::save($apis);
		Client::forget_token($id);
		Page::back([], 'api-deleted');
	}
}
