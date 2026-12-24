<?php
/**
 * Removes Ask First Analytics data on plugin deletion.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Removes only data owned by this plugin from the current site.
 */
$ask_first_analytics_delete_site_data = static function (): void {
    foreach (['settings', 'diagnostics', 'verification', 'site_status', 'site_check', 'confirmed_findings', 'notified'] as $name) {
        delete_option('ask_first_analytics_' . $name);
    }
    delete_transient('ask_first_analytics_owner_check');
    delete_transient('ask_first_analytics_activated');
    foreach (['sensitive', 'reviewed', 'healthcare_review', 'page_check', 'service_page'] as $name) {
        delete_post_meta_by_key('_ask_first_analytics_' . $name);
    }
    foreach (['daily_check', 'check_step'] as $name) {
        wp_clear_scheduled_hook('ask_first_analytics_' . $name);
    }
    // Left behind by the bundled update checker.
    delete_option('external_updates-ask-first-analytics');
    wp_clear_scheduled_hook('puc_cron_check_updates-ask-first-analytics');
};

if (is_multisite()) {
    $ask_first_analytics_site_ids = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($ask_first_analytics_site_ids as $ask_first_analytics_site_id) {
        switch_to_blog((int) $ask_first_analytics_site_id);
        $ask_first_analytics_delete_site_data();
        restore_current_blog();
    }
} else {
    $ask_first_analytics_delete_site_data();
}
delete_site_option('external_updates-ask-first-analytics');
