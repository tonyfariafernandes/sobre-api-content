<?php
/**
 * History tab: the last 50 imports, newest first, with their result and their steps (in a native details block).
 */

namespace Sobre\ApiContent\Admin;

use Sobre\ApiContent\Log;
use Sobre\ApiContent\Settings;

defined('ABSPATH') || exit;

final class History {

	const CLEAR = 'sobre_api_content_clear_log';
	const DOWNLOAD = 'sobre_api_content_download_log';

	public static function hooks(): void {
		add_action('admin_post_' . self::CLEAR, [self::class, 'clear']);
		add_action('admin_post_' . self::DOWNLOAD, [self::class, 'download']);
	}

	public static function render(): void {
		$runs = array_reverse(Log::runs(), true);
		$format = get_option('date_format') . ' ' . get_option('time_format');
		$triggers = ['cron' => __('Automatic', 'sobre-api-content'), 'manual' => __('Manual', 'sobre-api-content')];
		$statuses = [
			'success' => __('Success', 'sobre-api-content'),
			'error' => __('With errors', 'sobre-api-content'),
			'skipped' => __('Skipped', 'sobre-api-content'),
			'running' => __('Interrupted', 'sobre-api-content'),
		];
		?>
		<h2><?php esc_html_e('Last imports', 'sobre-api-content'); ?></h2>
		<?php if (!$runs) : ?>
			<p><?php esc_html_e('No import yet.', 'sobre-api-content'); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e('Date', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('API', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Trigger', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Result', 'sobre-api-content'); ?></th>
				<th scope="col"><?php esc_html_e('Log', 'sobre-api-content'); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ($runs as $run_id => $run) : ?>
				<?php $api = Settings::api((string) ($run['api'] ?? '')); ?>
				<tr>
					<td><?php echo esc_html(wp_date($format, (int) $run['started'])); ?></td>
					<td><?php echo esc_html($api['name'] ?? __('(deleted API)', 'sobre-api-content')); ?></td>
					<td><?php echo esc_html($triggers[$run['trigger']] ?? $run['trigger']); ?></td>
					<td>
						<strong><?php echo esc_html($statuses[$run['status']] ?? $run['status']); ?></strong>
						<?php echo esc_html(Imports::summary((array) $run['summary'])); ?>
						<?php
						// Errors and warnings are shown at once, not only in the details
						$problems = array_slice(array_filter((array) $run['steps'], function ($step) {
							return in_array($step['level'], ['error', 'warning'], true);
						}), 0, 3);
						foreach ($problems as $step) {
							printf('<br><span style="color: %s;">%s</span>', $step['level'] === 'error' ? '#b32d2e' : '#996800', esc_html($step['message']));
						}
						?>
						<?php if (!empty($run['steps'])) : ?>
							<details>
								<summary>
									<?php
									/* translators: %d: number of steps */
									echo esc_html(sprintf(_n('%d step', '%d steps', count($run['steps']), 'sobre-api-content'), count($run['steps'])));
									?>
								</summary>
								<ul>
									<?php foreach ($run['steps'] as $step) : ?>
										<li>
											<code><?php echo esc_html(wp_date(get_option('time_format') . ':s', (int) $step['time'])); ?></code>
											<?php echo $step['level'] === 'error' ? '<strong>' : ''; ?><?php echo esc_html($step['message']); ?><?php echo $step['level'] === 'error' ? '</strong>' : ''; ?>
											<?php if (!empty($step['context'])) : ?>
												<code><?php echo esc_html(wp_json_encode($step['context'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></code>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</details>
						<?php endif; ?>
					</td>
					<td><a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . self::DOWNLOAD . '&run=' . rawurlencode((string) $run_id)), self::DOWNLOAD)); ?>"><?php esc_html_e('Download (.txt)', 'sobre-api-content'); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php Page::form_fields(self::CLEAR); ?>
			<p><?php submit_button(__('Clear the history', 'sobre-api-content'), 'secondary', 'submit', false); ?></p>
		</form>
		<?php
	}

	/** One import as a text file, to keep it or send it. */
	public static function download(): void {
		Page::can();
		check_admin_referer(self::DOWNLOAD);
		$id = sanitize_key(wp_unslash($_GET['run'] ?? ''));
		$run = Log::runs()[$id] ?? null;
		if (!$run) {
			wp_die(esc_html__('This import is no longer in the history.', 'sobre-api-content'), 404);
		}
		$api = Settings::api((string) $run['api']);
		$format = 'Y-m-d H:i:s';
		$lines = [
			'Sobre API Content',
			'API: ' . ($api['name'] ?? $run['api']),
			'Trigger: ' . $run['trigger'],
			'Status: ' . $run['status'],
			'Started: ' . wp_date($format, (int) $run['started']),
			'Finished: ' . ($run['finished'] ? wp_date($format, (int) $run['finished']) : '-'),
			'Summary: ' . wp_json_encode($run['summary']),
			'',
		];
		foreach ((array) $run['steps'] as $step) {
			$lines[] = sprintf('[%s] %s %s%s', wp_date($format, (int) $step['time']), strtoupper($step['level']), $step['message'], $step['context'] ? ' ' . wp_json_encode($step['context'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '');
		}
		nocache_headers();
		header('Content-Type: text/plain; charset=utf-8');
		header('Content-Disposition: attachment; filename="sobre-api-content-' . gmdate('Ymd-His', (int) $run['started']) . '.txt"');
		echo implode("\n", $lines); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text file, not HTML
		exit;
	}

	public static function clear(): void {
		Page::can();
		check_admin_referer(self::CLEAR);
		Log::clear();
		Page::back(['tab' => 'history'], 'cleared');
	}
}
