<?php
/**
 * Automatic consent-contract revision management.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Invalidates stale browser choices when the consent contract expands.
 */
final class Ask_First_Analytics_Consent_Revision
{
    public const CONTRACT_REVISION = 3;
    private const HISTORY_LIMIT = 10;

    private static string $forced_reason = '';

    /**
     * Registers revision and privacy-policy hooks.
     */
    public static function register_hooks(): void
    {
        add_filter(
            'pre_update_option_' . Ask_First_Analytics_Settings::OPTION_NAME,
            [self::class, 'filter_option_update'],
            10,
            2
        );
        add_action('admin_init', [self::class, 'ensure_metadata'], 5);
        add_action('save_post', [self::class, 'maybe_refresh_privacy_policy'], 20, 3);
        add_action('admin_post_ask_first_analytics_reset_consent', [self::class, 'handle_manual_reset']);
    }

    /**
     * Adds or updates internal revision metadata before WordPress saves.
     *
     * @param mixed $new_value Candidate option value.
     * @param mixed $old_value Existing option value.
     * @return mixed
     */
    public static function filter_option_update(mixed $new_value, mixed $old_value): mixed
    {
        if (! is_array($new_value)) {
            return $new_value;
        }

        $old = is_array($old_value) ? $old_value : [];
        $new = $new_value;
        $old_version = max(1, absint($old['consent_version'] ?? 1));
        $new['consent_version'] = $old_version;
        $new['consent_contract_revision'] = self::CONTRACT_REVISION;
        $new['consent_contract_hash'] = self::contract_hash($new);

        $new['privacy_policy_content_hash'] = self::privacy_policy_content_hash();

        $has_baseline = ! empty($old['consent_contract_hash']);
        $reasons = $has_baseline ? self::change_reasons($old, $new) : [];

        if ([] !== $old && (int) ($old['consent_contract_revision'] ?? 1) !== self::CONTRACT_REVISION) {
            $reasons[] = 'Analytics consent behavior changed';
        }

        if ($has_baseline && ! empty($old['privacy_policy_content_hash'])
            && $old['privacy_policy_content_hash'] !== $new['privacy_policy_content_hash']) {
            $reasons[] = 'Privacy Policy content changed';
        }

        if ('' !== self::$forced_reason) {
            $reasons[] = self::$forced_reason;
            self::$forced_reason = '';
        }

        $reasons = array_values(array_unique(array_filter($reasons)));

        if ([] === $reasons) {
            $new['consent_revision_updated_at'] = (string) ($old['consent_revision_updated_at'] ?? '');
            $new['consent_revision_reason'] = (string) ($old['consent_revision_reason'] ?? '');
            $new['consent_revision_history'] = self::normalize_history($old['consent_revision_history'] ?? []);

            return $new;
        }

        $new_version = $old_version + 1;
        $timestamp = gmdate('c');
        $reason = implode('; ', $reasons);
        $history = self::normalize_history($old['consent_revision_history'] ?? []);

        array_unshift(
            $history,
            [
                'version' => $new_version,
                'reason'  => $reason,
                'updated' => $timestamp,
            ]
        );

        $new['consent_version'] = $new_version;
        $new['consent_revision_updated_at'] = $timestamp;
        $new['consent_revision_reason'] = $reason;
        $new['consent_revision_history'] = array_slice($history, 0, self::HISTORY_LIMIT);

        return $new;
    }

    /**
     * Returns the reasons an existing consent contract needs renewal.
     *
     * This method is deliberately pure so it can be contract-tested without a
     * running WordPress installation.
     *
     * @param array<string, mixed> $old Previous settings.
     * @param array<string, mixed> $new Candidate settings.
     * @return string[]
     */
    public static function change_reasons(array $old, array $new): array
    {
        $reasons = [];

        if ((int) ($old['consent_contract_revision'] ?? 1) !== self::CONTRACT_REVISION) {
            $reasons[] = 'Analytics consent behavior changed';
        }

        if ((string) ($old['measurement_id'] ?? '') !== (string) ($new['measurement_id'] ?? '')) {
            $reasons[] = 'Analytics destination changed';
        }

        if ((bool) ($old['healthcare_mode'] ?? true) !== (bool) ($new['healthcare_mode'] ?? true)) {
            $reasons[] = 'Healthcare collection restrictions changed';
        }

        if (
            (string) ($old['banner_title'] ?? '') !== (string) ($new['banner_title'] ?? '') ||
            (string) ($old['privacy_link_label'] ?? '') !== (string) ($new['privacy_link_label'] ?? '') ||
            (string) ($old['banner_description'] ?? '') !== (string) ($new['banner_description'] ?? '') ||
            (string) ($old['grant_button_label'] ?? '') !== (string) ($new['grant_button_label'] ?? '') ||
            (string) ($old['deny_button_label'] ?? '') !== (string) ($new['deny_button_label'] ?? '')
        ) {
            $reasons[] = 'Visitor-facing analytics wording changed';
        }

        if ((string) ($old['privacy_policy_url'] ?? '') !== (string) ($new['privacy_policy_url'] ?? '')) {
            $reasons[] = 'Privacy Policy destination changed';
        }

        if (! empty($old['exclude_logged_in']) && empty($new['exclude_logged_in'])) {
            $reasons[] = 'Logged-in visitors became eligible for analytics';
        }

        if ('exclude' === ($old['service_pages'] ?? 'allow') && 'exclude' !== ($new['service_pages'] ?? 'allow')) {
            $reasons[] = 'Service pages became eligible for analytics';
        }

        $exclusion_fields = [
            'excluded_page_ids'      => 'A page exclusion was removed',
            'excluded_path_prefixes' => 'A path exclusion was removed',
            'excluded_post_types'    => 'A content-type exclusion was removed',
            'sensitive_block_names'  => 'A sensitive-block exclusion was removed',
        ];

        foreach ($exclusion_fields as $field => $reason) {
            $old_values = array_map('strval', (array) ($old[$field] ?? []));
            $new_values = array_map('strval', (array) ($new[$field] ?? []));

            if ([] !== array_diff($old_values, $new_values)) {
                $reasons[] = $reason;
            }
        }

        return array_values(array_unique($reasons));
    }

    /**
     * Establishes migration metadata and renews choices after contract changes.
     */
    public static function ensure_metadata(): void
    {
        $settings = get_option(Ask_First_Analytics_Settings::OPTION_NAME, []);

        if (! is_array($settings) || [] === $settings) {
            return;
        }

        $needs_update = empty($settings['consent_contract_hash'])
            || empty($settings['privacy_policy_content_hash'])
            || ! isset($settings['consent_contract_revision']);

        if (! $needs_update && (int) $settings['consent_contract_revision'] === self::CONTRACT_REVISION) {
            return;
        }

        update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
    }

    /**
     * Renews choices after the configured Privacy Policy content changes.
     */
    public static function maybe_refresh_privacy_policy(int $post_id, WP_Post $post, bool $update): void
    {
        if (
            ! $update
            || 'publish' !== $post->post_status
            || $post_id !== absint(get_option('wp_page_for_privacy_policy'))
            || wp_is_post_autosave($post_id)
            || wp_is_post_revision($post_id)
        ) {
            return;
        }

        $settings = get_option(Ask_First_Analytics_Settings::OPTION_NAME, []);

        if (! is_array($settings) || [] === $settings) {
            return;
        }

        $new_hash = hash('sha256', (string) $post->post_content);
        $old_hash = (string) ($settings['privacy_policy_content_hash'] ?? '');

        if (hash_equals($old_hash, $new_hash)) {
            return;
        }

        update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
    }

    /**
     * Handles the advanced administrator reset action.
     */
    public static function handle_manual_reset(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to renew analytics choices.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_reset_consent');
        $settings = get_option(Ask_First_Analytics_Settings::OPTION_NAME, []);

        if (is_array($settings) && [] !== $settings) {
            self::force_next_update('Administrator requested renewed visitor choices');
            update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'      => Ask_First_Analytics_Settings::PAGE_SLUG,
                    'tab'       => 'advanced',
                    'afa_reset' => 'complete',
                ],
                admin_url('options-general.php')
            )
        );
        exit;
    }

    /**
     * Returns the current policy-content fingerprint.
     */
    private static function privacy_policy_content_hash(): string
    {
        $post_id = absint(get_option('wp_page_for_privacy_policy'));

        if ($post_id < 1) {
            return '';
        }

        return hash('sha256', (string) get_post_field('post_content', $post_id));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function contract_hash(array $settings): string
    {
        $contract = [
            'contract_revision'     => self::CONTRACT_REVISION,
            'healthcare_mode'        => (bool) ($settings['healthcare_mode'] ?? true),
            'measurement_id'        => (string) ($settings['measurement_id'] ?? ''),
            'privacy_policy_url'    => (string) ($settings['privacy_policy_url'] ?? ''),
            'banner_title'          => (string) ($settings['banner_title'] ?? ''),
            'privacy_link_label'    => (string) ($settings['privacy_link_label'] ?? ''),
            'banner_description'    => (string) ($settings['banner_description'] ?? ''),
            'grant_button_label'    => (string) ($settings['grant_button_label'] ?? ''),
            'deny_button_label'     => (string) ($settings['deny_button_label'] ?? ''),
            'exclude_logged_in'     => ! empty($settings['exclude_logged_in']),
            'service_pages'         => (string) ($settings['service_pages'] ?? 'allow'),
            'page_ids'              => array_values((array) ($settings['excluded_page_ids'] ?? [])),
            'path_prefixes'         => array_values((array) ($settings['excluded_path_prefixes'] ?? [])),
            'post_types'            => array_values((array) ($settings['excluded_post_types'] ?? [])),
            'sensitive_block_names' => array_values((array) ($settings['sensitive_block_names'] ?? [])),
        ];

        return hash('sha256', (string) wp_json_encode($contract));
    }

    /**
     * @param mixed $history
     * @return array<int, array{version: int, reason: string, updated: string}>
     */
    private static function normalize_history(mixed $history): array
    {
        if (! is_array($history)) {
            return [];
        }

        $normalized = [];

        foreach ($history as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $normalized[] = [
                'version' => max(1, absint($entry['version'] ?? 1)),
                'reason'  => sanitize_text_field((string) ($entry['reason'] ?? '')),
                'updated' => sanitize_text_field((string) ($entry['updated'] ?? '')),
            ];
        }

        return array_slice($normalized, 0, self::HISTORY_LIMIT);
    }

    /**
     * Forces one option update to renew visitor choices.
     */
    private static function force_next_update(string $reason): void
    {
        self::$forced_reason = $reason;
    }
}
