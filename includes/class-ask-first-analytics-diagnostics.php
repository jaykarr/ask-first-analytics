<?php
/**
 * Analytics source diagnostics.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Collects configuration evidence without contacting Google.
 */
final class Ask_First_Analytics_Diagnostics
{
    public const OPTION_NAME = 'ask_first_analytics_diagnostics';
    private const MAX_SCAN_URLS = 10;

    /**
     * Registers administrator actions.
     */
    public static function register_hooks(): void
    {
        add_action('admin_post_ask_first_analytics_run_scan', [self::class, 'handle_scan']);
    }

    /**
     * Returns current configuration-level signals.
     *
     * @param array<string, mixed>|null $settings
     * @return array<string, mixed>
     */
    public static function configuration_report(?array $settings = null): array
    {
        $settings ??= Ask_First_Analytics_Settings::get_effective_settings();
        $measurement_id = (string) ($settings['measurement_id'] ?? '');
        $site_kit = self::site_kit_state($measurement_id);
        $last_scan = get_option(self::OPTION_NAME, []);
        $environment = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';
        $blockers = [];

        if (! Ask_First_Analytics_Settings::is_valid_measurement_id($measurement_id)) {
            $blockers[] = __('A valid GA4 measurement ID is required.', 'ask-first-analytics');
        }

        if ('' === (string) ($settings['privacy_policy_url'] ?? '')) {
            $blockers[] = __('A same-site Privacy Policy is required.', 'ask-first-analytics');
        }

        if (! empty($site_kit['active']) && true === $site_kit['use_snippet']) {
            $blockers[] = __('Site Kit is configured to place Google Analytics code.', 'ask-first-analytics');
        }

        if (
            ! empty($site_kit['active'])
            && true === $site_kit['use_snippet']
            && false === $site_kit['measurement_matches']
        ) {
            $blockers[] = __('Site Kit and Ask First Analytics use different measurement IDs.', 'ask-first-analytics');
        }

        if (is_array($last_scan) && ! empty($last_scan['competing_tag_observed'])) {
            $blockers[] = __('A competing Google tag was observed in rendered HTML.', 'ask-first-analytics');
        }

        return [
            'environment'      => $environment,
            'site_kit'         => $site_kit,
            'candidate_plugins' => self::candidate_plugins(),
            'last_scan'        => is_array($last_scan) ? $last_scan : [],
            'blockers'         => array_values(array_unique($blockers)),
            'ready'            => [] === $blockers,
            'enabled'          => ! empty($settings['enabled']),
            'measurement_id'   => $measurement_id,
        ];
    }

    /**
     * Returns known conflicts that must prevent enabling the loader.
     *
     * @param array<string, mixed> $settings
     * @return string[]
     */
    public static function known_blockers(array $settings): array
    {
        return (array) self::configuration_report($settings)['blockers'];
    }

    /**
     * Inspects HTML without executing scripts or making third-party requests.
     *
     * @return array{tag_observed: bool, source: string, ids: string[], signals: string[]}
     */
    public static function inspect_html(string $html, string $stored_content = ''): array
    {
        $afa_present = false;
        $afa_id = '';

        if (
            str_contains($html, 'ask-first-analytics-config')
            || str_contains($html, 'ask-first-analytics-consent')
            || str_contains($html, 'ask-first-analytics')
        ) {
            $afa_present = true;
        }

        // Extract all measurement IDs found in the full HTML payload
        $ids = [];
        preg_match_all('/\b(?:G|GT|GTM)-[A-Z0-9]+\b/i', $html, $matches);

        if (! empty($matches[0])) {
            $ids = array_values(array_unique(array_map('strtoupper', $matches[0])));
        }

        // Strip AFA config for competing tag detection
        $clean_html = (string) preg_replace(
            '#<script[^>]+id=["\']ask-first-analytics-config["\'][^>]*>.*?</script>#is',
            '',
            $html
        );
        $signals = [];

        $patterns = [
            'Google tag script'       => '#googletagmanager\.com/(?:gtag/js|gtm\.js)#i',
            'Google Analytics request'=> '#google-analytics\.com/(?:g/collect|analytics\.js)#i',
            'Inline gtag call'        => '#\bgtag\s*\(#i',
            'Tag Manager container'   => '#\bGTM-[A-Z0-9]+\b#i',
            'Site Kit marker'         => '#snippet added by Site Kit#i',
        ];

        foreach ($patterns as $label => $pattern) {
            if (1 === preg_match($pattern, $clean_html)) {
                $signals[] = $label;
            }
        }

        $competing_tag_observed = [] !== $signals;
        $source = 'none';

        if ($competing_tag_observed) {
            if (in_array('Site Kit marker', $signals, true)) {
                $source = 'site_kit';
            } elseif (self::contains_google_tag_signal($stored_content)) {
                $source = 'page_content';
            } else {
                $source = 'unknown_global';
            }
        } elseif ($afa_present) {
            $source = 'ask_first_analytics';
        }

        return [
            'afa_present'            => $afa_present,
            'competing_tag_observed' => $competing_tag_observed,
            'tag_observed'           => $competing_tag_observed,
            'source'                 => $source,
            'ids'                    => $ids,
            'signals'                => $signals,
        ];
    }

    /**
     * Runs and stores a same-origin HTML scan.
     *
     * @return array<string, mixed>
     */
    public static function run_scan(): array
    {
        $urls = self::scan_targets();
        $pages = [];
        $competing_tag_observed = false;

        foreach ($urls as $target) {
            $response = wp_safe_remote_get(
                $target['url'],
                [
                    'timeout'     => 8,
                    'redirection' => 2,
                    'cookies'     => [],
                    'headers'     => [
                        'Cache-Control' => 'no-cache',
                        'X-Ask-First-Analytics-Scan' => '1',
                    ],
                    'user-agent'  => 'Ask First Analytics/' . ASK_FIRST_ANALYTICS_VERSION,
                ]
            );

            if (is_wp_error($response)) {
                $pages[] = [
                    'url'     => $target['url'],
                    'post_id' => $target['post_id'],
                    'status'  => 'unavailable',
                    'message' => sanitize_text_field($response->get_error_message()),
                ];
                continue;
            }

            $status_code = (int) wp_remote_retrieve_response_code($response);
            $content = $target['post_id'] > 0
                ? (string) get_post_field('post_content', $target['post_id'])
                : '';
            $inspection = self::inspect_html((string) wp_remote_retrieve_body($response), $content);

            if ($inspection['tag_observed']) {
                $competing_tag_observed = true;
            }

            $pages[] = array_merge(
                [
                    'url'       => $target['url'],
                    'post_id'   => $target['post_id'],
                    'status'    => $status_code >= 200 && $status_code < 400 ? 'checked' : 'http_error',
                    'http_code' => $status_code,
                ],
                $inspection
            );
        }

        $report = [
            'scanned_at'             => gmdate('c'),
            'environment'            => function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production',
            'pages'                  => $pages,
            'competing_tag_observed' => $competing_tag_observed,
        ];

        update_option(self::OPTION_NAME, $report, false);

        return $report;
    }

    /**
     * Handles an administrator-requested site scan.
     */
    public static function handle_scan(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to scan analytics sources.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_run_scan');
        self::run_scan();

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'     => Ask_First_Analytics_Settings::PAGE_SLUG,
                    'tab'      => 'diagnostics',
                    'afa_scan' => 'complete',
                ],
                admin_url('options-general.php')
            )
        );
        exit;
    }

    /**
     * Returns Site Kit configuration signals without changing Site Kit.
     *
     * @return array<string, mixed>
     */
    private static function site_kit_state(string $ask_first_id = ''): array
    {
        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $basename = 'google-site-kit/google-site-kit.php';
        $active = is_plugin_active($basename) || is_plugin_active_for_network($basename);
        $settings = get_option('googlesitekit_analytics-4_settings', []);
        $settings = is_array($settings) ? $settings : [];
        $site_kit_id = strtoupper((string) ($settings['measurementID'] ?? ''));
        $ask_first_id = strtoupper($ask_first_id);
        $matches = null;

        if ('' !== $site_kit_id && '' !== $ask_first_id) {
            $matches = hash_equals($site_kit_id, $ask_first_id);
        }

        return [
            'installed'           => file_exists(WP_PLUGIN_DIR . '/' . $basename),
            'active'              => $active,
            'connected'           => [] !== $settings && '' !== $site_kit_id,
            'use_snippet'         => array_key_exists('useSnippet', $settings) ? (bool) $settings['useSnippet'] : null,
            'measurement_id'      => $site_kit_id,
            'measurement_matches' => $matches,
        ];
    }

    /**
     * Lists active plugins that commonly place scripts, without claiming they do.
     *
     * @return array<int, array{name: string, file: string}>
     */
    private static function candidate_plugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $needles = ['analytics', 'tag manager', 'header', 'footer', 'pixel', 'site kit', 'code snippets'];
        $candidates = [];

        foreach (get_plugins() as $file => $data) {
            if (! is_plugin_active($file) && ! is_plugin_active_for_network($file)) {
                continue;
            }

            $haystack = strtolower($file . ' ' . (string) ($data['Name'] ?? ''));

            foreach ($needles as $needle) {
                if (str_contains($haystack, $needle)) {
                    $candidates[] = [
                        'name' => sanitize_text_field((string) ($data['Name'] ?? $file)),
                        'file' => sanitize_text_field($file),
                    ];
                    break;
                }
            }
        }

        return $candidates;
    }

    /**
     * Returns same-origin public pages selected for the lightweight scan.
     *
     * @return array<int, array{url: string, post_id: int}>
     */
    private static function scan_targets(): array
    {
        $targets = [
            [
                'url'     => home_url('/'),
                'post_id' => absint(get_option('page_on_front')),
            ],
        ];
        $privacy_id = absint(get_option('wp_page_for_privacy_policy'));

        if ($privacy_id > 0) {
            $targets[] = [
                'url'     => (string) get_permalink($privacy_id),
                'post_id' => $privacy_id,
            ];
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $candidate_ids = array_slice((array) $settings['excluded_page_ids'], 0, 4);
        $recent_ids = get_posts(
            [
                'post_type'      => Ask_First_Analytics_Content_Inventory::public_post_types(),
                'post_status'    => 'publish',
                'posts_per_page' => 5,
                'fields'         => 'ids',
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'no_found_rows'  => true,
            ]
        );

        foreach (array_unique(array_merge($candidate_ids, array_map('absint', $recent_ids))) as $post_id) {
            $url = get_permalink($post_id);

            if (is_string($url) && '' !== $url) {
                $targets[] = [
                    'url'     => $url,
                    'post_id' => $post_id,
                ];
            }
        }

        $home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $unique = [];

        foreach ($targets as $target) {
            $url = esc_url_raw((string) $target['url'], ['http', 'https']);

            if ('' === $url || strtolower((string) wp_parse_url($url, PHP_URL_HOST)) !== $home_host) {
                continue;
            }

            $key = untrailingslashit($url);
            $unique[$key] = [
                'url'     => $url,
                'post_id' => absint($target['post_id']),
            ];
        }

        return array_slice(array_values($unique), 0, self::MAX_SCAN_URLS);
    }

    private static function contains_google_tag_signal(string $value): bool
    {
        return 1 === preg_match(
            '#googletagmanager\.com|google-analytics\.com|\bgtag\s*\(|\bGTM-[A-Z0-9]+\b#i',
            $value
        );
    }
}
