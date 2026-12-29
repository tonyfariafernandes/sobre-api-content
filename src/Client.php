<?php
/**
 * Requests to an API: authentication (none, bearer token, OAuth 2 client credentials with the token kept until it
 * expires), parameters, pagination by page number or by token, and the list of items found in the answers.
 * Requests go through wp_safe_remote_get(): addresses of the local network are refused.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Client {

	/** Safety limit when the pagination has no maximum. */
	const MAX_PAGES = 500;
	/** Linked resources asked to the API during one import, at most. */
	const MAX_JOIN_CALLS = 500;

	/** Bearer token of an API, '' when it needs none, or an error. */
	public static function token(string $api_id, array $api) {
		$auth = $api['auth'] ?? 'bearer';
		if ($auth === 'none') {
			return '';
		}
		if ($auth === 'bearer') {
			return ($api['token'] ?? '') !== '' ? $api['token'] : new \WP_Error('sobre_api_token', __('No token saved for this API.', 'sobre-api-content'));
		}
		if (empty($api['client_id']) || empty($api['client_secret']) || empty($api['token_url'])) {
			return new \WP_Error('sobre_api_token', __('The OAuth client ID, secret and token address are needed.', 'sobre-api-content'));
		}
		$cache = 'sobre_api_content_token_' . $api_id;
		$token = get_transient($cache);
		if (is_string($token) && $token !== '') {
			return $token;
		}
		$response = wp_safe_remote_post($api['token_url'], [
			'timeout' => 15,
			'body' => [
				'grant_type' => 'client_credentials',
				'client_id' => $api['client_id'],
				'client_secret' => $api['client_secret'],
			],
		]);
		if (is_wp_error($response)) {
			return $response;
		}
		$body = json_decode(wp_remote_retrieve_body($response), true);
		if (empty($body['access_token']) || !is_string($body['access_token'])) {
			/* translators: %d: HTTP status code */
			return new \WP_Error('sobre_api_token', sprintf(__('The token address gave no access token (HTTP %d).', 'sobre-api-content'), wp_remote_retrieve_response_code($response)));
		}
		// A minute of margin before the expiry announced by the API
		set_transient($cache, $body['access_token'], max(60, (int) ($body['expires_in'] ?? 3600) - 60));

		return $body['access_token'];
	}

	public static function forget_token(string $api_id): void {
		delete_transient('sobre_api_content_token_' . $api_id);
	}

	/** Address of the route with its active parameters, plus the given ones (pagination). */
	public static function url(array $route, array $extra = []): string {
		$query = [];
		foreach ($route['parameters'] ?? [] as $parameter) {
			if (!empty($parameter['enabled']) && $parameter['key'] !== '') {
				$query[$parameter['key']] = $parameter['value'];
			}
		}

		return add_query_arg(array_map('rawurlencode', $query + $extra), $route['url']);
	}

	/** Decoded JSON answer of an address, or an error. */
	public static function get(string $url, string $token) {
		$headers = ['Accept' => 'application/json'];
		if ($token !== '') {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$response = wp_safe_remote_get($url, ['timeout' => 30, 'headers' => $headers]);
		$code = (int) wp_remote_retrieve_response_code($response);
		// Too many requests (Airtable: 5 per second): one more try after the wait asked by the API, 30 seconds at most
		if ($code === 429) {
			sleep(min(30, max(1, (int) wp_remote_retrieve_header($response, 'retry-after'))));
			$response = wp_safe_remote_get($url, ['timeout' => 30, 'headers' => $headers]);
			$code = (int) wp_remote_retrieve_response_code($response);
		}
		if (is_wp_error($response)) {
			return $response;
		}
		if ($code === 429) {
			return new \WP_Error('sobre_api_quota', __('The API refuses the requests: quota or rate limit exceeded (HTTP 429). Nothing was deleted; the import will be tried again at the next turn.', 'sobre-api-content'), ['status' => $code]);
		}
		if ($code !== 200) {
			/* translators: %d: HTTP status code */
			return new \WP_Error('sobre_api_http', sprintf(__('The API answered with the HTTP code %d.', 'sobre-api-content'), $code), ['status' => $code]);
		}
		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (!is_array($data)) {
			return new \WP_Error('sobre_api_json', __('The answer of the API is not valid JSON.', 'sobre-api-content'));
		}

		return $data;
	}

	/** First page of a route, for the test and the mapping screen. */
	public static function first_page(string $api_id, array $api, array $route) {
		$token = self::token($api_id, $api);
		if (is_wp_error($token)) {
			return $token;
		}
		$extra = ($route['pagination']['type'] ?? 'none') === 'page' ? [$route['pagination']['param'] => $route['pagination']['start']] : [];

		return self::get(self::url($route, $extra), $token);
	}

	/**
	 * All the items of a route, every page included, or an error (nothing is imported from an incomplete list).
	 * A page identical to the previous one means the API ignores the parameter of the page or token: the import
	 * stops there with a warning, and $complete is set to false so that no content is deleted.
	 */
	public static function items(string $api_id, array $api, array $route, string $run, ?bool &$complete = null) {
		$complete = true;
		$token = self::token($api_id, $api);
		if (is_wp_error($token)) {
			return $token;
		}
		$pagination = $route['pagination'] ?? ['type' => 'none'];
		$type = $pagination['type'] ?? 'none';
		$max = (int) ($pagination['max'] ?? 0) ?: self::MAX_PAGES;
		$page = (int) ($pagination['start'] ?? 1);
		$next = null;
		$previous = '';
		$items = [];
		for ($count = 1; $count <= $max; $count++) {
			$extra = [];
			if ($type === 'page') {
				$extra[$pagination['param']] = $page;
			} elseif ($type === 'token' && $next !== null) {
				$extra[$pagination['param']] = $next;
			}
			$url = self::url($route, $extra);
			$data = self::get($url, $token);
			if (is_wp_error($data)) {
				return $data;
			}
			$found = self::list($data, $route['items_path'] ?? '');
			Log::step($run, 'debug', sprintf('Page %d: %d items', $count, count($found)), ['url' => self::hide_secrets($url, $route)]);
			if (!$found) {
				break;
			}
			// Compared by their identifiers (else their titles): the addresses of images change at each request (Airtable),
			// so two identical pages never have exactly the same content
			$hash = md5((string) wp_json_encode(array_map(function ($item) use ($route) {
				$path = ($route['key_path'] ?? '') !== '' ? $route['key_path'] : ($route['title_path'] ?? '');
				return is_array($item) && $path !== '' ? self::value($item, $path) : $item;
			}, $found)));
			if ($hash === $previous) {
				/* translators: 1: route name, 2: number of the page, 3: number of the previous page, 4: name of the parameter */
				Log::step($run, 'warning', sprintf(__('Route "%1$s": page %2$d is the same as page %3$d, the API ignores the parameter "%4$s". Check the parameter of the page or token (offset for Airtable). The import stops here and no content is deleted.', 'sobre-api-content'), $route['name'] ?? '', $count, $count - 1, $pagination['param'] ?? ''));
				$complete = false;
				break;
			}
			$previous = $hash;
			$items = array_merge($items, $found);
			if ($type === 'page') {
				$page++;
			} elseif ($type === 'token') {
				$token_value = self::value($data, $pagination['token_path'] ?? 'offset');
				if (!is_scalar($token_value) || (string) $token_value === '' || (string) $token_value === (string) $next) {
					break;
				}
				$next = (string) $token_value;
			} else {
				break;
			}
		}

		return $items;
	}

	/**
	 * An item with its linked resources: for each line of the route ("client", path customer_id, address
	 * https://api.example.com/customers/{id}), the resource of the identifier read in the item is asked to the API and
	 * nested under @client (a list of identifiers gives a list of resources). Nothing is flattened: the mapping reads
	 * @client.name, which cannot collide with a field of the API. Each resource is asked once per import ($cache), and
	 * at most MAX_JOIN_CALLS times in all ($calls); a resource that cannot be read is left empty, with a warning.
	 */
	public static function with_joins(array $item, array $route, string $api_id, array $api, string $run, array &$cache, int &$calls): array {
		foreach ($route['joins'] ?? [] as $join) {
			if (!Settings::join_url_ok($join['url'], $route['url'])) {
				continue;
			}
			$value = self::value($item, $join['path']);
			$ids = is_array($value) && self::is_list($value) ? $value : [$value];
			$found = [];
			foreach ($ids as $id) {
				if (!is_scalar($id) || is_bool($id) || (string) $id === '' || strlen((string) $id) > 200) {
					continue;
				}
				$key = $join['name'] . '|' . $id;
				if (!array_key_exists($key, $cache)) {
					$cache[$key] = null;
					if ($calls >= self::MAX_JOIN_CALLS) {
						if ($calls++ === self::MAX_JOIN_CALLS) {
							/* translators: %d: maximum number of calls */
							Log::step($run, 'warning', sprintf(__('Linked resources: limit of %d calls reached for this import, the next ones are left empty.', 'sobre-api-content'), self::MAX_JOIN_CALLS));
						}
						continue;
					}
					$calls++;
					$token = self::token($api_id, $api);
					// The identifier is encoded: "../admin" or "?x=" cannot change the address
					$url = str_replace('{id}', rawurlencode((string) $id), $join['url']);
					$data = is_wp_error($token) ? $token : self::get($url, $token);
					if (is_wp_error($data)) {
						/* translators: 1: name of the linked resource, 2: identifier, 3: error message */
						Log::step($run, 'warning', sprintf(__('Linked resource "%1$s" %2$s not read: %3$s', 'sobre-api-content'), $join['name'], (string) $id, $data->get_error_message()));
					} else {
						$cache[$key] = $data;
					}
				}
				if ($cache[$key] !== null) {
					$found[] = $cache[$key];
				}
			}
			$item['@' . $join['name']] = is_array($value) && self::is_list($value) ? $found : ($found[0] ?? null);
		}

		return $item;
	}

	/** The list of items of an answer: at the given path, else the answer itself or a usual key (data, records, items, results). */
	public static function list(array $data, string $path = ''): array {
		if ($path !== '') {
			$found = self::value($data, $path);

			return is_array($found) && self::is_list($found) ? $found : [];
		}
		if (self::is_list($data)) {
			return $data;
		}
		foreach (['data', 'records', 'items', 'results'] as $key) {
			if (isset($data[$key]) && is_array($data[$key]) && self::is_list($data[$key])) {
				return $data[$key];
			}
		}

		return [];
	}

	/** Path of the list of items in an answer, as found by list() when no path is given: for the mapping screen. */
	public static function list_path(array $data): string {
		if (self::is_list($data)) {
			return '';
		}
		foreach (['data', 'records', 'items', 'results'] as $key) {
			if (isset($data[$key]) && is_array($data[$key]) && self::is_list($data[$key])) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Value at a dotted path (fields.Name), or null. In a list of objects, a key is read in its first entry:
	 * fields.Logo.url is the address of the first logo of the item (fields.Logo.1.url, the second one).
	 */
	public static function value($data, string $path) {
		if ($path === '') {
			return null;
		}
		foreach (explode('.', $path) as $key) {
			if (is_array($data) && array_key_exists($key, $data)) {
				$data = $data[$key];
			} elseif (is_array($data) && $data && self::is_list($data) && is_array($data[0]) && array_key_exists($key, $data[0])) {
				$data = $data[0][$key];
			} else {
				return null;
			}
		}

		return $data;
	}

	/** Value of a mapped field: at its path, then at its index when it is a list of values (["a", "b"]). */
	public static function field(array $item, array $field) {
		$value = self::value($item, $field['path']);
		if (isset($field['index']) && is_array($value) && self::is_list($value)) {
			return $value[$field['index']] ?? null;
		}

		return $value;
	}

	public static function is_list(array $data): bool {
		return $data === [] || array_keys($data) === range(0, count($data) - 1);
	}

	/**
	 * Base and table of an Airtable route (https://api.airtable.com/v0/<base>/<table>), or null for another API.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function airtable_table(string $url): ?array {
		$parts = wp_parse_url($url);
		if (strtolower($parts['host'] ?? '') !== 'api.airtable.com' || !preg_match('#^/v0/(app[A-Za-z0-9]+)/([^/]+)/?$#', $parts['path'] ?? '', $m)) {
			return null;
		}

		return [$m[1], rawurldecode($m[2])];
	}

	/**
	 * Columns of an Airtable table, from the schema of its base (the token needs schema.bases:read): name => type, even
	 * the columns empty in every record. Null for another API, an error when the schema cannot be read.
	 */
	public static function airtable_fields(string $api_id, array $api, array $route) {
		$table = self::airtable_table($route['url'] ?? '');
		if (!$table) {
			return null;
		}
		$token = self::token($api_id, $api);
		if (is_wp_error($token)) {
			return $token;
		}
		$data = self::get('https://api.airtable.com/v0/meta/bases/' . rawurlencode($table[0]) . '/tables', $token);
		if (is_wp_error($data)) {
			return $data;
		}
		foreach ((array) ($data['tables'] ?? []) as $found) {
			if (is_array($found) && in_array($table[1], [$found['id'] ?? '', $found['name'] ?? ''], true)) {
				$fields = [];
				foreach ((array) ($found['fields'] ?? []) as $field) {
					if (is_array($field) && isset($field['name']) && is_string($field['name'])) {
						$fields[$field['name']] = (string) ($field['type'] ?? '');
					}
				}

				return $fields;
			}
		}

		return new \WP_Error('sobre_api_schema', __('Table not found in the schema of the base.', 'sobre-api-content'));
	}

	/** Paths of the columns of an Airtable table, in the shape of its records (fields.Name; fields.Photos.url for attachments). */
	public static function airtable_paths(array $fields): array {
		$paths = [];
		foreach ($fields as $name => $type) {
			$path = 'fields.' . $name;
			if ($type === 'multipleAttachments') {
				$paths[$path] = ['list', ''];
				foreach (['url', 'id', 'filename'] as $key) {
					$paths[$path . '.' . $key] = ['text', ''];
				}
			} elseif (in_array($type, ['multipleRecordLinks', 'multipleSelects', 'multipleLookupValues', 'multipleCollaborators'], true)) {
				$paths[$path] = ['list', ''];
			} else {
				$paths[$path] = [in_array($type, ['number', 'currency', 'percent', 'rating', 'autoNumber', 'count', 'duration'], true) ? 'number' : 'text', ''];
			}
		}

		return $paths;
	}

	/**
	 * One example item made from the items of a page: the first one, completed with the keys found only in the next ones
	 * (an API that leaves out the empty fields), objects merged level by level, a list kept from the first item that has
	 * one that is not empty. For the mapping screen.
	 */
	public static function merged(array $items, int $max = 100): array {
		$merge = function ($a, $b) use (&$merge) {
			if (!is_array($a) || !is_array($b) || self::is_list($a) || self::is_list($b)) {
				return ($a === null || $a === '' || $a === []) ? $b : $a;
			}
			foreach ($b as $key => $value) {
				$a[$key] = array_key_exists($key, $a) ? $merge($a[$key], $value) : $value;
			}

			return $a;
		};
		$example = [];
		foreach (array_slice($items, 0, $max) as $item) {
			if (is_array($item)) {
				$example = $merge($example, $item);
			}
		}

		return $example;
	}

	/** Long texts cut and long lists reduced, to show an example readable on screen. */
	public static function shorten($data, int $depth = 0) {
		if (is_string($data)) {
			return mb_strlen($data) > 120 ? mb_substr($data, 0, 120) . '…' : $data;
		}
		if (!is_array($data) || $depth > 8) {
			return $data;
		}
		$list = self::is_list($data);
		$out = [];
		foreach ($list ? array_slice($data, 0, 3) : $data as $key => $value) {
			$out[$key] = self::shorten($value, $depth + 1);
		}
		if ($list && count($data) > 3) {
			/* translators: %d: number of other entries */
			$out[] = sprintf(__('… %d more', 'sobre-api-content'), count($data) - 3);
		}

		return $out;
	}

	/**
	 * Paths of all the items of a page, for the mapping screen: some APIs leave out the empty fields (Airtable), so a
	 * field missing from the first item may be in the next ones. Each path keeps the first non-empty example found.
	 */
	public static function paths_of(array $items, int $max = 100): array {
		$paths = [];
		foreach (array_slice($items, 0, $max) as $item) {
			foreach (is_array($item) ? self::paths($item) : [] as $path => $info) {
				if (!isset($paths[$path]) || ($paths[$path][1] === '' && $info[1] !== '')) {
					$paths[$path] = $info;
				}
			}
		}

		return $paths;
	}

	/** Paths of an item with a sample value, for the mapping screen: path => [type, sample]. The keys of a list of objects are shown without the number of the entry (see value()). */
	public static function paths($data, string $prefix = '', int $depth = 0): array {
		$paths = [];
		if (!is_array($data) || $depth > 6) {
			return $paths;
		}
		foreach ($data as $key => $value) {
			$path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
			if (is_array($value)) {
				$list = self::is_list($value);
				$paths[$path] = [$list ? 'list' : 'object', $list ? sprintf('%d', count($value)) : ''];
				if (!$list) {
					$paths += self::paths($value, $path, $depth + 1);
				} elseif ($value && is_array($value[0])) {
					// The first entry shows the shape of a list of objects
					$paths += self::paths($value[0], $path, $depth + 1);
				}
				continue;
			}
			$type = is_bool($value) ? 'boolean' : (is_int($value) || is_float($value) ? 'number' : (is_null($value) ? 'null' : 'text'));
			$sample = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
			$paths[$path] = [$type, mb_strlen($sample) > 80 ? mb_substr($sample, 0, 80) . '…' : $sample];
		}

		return $paths;
	}

	/** Address for the history, with the values of the parameters named like secrets hidden. */
	private static function hide_secrets(string $url, array $route): string {
		foreach ($route['parameters'] ?? [] as $parameter) {
			if (preg_match('/key|token|secret|password|auth/i', $parameter['key']) && $parameter['value'] !== '') {
				$url = str_replace(rawurlencode($parameter['value']), '***', $url);
			}
		}

		return $url;
	}
}
