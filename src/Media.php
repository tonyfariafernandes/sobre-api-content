<?php
/**
 * Images of the imported posts: each image belongs to its post (one file per post and per field), keeps its
 * attachment ID when its file is replaced, and is deleted with its post.
 * An image is downloaded again only when its identity changes: the value of the field chosen as image identifier,
 * else the id next to its address (Airtable: Logo.id next to Logo.url), else its address without query string.
 * So the addresses that change at each request (Airtable, signed addresses) do not download the image again.
 * Only real images are kept (JPEG, PNG, GIF, WebP, AVIF), checked on the file itself. No intermediate sizes by
 * default (filter sobre_api_content_image_sizes), to keep imports light.
 */

namespace Sobre\ApiContent;

defined('ABSPATH') || exit;

final class Media {

	const IMAGE = '_sobre_api_image';
	const POST = '_sobre_api_post';

	const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif'];
	const SVG = 'image/svg+xml';

	/** A document is being downloaded (type File): the check of the file is the one of documents, not of images. */
	private static bool $documents = false;

	public function __construct() {
		add_action('before_delete_post', [self::class, 'delete_for_post']);
	}

	/** What tells that the image of an item is still the same one, or '' without image. */
	public static function identity(array $item, array $field): string {
		$url = self::url(Client::field($item, $field));
		if ($url === '') {
			return '';
		}
		$key = $field['image_key'] ?? '';
		if ($key === '' && substr($field['path'], -4) === '.url') {
			$key = substr($field['path'], 0, -4) . '.id';
		}
		$identity = $key !== '' ? Client::value($item, $key) : null;

		return is_scalar($identity) && (string) $identity !== '' ? 'id:' . $identity : self::canonical($url);
	}

	/** Featured image of a post. Returns false when the image could not be downloaded. */
	public static function featured(int $post_id, array $item, array $field, string $run): bool {
		$url = self::url(Client::field($item, $field));
		$current = (int) get_post_thumbnail_id($post_id);
		if ($url === '') {
			$fallback = self::fallback($field);
			if ($fallback !== $current) {
				self::drop($post_id, $current);
				$fallback ? set_post_thumbnail($post_id, $fallback) : delete_post_thumbnail($post_id);
			}

			return true;
		}
		$id = self::sync($post_id, $current, $url, self::identity($item, $field), $run);
		if ($id && $id !== $current) {
			set_post_thumbnail($post_id, $id);
		}

		return (bool) $id;
	}

	/** Image field: its address in the field, and the attachment ID in <key>_attachment_id when it is in the Media Library. */
	public static function field(int $post_id, array $item, array $field, string $run): bool {
		$key = $field['key'];
		$url = self::url(Client::field($item, $field));
		$current = (int) get_post_meta($post_id, $key . '_attachment_id', true);
		if ($url === '' || empty($field['library'])) {
			$fallback = $url === '' ? self::fallback($field) : 0;
			if ($current !== $fallback) {
				self::drop($post_id, $current);
			}
			$url = $fallback ? (string) wp_get_attachment_url($fallback) : $url;
			$url === '' ? delete_post_meta($post_id, $key) : update_post_meta($post_id, $key, $url);
			$fallback ? update_post_meta($post_id, $key . '_attachment_id', $fallback) : delete_post_meta($post_id, $key . '_attachment_id');

			return true;
		}
		$id = self::sync($post_id, $current, $url, self::identity($item, $field), $run);
		if ($id) {
			update_post_meta($post_id, $key, (string) wp_get_attachment_url($id));
			update_post_meta($post_id, $key . '_attachment_id', $id);
		}

		return (bool) $id;
	}

	/** Attachment of the post for this address: kept, replaced in place or created. 0 on failure. */
	private static function sync(int $post_id, int $current, string $url, string $identity, string $run): int {
		if ($current && (int) get_post_meta($current, self::POST, true) === $post_id) {
			if (get_post_meta($current, self::IMAGE, true) === $identity) {
				return $current;
			}

			return self::replace($current, $url, $identity, $run) ? $current : 0;
		}

		return self::create($post_id, $url, $identity, $run);
	}

	private static function create(int $post_id, string $url, string $identity, string $run): int {
		$file = self::download($url, $run);
		if (!$file) {
			return 0;
		}
		[$tmp, $extension] = $file;
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$name = sanitize_file_name(pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME)) ?: 'image';
		$title = get_the_title($post_id);
		$id = self::without_sizes(function () use ($tmp, $name, $extension, $post_id, $title) {
			return self::with_svg($extension, function () use ($tmp, $name, $extension, $post_id, $title) {
				return media_handle_sideload(['name' => $name . '.' . $extension, 'tmp_name' => $tmp], $post_id, $title);
			});
		});
		if (is_wp_error($id)) {
			wp_delete_file($tmp);
			Log::step($run, 'error', $id->get_error_message(), ['url' => self::canonical($url)]);

			return 0;
		}
		update_post_meta($id, self::IMAGE, $identity);
		update_post_meta($id, self::POST, $post_id);
		update_post_meta($id, '_wp_attachment_image_alt', wp_slash($title));

		return (int) $id;
	}

	/** New file for the same attachment: the old file and its sizes are deleted, the ID stays. */
	private static function replace(int $id, string $url, string $identity, string $run): bool {
		$old = get_attached_file($id);
		if (!$old) {
			return false;
		}
		$file = self::download($url, $run);
		if (!$file) {
			return false;
		}
		[$tmp, $extension] = $file;
		$meta = wp_get_attachment_metadata($id);
		$backup = get_post_meta($id, '_wp_attachment_backup_sizes', true);
		wp_delete_attachment_files($id, is_array($meta) ? $meta : [], is_array($backup) ? $backup : [], $old);
		$dir = dirname($old);
		$base = preg_replace('/-scaled$/', '', pathinfo($old, PATHINFO_FILENAME));
		$target = $dir . '/' . wp_unique_filename($dir, $base . '.' . $extension);
		$moved = copy($tmp, $target);
		wp_delete_file($tmp);
		if (!$moved) {
			Log::step($run, 'error', __('The new image file could not be written.', 'sobre-api-content'), ['url' => self::canonical($url)]);

			return false;
		}
		$stat = stat($dir);
		chmod($target, $stat ? ($stat['mode'] & 0000666) : 0644); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- same rights as an upload
		update_attached_file($id, $target);
		$type = wp_check_filetype('file.' . $extension);
		wp_update_post(['ID' => $id, 'post_mime_type' => $extension === 'svg' ? self::SVG : (string) ($type['type'] ?: array_search($extension, self::TYPES, true))]);
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$data = self::without_sizes(function () use ($id, $target) {
			return wp_generate_attachment_metadata($id, $target);
		});
		wp_update_attachment_metadata($id, $data);
		update_post_meta($id, self::IMAGE, $identity);
		clean_attachment_cache($id);

		return true;
	}

	/** Downloaded image: [temporary file, extension of its real type], or null. */
	private static function download(string $url, string $run): ?array {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = download_url($url, 30);
		if (is_wp_error($tmp)) {
			Log::step($run, 'error', $tmp->get_error_message(), ['url' => self::canonical($url)]);

			return null;
		}
		if (self::$documents) {
			$extension = self::document_type($tmp);
			if ($extension === '') {
				wp_delete_file($tmp);
				Log::step($run, 'error', __('The file is not a document accepted by the Media Library (PDF, Word, Excel, PowerPoint, OpenDocument, text).', 'sobre-api-content'), ['url' => self::canonical($url)]);

				return null;
			}

			return [$tmp, $extension];
		}
		$mime = wp_get_image_mime($tmp);
		if (isset(self::TYPES[$mime])) {
			return [$tmp, self::TYPES[$mime]];
		}
		// An SVG: kept only once cleaned (it may hold scripts), and written back cleaned
		$content = (string) file_get_contents($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temporary file
		if (self::is_svg($content)) {
			$clean = self::sanitize_svg($content);
			if ($clean === null) {
				wp_delete_file($tmp);
				Log::step($run, 'error', __('SVG not imported: no SVG cleaner is available. Activate Sobre Utilities or Safe SVG, or plug one with the filter sobre_api_content_sanitize_svg.', 'sobre-api-content'), ['url' => self::canonical($url)]);

				return null;
			}
			if ($clean === '' || file_put_contents($tmp, $clean) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local temporary file
				wp_delete_file($tmp);
				Log::step($run, 'error', __('SVG not imported: it could not be cleaned safely.', 'sobre-api-content'), ['url' => self::canonical($url)]);

				return null;
			}

			return [$tmp, 'svg'];
		}
		wp_delete_file($tmp);
		Log::step($run, 'error', __('The file is not an image (JPEG, PNG, GIF, WebP, AVIF or SVG).', 'sobre-api-content'), ['url' => self::canonical($url)]);

		return null;
	}

	/** Deletes an attachment if it belongs to this post. */
	private static function drop(int $post_id, int $id): void {
		if ($id && (int) get_post_meta($id, self::POST, true) === $post_id) {
			wp_delete_attachment($id, true);
		}
	}

	/** Fallback image of a field, if it is still an image of the Media Library. */
	private static function fallback(array $field): int {
		$id = (int) ($field['fallback'] ?? 0);

		return $id && wp_attachment_is_image($id) ? $id : 0;
	}

	/** Image address of a value (a text, or the first one of a list), or ''. */
	private static function url($value): string {
		if (is_array($value)) {
			$value = reset($value);
		}
		$url = is_string($value) ? esc_url_raw(trim($value), ['https', 'http']) : '';

		return wp_http_validate_url($url) ? $url : '';
	}

	/** Address without query string nor fragment. */
	private static function canonical(string $url): string {
		$parts = wp_parse_url($url);
		if (empty($parts['host'])) {
			return $url;
		}

		return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '');
	}

	/**
	 * A document field (type File): the file downloaded to the Media Library, its address on the site in the field and
	 * its attachment ID in <key>_attachment_id. Downloaded again only when it changes (identifier), under the same ID,
	 * and deleted with the post, like the images.
	 */
	public static function document(int $post_id, array $item, array $field, string $run): bool {
		self::$documents = true;
		try {
			return self::field($post_id, $item, ['library' => true, 'fallback' => 0] + $field, $run);
		} finally {
			self::$documents = false;
		}
	}

	/**
	 * Extension of a document read on the file itself, among the documents the Media Library accepts (PDF, office files,
	 * text): '' for anything else, so never a script, an executable, an archive or an HTML page.
	 */
	public static function document_type(string $file): string {
		$mime = function_exists('finfo_open') ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file) : '';
		$types = wp_get_ext_types();
		$accepted = array_merge($types['document'] ?? [], $types['spreadsheet'] ?? [], $types['interactive'] ?? [], ['txt', 'csv']);
		foreach (get_allowed_mime_types() as $extensions => $type) {
			if ($type === $mime) {
				foreach (explode('|', $extensions) as $extension) {
					if (in_array($extension, $accepted, true)) {
						return $extension;
					}
				}
			}
		}
		return '';
	}

	/** Text that is an SVG document: an <svg> root, after a possible XML declaration, comments and doctype. */
	public static function is_svg(string $content): bool {
		$start = ltrim(substr($content, 0, 4096), "\xEF\xBB\xBF \t\r\n");
		$start = preg_replace('/^(<\?xml[^>]*\?>|<!--.*?-->|<!DOCTYPE[^>]*>|\s)+/is', '', $start);

		return stripos((string) $start, '<svg') === 0;
	}

	/**
	 * An SVG cleaned by the cleaner available: a function plugged on the filter sobre_api_content_sanitize_svg, else the
	 * library enshrined/svg-sanitize (bundled by Sobre Utilities and by Safe SVG). Null when there is no cleaner, '' when
	 * the file is refused. A last check refuses what still holds a script.
	 */
	public static function sanitize_svg(string $svg): ?string {
		$clean = apply_filters('sobre_api_content_sanitize_svg', null, $svg);
		if (!is_string($clean)) {
			if (!class_exists('enshrined\\svgSanitize\\Sanitizer')) {
				return null;
			}
			$sanitizer = new \enshrined\svgSanitize\Sanitizer();
			$sanitizer->removeRemoteReferences(true);
			$clean = (string) $sanitizer->sanitize($svg);
		}
		if ($clean === '' || preg_match('/<script|javascript:|\son[a-z]+\s*=/i', $clean)) {
			return '';
		}

		return $clean;
	}

	/** The upload of an SVG allowed while the plugin writes it (WordPress refuses the type by default). */
	private static function with_svg(string $extension, callable $callback) {
		if ($extension !== 'svg') {
			return $callback();
		}
		$mimes = function ($mimes) {
			return $mimes + ['svg' => self::SVG];
		};
		$check = function ($data, $file, $filename) {
			return strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION)) === 'svg' ? ['ext' => 'svg', 'type' => self::SVG, 'proper_filename' => false] : $data;
		};
		add_filter('upload_mimes', $mimes);
		add_filter('wp_check_filetype_and_ext', $check, 10, 3);
		try {
			return $callback();
		} finally {
			remove_filter('upload_mimes', $mimes);
			remove_filter('wp_check_filetype_and_ext', $check, 10);
		}
	}

	private static function without_sizes(callable $callback) {
		if (apply_filters('sobre_api_content_image_sizes', false)) {
			return $callback();
		}
		add_filter('intermediate_image_sizes_advanced', '__return_empty_array', 100);
		try {
			return $callback();
		} finally {
			remove_filter('intermediate_image_sizes_advanced', '__return_empty_array', 100);
		}
	}

	/** An imported post is deleted: so are its images. */
	public static function delete_for_post(int $post_id): void {
		if (!get_post_meta($post_id, Importer::KEY, true)) {
			return;
		}
		$ids = get_posts([
			'post_type' => 'attachment',
			'post_status' => 'any',
			'meta_key' => self::POST, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => -1,
			'fields' => 'ids',
		]);
		foreach ($ids as $id) {
			wp_delete_attachment((int) $id, true);
		}
	}
}
