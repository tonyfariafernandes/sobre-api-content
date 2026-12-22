<?php
/**
 * Test of Tools > Site Health: the automatic imports run on time. It warns when one is more than 30 minutes late
 * (the WordPress cron only runs when the site gets visits), or when the WordPress cron is disabled and no import
 * has run for twice the frequency of an API (no server cron in its place).
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Health {

	public function __construct() {
		add_filter('site_status_tests', [self::class, 'register']);
	}

	public static function register(array $tests): array {
		$tests['direct']['sobre_api_content'] = ['label' => __('Automatic imports of Sobre API Content', 'sobre-api-content'), 'test' => [self::class, 'test']];

		return $tests;
	}

	/** APIs late: name => late since (timestamp). */
	public static function late(): array {
		$late = [];
		$disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
		foreach (Settings::apis() as $id => $api) {
			$interval = Settings::interval($api);
			if (!$interval) {
				continue;
			}
			$next = Cron::next($id);
			$last = (int) (Settings::status($id)['time'] ?? 0);
			if ($next && time() - $next > 30 * MINUTE_IN_SECONDS) {
				$late[$api['name']] = $next;
			} elseif ($disabled && $last && time() - $last > 2 * $interval) {
				$late[$api['name']] = $last + $interval;
			}
		}

		return $late;
	}

	public static function test(): array {
		$late = self::late();
		$result = [
			'label' => __('The automatic imports of Sobre API Content run on time', 'sobre-api-content'),
			'status' => 'good',
			'badge' => ['label' => __('Performance', 'sobre-api-content'), 'color' => 'blue'],
			'description' => '<p>' . esc_html__('Each API is imported at its frequency.', 'sobre-api-content') . '</p>',
			'actions' => '',
			'test' => 'sobre_api_content',
		];
		if (!$late) {
			return $result;
		}
		$result['label'] = __('Automatic imports of Sobre API Content are late', 'sobre-api-content');
		$result['status'] = 'recommended';
		$result['description'] = '<p>' . esc_html(sprintf(
			/* translators: %s: names of the APIs */
			__('Late: %s. The WordPress cron only runs when the site gets visits, or not at all when it is disabled. A server cron, a scheduled task of the host or an online cron service calling wp-cron.php every 5 minutes keeps the imports on time.', 'sobre-api-content'),
			implode(', ', array_keys($late))
		)) . '</p>';
		$result['actions'] = sprintf('<p><a href="%s">%s</a></p>', esc_url(admin_url('tools.php?page=sobre-api-content&tab=imports#sobre-api-cron')), esc_html__('See how in Tools > Sobre API Content', 'sobre-api-content'));

		return $result;
	}
}
