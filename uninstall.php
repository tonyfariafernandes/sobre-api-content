<?php
/**
 * Uninstall: removes the settings, the import results, the history, the schedule and the temporary data when the
 * plugin is deleted from the Plugins screen (not when it is deactivated). The imported contents and their images
 * stay: delete them before from Tools > Sobre API Content > Imports if they are no longer wanted.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

$sobre_api_content_apis = get_option('sobre_api_content_apis', []);
foreach (is_array($sobre_api_content_apis) ? array_keys($sobre_api_content_apis) : [] as $sobre_api_content_id) {
	delete_transient('sobre_api_content_token_' . $sobre_api_content_id);
}
delete_option('sobre_api_content_apis');
delete_option('sobre_api_content_status');
delete_option('sobre_api_content_log');
delete_transient('sobre_api_content_lock');
wp_unschedule_hook('sobre_api_content_import');
wp_unschedule_hook('sobre_api_content_import_now');
