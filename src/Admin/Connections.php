<?php
/**
 * Connections tab: the list of APIs, then one page per API with its authentication, its frequency and all its
 * routes (one folding block each: address, parameters, pagination, post type), saved together. Lines are added
 * with buttons. Secrets are never shown again: a field left empty keeps them.
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Client;
use Sobre\ApiContent\Languages;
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
					<td class="sobre-api-when">
						<select id="sobre-api-frequency" name="sobre_api[frequency]">
							<?php foreach (Settings::frequency_labels() as $value => $label) : ?>
								<option value="<?php echo esc_attr($value); ?>" <?php selected($api['frequency'] ?? 'hourly', $value); ?>><?php echo esc_html($label); ?></option>
							<?php endforeach; ?>
						</select>
						<p><label><input type="checkbox" name="sobre_api[webhook]" value="1" <?php checked(!empty($api['webhook'])); ?>> <?php esc_html_e('Also import when another service asks for it, for example as soon as the data change in Airtable', 'sobre-api-content'); ?></label></p>
						<div class="sobre-api-secret">
							<?php if ($id === 'new') : ?>
								<p class="description"><?php esc_html_e('The secret address to give to that service shows here once the API is added.', 'sobre-api-content'); ?></p>
							<?php else : ?>
								<?php $secret = Webhook::url($id, $api); ?>
								<label for="sobre-api-secret"><?php esc_html_e('Secret address to give to that service (Airtable, Make, Zapier…)', 'sobre-api-content'); ?></label>
								<span class="sobre-api-copy">
									<input type="text" id="sobre-api-secret" class="large-text code" value="<?php echo esc_attr($secret); ?>" readonly>
									<button type="button" class="button" data-sobre-copy="sobre-api-secret" data-done="<?php esc_attr_e('Copied', 'sobre-api-content'); ?>"><?php esc_html_e('Copy', 'sobre-api-content'); ?></button>
								</span>
								<?php if (empty($api['webhook'])) : ?>
									<span class="description"><?php esc_html_e('Works once saved.', 'sobre-api-content'); ?></span>
								<?php endif; ?>
								<details class="sobre-api-help">
									<summary><?php esc_html_e('How to use it', 'sobre-api-content'); ?></summary>
									<ul class="sobre-api-steps">
										<li>
											<strong><?php esc_html_e('Airtable', 'sobre-api-content'); ?></strong>:
											<?php esc_html_e('Automations > Create an automation > trigger "When a record is created" or "When a record is updated" > action "Run a script", with this script:', 'sobre-api-content'); ?>
											<code class="sobre-api-snippet"><?php echo esc_html("await fetch('" . $secret . "', { method: 'POST' });"); ?></code>
										</li>
										<li>
											<strong><?php esc_html_e('Make or Zapier', 'sobre-api-content'); ?></strong>:
											<?php esc_html_e('an HTTP module (Make) or Webhooks by Zapier, POST request to the secret address.', 'sobre-api-content'); ?>
										</li>
									</ul>
									<p class="description"><?php esc_html_e('The address only starts the import of this API, and answers at once while the import runs in the background. To keep the key out of the address, send it in the X-Sobre-Key header instead of key=.', 'sobre-api-content'); ?></p>
									<p class="description"><?php esc_html_e('Keep it private: anyone with it can start an import (nothing else). If it leaked, make a new key: the old address stops working, give the new one to the other service.', 'sobre-api-content'); ?></p>
									<p><button type="submit" class="button" name="sobre_go" value="newkey" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e('Make a new key? The current secret address will stop working.', 'sobre-api-content'); ?>"><?php esc_html_e('Make a new key', 'sobre-api-content'); ?></button></p>
								</details>
							<?php endif; ?>
						</div>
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
		<template id="sobre-api-tpl-join"><?php self::join('__ROUTE__', '__ROW__', []); ?></template>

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
				<?php if ($route && !$mapped) : ?>
					<span class="description">&nbsp;<?php esc_html_e('field mapping to do', 'sobre-api-content'); ?></span>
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
								<option value="<?php echo esc_attr($type->name); ?>"<?php echo Languages::translatable_post_type($type->name) ? ' data-translated="1"' : ''; ?> <?php selected($route['post_type'] ?? '', $type->name); ?>><?php echo esc_html($type->labels->name); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('Register the post type in your theme or with a plugin before, if it does not exist yet.', 'sobre-api-content'); ?></p>
						<p><label><input type="checkbox" name="<?php echo esc_attr($name . '[hide_empty]'); ?>" value="1" <?php checked($route['hide_empty'] ?? true); ?>> <?php esc_html_e('Hide the blocks bound to an empty field', 'sobre-api-content'); ?></label></p>
						<p class="description"><?php esc_html_e('On the site, a block of the template bound to a field left empty by the API is left out of the page, and so is a group or a column left empty by it. The editor still shows every block.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<?php if (Languages::active()) : ?>
					<?php self::languages($id, $route); ?>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e('Parameters', 'sobre-api-content'); ?></th>
					<td>
						<div class="sobre-api-lines" id="<?php echo esc_attr('sobre-params-' . $id); ?>" data-empty="<?php esc_attr_e('No parameter.', 'sobre-api-content'); ?>"><?php
						foreach ($route['parameters'] ?? [] as $i => $parameter) {
							self::parameter($id, (string) $i, $parameter);
						}
						?></div>
						<p><button type="button" class="button" data-sobre-add="sobre-api-tpl-parameter" data-sobre-target="<?php echo esc_attr('sobre-params-' . $id); ?>" data-route="<?php echo esc_attr($id); ?>"><?php esc_html_e('Add a parameter', 'sobre-api-content'); ?></button></p>
						<p class="description"><?php esc_html_e('Added to the address (?key=value). A line with "Sent to the API" unticked is kept but not sent.', 'sobre-api-content'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e('Linked resources', 'sobre-api-content'); ?></th>
					<td>
						<div class="sobre-api-lines" id="<?php echo esc_attr('sobre-joins-' . $id); ?>" data-empty="<?php esc_attr_e('No linked resource.', 'sobre-api-content'); ?>"><?php
						foreach ($route['joins'] ?? [] as $i => $join) {
							self::join($id, (string) $i, $join);
						}
						?></div>
						<p><button type="button" class="button" data-sobre-add="sobre-api-tpl-join" data-sobre-target="<?php echo esc_attr('sobre-joins-' . $id); ?>" data-route="<?php echo esc_attr($id); ?>"><?php esc_html_e('Add a linked resource', 'sobre-api-content'); ?></button></p>
						<p class="description"><?php esc_html_e('When an item only gives the identifier of another resource of the API (customer_id: 456), to read its data too (@customer.name).', 'sobre-api-content'); ?></p>
						<details class="sobre-api-help">
							<summary><?php esc_html_e('How it works', 'sobre-api-content'); ?></summary>
						<p class="description">
							<?php
							/* translators: 1: maximum number of lines, 2: maximum number of calls */
							echo esc_html(sprintf(__('When an item only gives the identifier of a resource (customer_id: 456) that this API sends at another address, like https://api.example.com/customers/{id}: the resource is asked for each identifier and nested under @name in the item, so the field mapping can read @customer.name. Same host as the route and same authentication. Each resource is asked once per import, %2$d calls at most; %1$d lines at most. Not needed when the API can embed the resource itself (a parameter like expand=customer), nor for an Airtable lookup field.', 'sobre-api-content'), Settings::MAX_JOINS, Client::MAX_JOIN_CALLS));
							?>
						</p>
						</details>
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

	/**
	 * Languages of the route (Polylang only): one language, or every language in columns of each item. The mapping is
	 * written for one language; the others are read in the columns whose names carry their marker.
	 */
	private static function languages(string $id, array $route): void {
		$name = 'sobre_routes[' . $id . '][languages]';
		$all = Languages::all();
		$settings = ($route['languages'] ?? []) + ['mode' => 'one', 'source' => Languages::default_language(), 'markers' => [], 'import' => []];
		?>
		<tr class="sobre-api-languages">
			<th scope="row"><?php esc_html_e('Languages', 'sobre-api-content'); ?></th>
			<td>
				<p class="sobre-api-languages-off description">
					<?php esc_html_e('This post type is not translated by Polylang: the contents are imported without language.', 'sobre-api-content'); ?>
					<a href="<?php echo esc_url(Languages::settings_url()); ?>"><?php esc_html_e('Make it translatable', 'sobre-api-content'); ?></a>
				</p>
				<div class="sobre-api-languages-on">
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e('Languages', 'sobre-api-content'); ?></legend>
						<label><input type="radio" name="<?php echo esc_attr($name . '[mode]'); ?>" value="one" <?php checked($settings['mode'], 'one'); ?>> <?php esc_html_e('One language', 'sobre-api-content'); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr($name . '[mode]'); ?>" value="columns" <?php checked($settings['mode'], 'columns'); ?>> <?php esc_html_e('Every language in each item, one column per language', 'sobre-api-content'); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr($name . '[mode]'); ?>" value="field" <?php checked($settings['mode'], 'field'); ?>> <?php esc_html_e('One item per language, its language given by a field', 'sobre-api-content'); ?></label>
					</fieldset>
					<p class="sobre-api-languages-source">
						<label for="<?php echo esc_attr('sobre-lang-' . $id); ?>"><?php esc_html_e('Language of the contents', 'sobre-api-content'); ?></label>
						<select id="<?php echo esc_attr('sobre-lang-' . $id); ?>" name="<?php echo esc_attr($name . '[source]'); ?>">
							<?php foreach ($all as $slug => $language) : ?>
								<option value="<?php echo esc_attr($slug); ?>" <?php selected($settings['source'], $slug); ?>><?php echo esc_html($language); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<div class="sobre-api-languages-columns">
						<p class="description"><?php esc_html_e('Languages to import, linked as translations of each other. Their columns are chosen in the mapping.', 'sobre-api-content'); ?></p>
						<?php foreach ($all as $slug => $language) : ?>
							<label class="sobre-api-language"><input type="checkbox" name="<?php echo esc_attr($name . '[import][]'); ?>" value="<?php echo esc_attr($slug); ?>" <?php checked($slug === $settings['source'] || in_array($slug, $settings['import'], true)); ?>> <?php echo esc_html($language); ?></label>
						<?php endforeach; ?>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	/** A parameter: name and value side by side, the description under them, then sent or not, and remove. */
	private static function parameter(string $route, string $row, array $parameter): void {
		$name = 'sobre_routes[' . $route . '][parameters][' . $row . ']';
		$id = 'sobre-param-' . $route . '-' . $row;
		?>
		<div class="sobre-api-line">
			<p class="sobre-api-line-half">
				<label for="<?php echo esc_attr($id . '-key'); ?>"><?php esc_html_e('Key', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-key'); ?>" name="<?php echo esc_attr($name . '[key]'); ?>" value="<?php echo esc_attr($parameter['key'] ?? ''); ?>" class="widefat code" placeholder="view">
			</p>
			<p class="sobre-api-line-half">
				<label for="<?php echo esc_attr($id . '-value'); ?>"><?php esc_html_e('Value', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-value'); ?>" name="<?php echo esc_attr($name . '[value]'); ?>" value="<?php echo esc_attr($parameter['value'] ?? ''); ?>" class="widefat code" placeholder="Grid view">
			</p>
			<p class="sobre-api-line-full">
				<label for="<?php echo esc_attr($id . '-description'); ?>"><?php esc_html_e('Description (optional)', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-description'); ?>" name="<?php echo esc_attr($name . '[description]'); ?>" value="<?php echo esc_attr($parameter['description'] ?? ''); ?>" class="widefat">
			</p>
			<p class="sobre-api-line-foot">
				<label><input type="checkbox" name="<?php echo esc_attr($name . '[enabled]'); ?>" value="1" <?php checked($parameter['enabled'] ?? true); ?>> <?php esc_html_e('Sent to the API', 'sobre-api-content'); ?></label>
				<button type="button" class="button-link button-link-delete" data-sobre-remove=".sobre-api-line"><?php esc_html_e('Remove', 'sobre-api-content'); ?></button>
			</p>
		</div>
		<?php
	}

	/** A linked resource: name and field of the identifier side by side, the address under them, then remove. */
	private static function join(string $route, string $row, array $join): void {
		$name = 'sobre_routes[' . $route . '][joins][' . $row . ']';
		$id = 'sobre-join-' . $route . '-' . $row;
		?>
		<div class="sobre-api-line">
			<p class="sobre-api-line-half">
				<label for="<?php echo esc_attr($id . '-name'); ?>"><?php esc_html_e('Alias', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-name'); ?>" name="<?php echo esc_attr($name . '[name]'); ?>" value="<?php echo esc_attr($join['name'] ?? ''); ?>" class="widefat code" placeholder="customer">
				<span class="description"><?php esc_html_e('Prefix of its fields in the field mapping: @customer.name.', 'sobre-api-content'); ?></span>
			</p>
			<p class="sobre-api-line-half">
				<label for="<?php echo esc_attr($id . '-path'); ?>"><?php esc_html_e('Field of the identifier', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-path'); ?>" name="<?php echo esc_attr($name . '[path]'); ?>" value="<?php echo esc_attr($join['path'] ?? ''); ?>" class="widefat code" placeholder="customer_id">
				<span class="description"><?php esc_html_e('In each item: an identifier, or a list of them.', 'sobre-api-content'); ?></span>
			</p>
			<p class="sobre-api-line-full">
				<label for="<?php echo esc_attr($id . '-url'); ?>"><?php esc_html_e('Route of the resource', 'sobre-api-content'); ?></label>
				<input type="text" id="<?php echo esc_attr($id . '-url'); ?>" name="<?php echo esc_attr($name . '[url]'); ?>" value="<?php echo esc_attr($join['url'] ?? ''); ?>" class="widefat code" placeholder="https://api.example.com/customers/{id}">
				<span class="description"><?php esc_html_e('The address that gives one resource, with {id} in place of its identifier. Same host as the route of the items.', 'sobre-api-content'); ?></span>
			</p>
			<p class="sobre-api-line-foot">
				<button type="button" class="button-link button-link-delete" data-sobre-remove=".sobre-api-line"><?php esc_html_e('Remove', 'sobre-api-content'); ?></button>
			</p>
		</div>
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
		$refused = false;
		foreach ((array) wp_unslash($_POST['sobre_routes'] ?? []) as $route_id => $route) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in sanitize_route()
			$route_id = sanitize_key($route_id);
			if ($route_id === '' || $route_id === '__route__' || !is_array($route)) {
				continue;
			}
			$api['routes'][$route_id] = Settings::sanitize_route($route, $saved['routes'][$route_id] ?? []);
			// A line of linked resource typed but refused (no {id}, another host): said after saving
			$typed = array_filter((array) ($route['joins'] ?? []), function ($join) {
				return is_array($join) && trim(implode('', array_map('strval', array_filter($join, 'is_scalar')))) !== '';
			});
			$refused = $refused || count($typed) > count($api['routes'][$route_id]['joins']);
		}
		$apis[$id] = $api;
		Settings::save($apis);
		Client::forget_token($id);

		$route_id = sanitize_key($route_id);
		if ($wrong) {
			Page::back(['api' => $id], 'token-url');
		}
		if ($refused) {
			Page::back(['api' => $id], 'join-refused');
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
