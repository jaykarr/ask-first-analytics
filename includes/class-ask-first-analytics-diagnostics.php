<?php
/**
 * Setup requirements and other analytics sources.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Answers one question for the settings screens: what is still missing?
 */
final class Ask_First_Analytics_Diagnostics
{
    private const SITE_KIT = 'google-site-kit/google-site-kit.php';

    /**
     * @param array<string, mixed>|null $settings Effective settings.
     * @return array<string, mixed>
     */
    public static function configuration_report(?array $settings = null): array
    {
        $settings ??= Ask_First_Analytics_Settings::get_effective_settings();
        $measurement_id = (string) ($settings['measurement_id'] ?? '');
        $healthcare = ! empty($settings['healthcare_mode']);
        $status = Ask_First_Analytics_Site_Check::status();
        $status_current = $status['context'] === Ask_First_Analytics_Site_Check::context($settings);
        $blockers = [];

        if (! Ask_First_Analytics_Settings::is_valid_measurement_id($measurement_id)) {
            $blockers['measurement_id'] = __('Add your GA4 measurement ID.', 'ask-first-analytics');
        }

        if ('' === (string) ($settings['privacy_policy_url'] ?? '')) {
            $blockers['privacy_policy'] = __('Choose a privacy policy page on this site.', 'ask-first-analytics');
        }

        if ($healthcare) {
            $approved = count(Ask_First_Analytics_Healthcare::approved_posts());
            if (0 === $approved) {
                $blockers['pages'] = __('Include at least one page you have reviewed.', 'ask-first-analytics');
            }
            $labels = Ask_First_Analytics_Site_Check::pause_labels();
            foreach (Ask_First_Analytics_Site_Check::pause_codes($settings) as $code) {
                $blockers[$code] = $labels[$code];
            }
        } else {
            $approved = 0;
            if (self::site_kit_places_tag()) {
                $blockers['site_kit_tag'] = Ask_First_Analytics_Site_Check::pause_labels()['site_kit_tag'];
            }
            if ($status_current && 'problem' === $status['result']) {
                $blockers['site_check_problem'] = Ask_First_Analytics_Site_Check::pause_labels()['site_check_problem'];
            }
        }

        return [
            'environment'       => function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production',
            'site_kit'          => self::site_kit_state($measurement_id),
            'candidate_plugins' => self::candidate_plugins(),
            'site_status'       => $status,
            'site_status_current' => $status_current,
            'approved_count'    => $approved,
            'blockers'          => $blockers,
            'ready'             => [] === $blockers,
            'enabled'           => ! empty($settings['enabled']),
            'measurement_id'    => $measurement_id,
        ];
    }

    /** Site Kit's own switch, or an unknown state that must be treated as "on". */
    public static function site_kit_places_tag(): bool
    {
        $active = in_array(self::SITE_KIT, (array) get_option('active_plugins', []), true)
            || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[self::SITE_KIT]));

        if (! $active) {
            return false;
        }

        $modules = (array) get_option('googlesitekit_active_modules', get_option('googlesitekit-active-modules', []));
        $settings = get_option('googlesitekit_analytics-4_settings', []);

        // Site Kit without its Analytics module has nothing to place.
        if ([] === $settings && ! in_array('analytics-4', $modules, true)) {
            return false;
        }

        return ! is_array($settings) || ! array_key_exists('useSnippet', $settings) || ! empty($settings['useSnippet']);
    }

    /** @return array<string, mixed> */
    private static function site_kit_state(string $ask_first_id = ''): array
    {
        $settings = get_option('googlesitekit_analytics-4_settings', []);
        $site_kit_id = strtoupper((string) (is_array($settings) ? ($settings['measurementID'] ?? '') : ''));

        return [
            'places_tag'          => self::site_kit_places_tag(),
            'measurement_id'      => $site_kit_id,
            'measurement_matches' => '' !== $site_kit_id && '' !== $ask_first_id ? hash_equals($site_kit_id, $ask_first_id) : null,
        ];
    }

    /**
     * Active plugins that commonly place scripts, offered as places to look.
     *
     * @return string[]
     */
    private static function candidate_plugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $names = [];
        foreach (get_plugins() as $file => $data) {
            $name = sanitize_text_field((string) ($data['Name'] ?? $file));
            if (plugin_basename(ASK_FIRST_ANALYTICS_FILE) !== $file && is_plugin_active($file)
                && 1 === preg_match('/analytics|tag manager|header|footer|pixel|site kit|code snippets|wpcode/i', $file . ' ' . $name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
