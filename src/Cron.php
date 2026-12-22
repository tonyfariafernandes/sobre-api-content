<?php
/**
 * Schedule: one WordPress cron event per API, at its own frequency. After every import of an API, manual or
 * automatic, its next one is set at that time plus its frequency (an import at 18:10 every 20 minutes: next at
 * 18:30). When another import is running, it is tried again 5 minutes later. The events are recreated each time
 * the APIs are saved, and when one is missing.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Cron {

	const HOOK = 'sobre_api_content_import';
	const NOW = 'sobre_api_content_import_now';

	public function __construct() {
		add_filter('cron_schedules', [self::class, 'schedules']);
		add_action(self::HOOK, [self::class, 'run']);
		add_action(self::NOW, [self::class, 'run_now'], 10, 2);
		// A lost event is put back as soon as an administrator opens the admin
		add_action('admin_init', [self::class, 'ensure']);
	}

	public static function schedules(array $schedules): array {
		$schedules['sobre_api_content_20min'] = ['interval' => 1200, 'display' => __('Every 20 minutes', 'sobre-api-content')];
		$schedules['sobre_api_content_8h'] = ['interval' => 28800, 'display' => __('Three times a day', 'sobre-api-content')];
		$schedules['sobre_api_content_monthly'] = ['interval' => 2592000, 'display' => __('Once a month', 'sobre-api-content')];

		return $schedules;
	}

	/** Events of all the APIs, from their last import. */
	public static function reschedule(): void {
		self::unschedule();
		foreach (Settings::apis() as $id => $api) {
			self::schedule($id, $api, (int) (Settings::status($id)['time'] ?? 0));
		}
	}

	/** Event of an API: at the given time plus its frequency, or in a minute when that time is past. */
	public static function schedule(string $api_id, array $api, int $from): void {
		wp_clear_scheduled_hook(self::HOOK, [$api_id]);
		$interval = Settings::interval($api);
		if (!$interval) {
			return;
		}
		// The custom schedules must be known when scheduling (activation runs before the filter is added)
		add_filter('cron_schedules', [self::class, 'schedules']);
		wp_schedule_event(max($from + $interval, time() + 60), $api['frequency'], self::HOOK, [$api_id]);
	}

	public static function unschedule(): void {
		wp_unschedule_hook(self::HOOK);
	}

	/** Deactivation: no event left. */
	public static function deactivate(): void {
		wp_unschedule_hook(self::HOOK);
		wp_unschedule_hook(self::NOW);
	}

	/**
	 * Import in the background, through the WordPress cron started at once: the page that asks for it does not wait
	 * (no timeout of the web server on a long import). Returns false when the WordPress cron is disabled: the import
	 * then waits for the server cron. An import already waiting is not asked twice.
	 */
	public static function queue(string $api_id, string $trigger): bool {
		if (!self::queued($api_id)) {
			wp_schedule_single_event(time() - 1, self::NOW, [$api_id, $trigger]);
		}
		if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
			return false;
		}
		spawn_cron();

		return true;
	}

	/** An import of this API is waiting to start in the background. */
	public static function queued(string $api_id): bool {
		return self::waiting_since($api_id) > 0;
	}

	/** Since when an import of this API waits to start, or 0. */
	public static function waiting_since(string $api_id): int {
		$since = 0;
		foreach (['manual', 'webhook'] as $trigger) {
			$time = (int) wp_next_scheduled(self::NOW, [$api_id, $trigger]);
			$since = $time && (!$since || $time < $since) ? $time : $since;
		}

		return $since;
	}

	/** The waiting imports of this API are dropped (it is imported at once instead). */
	public static function dequeue(string $api_id): void {
		foreach (['manual', 'webhook'] as $trigger) {
			wp_clear_scheduled_hook(self::NOW, [$api_id, $trigger]);
		}
	}

	public static function run_now($api_id = '', $trigger = 'manual'): void {
		if (!Settings::api((string) $api_id)) {
			return;
		}
		if (Importer::import((string) $api_id, in_array($trigger, ['manual', 'webhook'], true) ? $trigger : 'manual') === null) {
			wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, self::NOW, [$api_id, $trigger]);
		}
	}

	/** Time of the next automatic import of an API, 0 when disabled. */
	public static function next(string $api_id): int {
		return (int) wp_next_scheduled(self::HOOK, [$api_id]);
	}

	/** An enabled API without event gets it back (lost schedule after a migration, a clean-up plugin…). */
	public static function ensure(): void {
		foreach (Settings::apis() as $id => $api) {
			if (Settings::interval($api) && !self::next($id)) {
				self::schedule($id, $api, (int) (Settings::status($id)['time'] ?? 0));
			}
		}
	}

	public static function run($api_id = ''): void {
		$api = Settings::api((string) $api_id);
		if (!$api || !Settings::interval($api)) {
			return;
		}
		if (Importer::import((string) $api_id, 'cron') === null) {
			// Another import was running: again in 5 minutes rather than at the next turn
			wp_clear_scheduled_hook(self::HOOK, [$api_id]);
			wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, $api['frequency'], self::HOOK, [$api_id]);
		}
	}
}
