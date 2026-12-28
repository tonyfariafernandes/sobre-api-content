<?php
/**
 * Imports tab: state of each API (last import and its result, next automatic import, number of imported contents)
 * and the manual actions: import now, delete the imported contents.
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Cron;
use Sobre\ApiContent\Importer;
use Sobre\ApiContent\Settings;

defined('ABSPATH') || exit;

final class Imports {

	const IMPORT = 'sobre_api_content_import_now';
	const DELETE = 'sobre_api_content_delete_contents';

	public static function hooks(): void {
		add_action('admin_post_' . self::IMPORT, [self::class, 'import']);
		add_action('admin_post_' . self::DELETE, [self::class, 'delete']);
	}

	public static function render(): void {
		$apis = Settings::apis();
		$frequencies = Settings::frequency_labels();
		$format = get_option('date_format') . ' ' . get_option('time_format');
		Cron::ensure();
		self::cron_state($apis);
		if (!$apis) {
			printf('<p>%s <a href="%s">%s</a></p>', esc_html__('No API yet.', 'sobre-api-content'), esc_url(Page::url()), esc_html__('Add one in the Connections tab.', 'sobre-api-content'));

			return;
		}
		?>
		<h2><?php esc_html_e('State of the imports', 'sobre-api-content'); ?></h2>
		<?php
		$lock = get_transient(Importer::LOCK);
		$running = is_array($lock) ? (string) ($lock['api'] ?? '') : '';
		$waiting = array_filter(array_keys($apis), [Cron::class, 'queued']);
		// While an import runs or waits, the page reads its state again every 10 seconds
		?>
		<table class="widefat striped"<?php echo $running !== '' || $waiting ? ' data-sobre-refresh="10"' : ''; ?>>
			<thead><tr>
				<th scope="col"><?php esc_html_e('API', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Last import', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Next import', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Imported contents', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Actions', 'sobre-api-content'); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ($apis as $id => $api) : ?>
				<?php
				$status = Settings::status($id);
				$next = Cron::next($id);
				$count = Importer::count($id);
				?>
				<tr>
					<td><strong><a href="<?php echo esc_url(Page::url(['api' => $id])); ?>"><?php echo esc_html($api['name']); ?></a></strong><br><span class="description"><?php echo esc_html($frequencies[$api['frequency']] ?? ''); ?></span></td>
					<td>
						<?php if ($running === $id) : ?>
							<span class="spinner is-active sobre-api-busy"></span>
							<strong>
								<?php
								/* translators: %s: duration, like "2 minutes" */
								echo esc_html(sprintf(__('Import running for %s', 'sobre-api-content'), human_time_diff((int) $lock['time'])));
								?>
							</strong><br>
						<?php elseif (in_array($id, $waiting, true)) : ?>
							<span class="spinner is-active sobre-api-busy"></span>
							<strong><?php esc_html_e('Import about to start', 'sobre-api-content'); ?></strong><br>
							<?php if (time() - Cron::waiting_since($id) > MINUTE_IN_SECONDS) : ?>
								<span class="description"><?php esc_html_e('It has not started for more than a minute: the server may block the requests of the site to itself (see Tools > Site Health), or the WordPress cron is disabled.', 'sobre-api-content'); ?></span>
								<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
									<?php Page::form_fields(self::IMPORT, ['api' => $id, 'inline' => 1]); ?>
									<?php submit_button(__('Import here without waiting', 'sobre-api-content'), 'secondary small', 'submit', false, ['data-sobre-busy' => __('Import running: keep this page open.', 'sobre-api-content')]); ?>
								</form>
							<?php endif; ?>
						<?php endif; ?>
						<?php if (empty($status['time'])) : ?>
							<?php esc_html_e('Never', 'sobre-api-content'); ?>
						<?php else : ?>
							<?php echo esc_html(wp_date($format, (int) $status['time'])); ?><br>
							<strong><?php echo esc_html(($status['result'] ?? '') === 'success' ? __('Success', 'sobre-api-content') : __('With errors', 'sobre-api-content')); ?></strong>
							<?php echo esc_html(self::summary($status)); ?>
						<?php endif; ?>
					</td>
					<td>
						<?php
						if (!$next) {
							esc_html_e('Manual only', 'sobre-api-content');
						} elseif ($next <= time()) {
							esc_html_e('Now (waiting for the cron)', 'sobre-api-content');
						} else {
							echo esc_html(wp_date($format, $next));
						}
						?>
					</td>
					<td><?php echo (int) $count; ?></td>
					<td>
						<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
							<?php Page::form_fields(self::IMPORT, ['api' => $id]); ?>
							<?php submit_button(__('Import now', 'sobre-api-content'), 'secondary small', 'submit', false, ['data-sobre-busy' => __('Import running: it can take a few minutes with many contents or images. Keep this page open.', 'sobre-api-content')]); ?>
						</form>
						<?php if ($count) : ?>
							<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
								<?php Page::form_fields(self::DELETE, ['api' => $id]); ?>
								<button type="submit" class="button-link button-link-delete" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e('Delete for good all the contents imported from this API, with their images?', 'sobre-api-content'); ?>"><?php esc_html_e('Delete the imported contents', 'sobre-api-content'); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e('A manual import runs in the background: you can leave the page. Contents no longer sent by the API are deleted after a complete import; never after an error or an empty answer.', 'sobre-api-content'); ?></p>
		<?php self::on_time(); ?>
		<?php
	}

	/** How to have the imports on time without depending on the visits: three ways, from the simplest. */
	private static function on_time(): void {
		$disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
		$url = site_url('wp-cron.php');
		?>
		<details class="sobre-api-help" id="sobre-api-cron"<?php echo self::late() ? ' open' : ''; ?>>
			<summary><?php esc_html_e('Server cron: imports on time', 'sobre-api-content'); ?></summary>
			<p>
				<?php
				echo esc_html($disabled
					? __('The WordPress cron of this site is disabled (DISABLE_WP_CRON): one of the ways below must call it, or nothing is imported automatically.', 'sobre-api-content')
					: __('The WordPress cron of this site runs when the site gets visits: on a site with few visits, the imports may be late. A server cron makes them on time, on any hosting, shared or dedicated: one of the ways below.', 'sobre-api-content'));
				?>
			</p>
			<ol>
				<li>
					<strong><?php esc_html_e('An online cron service', 'sobre-api-content'); ?></strong>
					<?php esc_html_e('(cron-job.org or another, free): create a job that calls this address every 5 minutes.', 'sobre-api-content'); ?><br>
					<input type="text" class="large-text code" value="<?php echo esc_attr($url); ?>" readonly onfocus="this.select()" aria-label="<?php esc_attr_e('Address of the WordPress cron', 'sobre-api-content'); ?>">
				</li>
				<li>
					<strong><?php esc_html_e('A scheduled task of the host', 'sobre-api-content'); ?></strong>
					<?php esc_html_e('(cPanel, Plesk or the panel of the host, also on shared hosting): every 5 minutes, this command.', 'sobre-api-content'); ?><br>
					<input type="text" class="large-text code" value="<?php echo esc_attr('wget -q -O /dev/null "' . $url . '"'); ?>" readonly onfocus="this.select()" aria-label="<?php esc_attr_e('Command of the scheduled task', 'sobre-api-content'); ?>">
				</li>
				<li>
					<strong><?php esc_html_e('A line in the crontab of the server', 'sobre-api-content'); ?></strong>
					<?php esc_html_e('(with WP-CLI, when you manage the server):', 'sobre-api-content'); ?><br>
					<input type="text" class="large-text code" value="<?php echo esc_attr('*/5 * * * * wp cron event run --due-now --quiet --path=' . untrailingslashit(ABSPATH)); ?>" readonly onfocus="this.select()" aria-label="<?php esc_attr_e('Line of the crontab', 'sobre-api-content'); ?>">
				</li>
			</ol>
			<p class="description"><?php esc_html_e('Once one of them is in place, add define( \'DISABLE_WP_CRON\', true ); to wp-config.php: the visits no longer start the cron, the site is a little faster.', 'sobre-api-content'); ?></p>
		</details>
		<?php
	}

	/** The WordPress cron is disabled, or an automatic import is more than 10 minutes late. */
	private static function late(): bool {
		if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
			return true;
		}
		foreach (array_keys(Settings::apis()) as $id) {
			$next = Cron::next($id);
			if ($next && time() - $next > 10 * MINUTE_IN_SECONDS) {
				return true;
			}
		}

		return false;
	}

	/** One warning, only when it matters, with the way to fix it just below the table. */
	private static function cron_state(array $apis): void {
		if (!$apis || !self::late()) {
			return;
		}
		printf(
			'<div class="notice notice-warning inline"><p>%s <a href="#sobre-api-cron">%s</a></p></div>',
			esc_html(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON
				? __('The WordPress cron is disabled on this site: the automatic imports need a server cron.', 'sobre-api-content')
				: __('An automatic import is late: the WordPress cron only runs when the site gets visits.', 'sobre-api-content')),
			esc_html__('Set up a server cron', 'sobre-api-content')
		);
	}

	/** "12 created, 3 updated…" with only the counts above zero. */
	public static function summary(array $counts): string {
		$labels = [
			/* translators: %d: number of contents */
			'created' => __('%d created', 'sobre-api-content'),
			/* translators: %d: number of contents */
			'updated' => __('%d updated', 'sobre-api-content'),
			/* translators: %d: number of contents */
			'unchanged' => __('%d unchanged', 'sobre-api-content'),
			/* translators: %d: number of items */
			'skipped' => __('%d skipped (no title)', 'sobre-api-content'),
			/* translators: %d: number of contents */
			'deleted' => __('%d deleted', 'sobre-api-content'),
			/* translators: %d: number of errors */
			'errors' => __('%d errors', 'sobre-api-content'),
		];
		$parts = [];
		foreach ($labels as $key => $label) {
			if (!empty($counts[$key])) {
				$parts[] = sprintf($label, (int) $counts[$key]);
			}
		}

		return $parts ? implode(', ', $parts) : '';
	}

	public static function import(): void {
		Page::can();
		check_admin_referer(self::IMPORT);
		$id = sanitize_key(wp_unslash($_POST['api'] ?? ''));
		if (!Settings::api($id)) {
			Page::back(['tab' => 'imports'], 'missing');
		}
		// In the background when the WordPress cron runs: the page does not wait, no timeout on a long import
		if (empty($_POST['inline']) && Cron::queue($id, 'manual')) {
			Page::back(['tab' => 'imports'], 'queued');
		}
		// WordPress cron disabled, or asked: the import runs in this request, and is no longer waiting
		Cron::dequeue($id);
		Page::back(['tab' => 'imports'], Importer::import($id, 'manual') === null ? 'locked' : 'imported');
	}

	public static function delete(): void {
		Page::can();
		check_admin_referer(self::DELETE);
		$id = sanitize_key(wp_unslash($_POST['api'] ?? ''));
		if (get_transient(Importer::LOCK)) {
			Page::back(['tab' => 'imports'], 'locked');
		}
		Importer::delete($id);
		Page::back(['tab' => 'imports'], 'deleted');
	}
}
