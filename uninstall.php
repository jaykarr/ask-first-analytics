<?php
/**
 * Removes Ask First Analytics configuration on plugin deletion.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Removes only data owned by this plugin from the current site.
 */
$ask_first_analytics_delete_site_data = static function (): void {
    delete_option('ask_first_analytics_settings');
    delete_option('ask_first_analytics_diagnostics');
    delete_option('ask_first_analytics_verification');
    delete_post_meta_by_key('_ask_first_analytics_sensitive');
    delete_post_meta_by_key('_ask_first_analytics_reviewed');
    delete_post_meta_by_key('_ask_first_analytics_healthcare_review');
};

if (is_multisite()) {
    $site_ids = get_sites(
        [
            'fields' => 'ids',
            'number' => 0,
        ]
    );

    foreach ($site_ids as $site_id) {
        switch_to_blog((int) $site_id);
        $ask_first_analytics_delete_site_data();
        restore_current_blog();
    }
} else {
    $ask_first_analytics_delete_site_data();
}
