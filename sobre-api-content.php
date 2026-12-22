<?php
/**
 * Plugin Name:       Sobre API Content
 * Plugin URI:        https://github.com/tonyfariafernandes/sobre-api-content
 * Description:       Imports the contents of REST APIs into WordPress posts, on a schedule: field mapping without code, images in the Media Library, block bindings.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Tony Faria-Fernandes
 * Author URI:        https://adoptunsite.fr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sobre-api-content
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('SOBRE_API_CONTENT_VERSION', '1.0.0');
define('SOBRE_API_CONTENT_FILE', __FILE__);
define('SOBRE_API_CONTENT_DIR', __DIR__);

spl_autoload_register(function ($class) {
	$prefix = 'Sobre\\ApiContent\\';
	// Valid class names of this plugin only: class_exists() may receive any string
	if (strncmp($class, $prefix, strlen($prefix)) !== 0 || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $class)) {
		return;
	}
	$file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
	if (is_file($file)) {
		require $file;
	}
});

register_activation_hook(__FILE__, ['Sobre\\ApiContent\\Cron', 'reschedule']);
register_deactivation_hook(__FILE__, ['Sobre\\ApiContent\\Cron', 'deactivate']);

add_action('plugins_loaded', ['Sobre\\ApiContent\\Plugin', 'boot']);
