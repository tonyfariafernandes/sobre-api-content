<?php
/**
 * Import history: one entry per run (automatic or manual) with its result and its steps, in one option that is not
 * loaded on every page. The last 50 runs and 300 steps per run are kept. Debug steps only when WP_DEBUG is on.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Log {

	const OPTION = 'sobre_api_content_log';
	const RUNS = 50;
	const STEPS = 300;

	/** Runs being written, saved once at the end: one database write per run instead of one per step. */
	private static $open = [];

	public static function start(string $trigger, string $api_id = ''): string {
		$run = Settings::new_id();
		self::$open[$run] = [
			'started' => time(),
			'finished' => 0,
			'trigger' => $trigger,
			'api' => $api_id,
			'status' => 'running',
			'summary' => [],
			'steps' => [],
		];

		return $run;
	}

	public static function step(string $run, string $level, string $message, array $context = []): void {
		if (!isset(self::$open[$run]) || ($level === 'debug' && !(defined('WP_DEBUG') && WP_DEBUG))) {
			return;
		}
		if (count(self::$open[$run]['steps']) < self::STEPS) {
			self::$open[$run]['steps'][] = ['time' => time(), 'level' => $level, 'message' => $message, 'context' => $context];
		}
	}

	public static function finish(string $run, string $status, array $summary = []): void {
		if (!isset(self::$open[$run])) {
			return;
		}
		$entry = self::$open[$run];
		unset(self::$open[$run]);
		$entry['finished'] = time();
		$entry['status'] = $status;
		$entry['summary'] = $summary;
		$runs = self::runs();
		$runs[$run] = $entry;
		update_option(self::OPTION, array_slice($runs, -self::RUNS, null, true), false);
	}

	/** Saves what a run had written when PHP stops on a fatal error. */
	public static function finish_all(string $message): void {
		foreach (array_keys(self::$open) as $run) {
			self::step($run, 'error', $message);
			self::finish($run, 'error');
		}
	}

	/** Runs, oldest first. */
	public static function runs(): array {
		$runs = get_option(self::OPTION, []);

		return is_array($runs) ? $runs : [];
	}

	public static function clear(): void {
		delete_option(self::OPTION);
	}
}
