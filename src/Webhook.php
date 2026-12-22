<?php
/**
 * Secret address of an API: /wp-json/sobre-api-content/v1/import/<API>?key=<key> (GET or POST, or the key in the
 * X-Sobre-Key header) starts its import in the background and answers at once (202). For an Airtable automation
 * ("When a record is updated" then a webhook) or any external cron. Off by default, one key per API, compared in
 * constant time; a wrong key gets a 401 and nothing else.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Webhook {

	const REST = 'sobre-api-content/v1';

	public function __construct() {
		add_action('rest_api_init', [self::class, 'routes']);
	}

	public static function routes(): void {
		register_rest_route(self::REST, '/import/(?P<api>[a-z0-9]+)', [
			'methods' => ['GET', 'POST'],
			'callback' => [self::class, 'import'],
			'permission_callback' => [self::class, 'allowed'],
			'args' => ['api' => ['sanitize_callback' => 'sanitize_key']],
		]);
	}

	/** The API exists, has its secret address turned on, and the key is the right one. */
	public static function allowed(\WP_REST_Request $request): bool {
		$api = Settings::api((string) $request['api']);
		$key = (string) ($request->get_header('x_sobre_key') ?: $request->get_param('key'));

		return $api && !empty($api['webhook']) && ($api['webhook_key'] ?? '') !== '' && $key !== '' && hash_equals($api['webhook_key'], $key);
	}

	public static function import(\WP_REST_Request $request): \WP_REST_Response {
		$api_id = (string) $request['api'];
		$waiting = Cron::queued($api_id);
		$started = Cron::queue($api_id, 'webhook');

		return new \WP_REST_Response([
			'queued' => true,
			'already_waiting' => $waiting,
			'starts' => $started ? 'now' : 'next server cron',
		], 202);
	}

	/** Secret address of an API, with its key. */
	public static function url(string $api_id, array $api): string {
		return add_query_arg('key', $api['webhook_key'] ?? '', rest_url(self::REST . '/import/' . $api_id));
	}
}
