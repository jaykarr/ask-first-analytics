<?php
/** Site-owned evidence gate. A recorded review is not a compliance certification. */
declare(strict_types=1);
defined('ABSPATH') || exit;

final class Ask_First_Analytics_Verification
{
    public const OPTION_NAME = 'ask_first_analytics_verification';
    public const MAX_AGE = 30 * 86400;
    private const FEEDBACK_TTL = 300;
    private const MAX_RECEIPT_BYTES = 65536;
    public const CHECKS = [
        'enhanced_measurement_off' => 'Enhanced measurement, including history, forms, searches, links, downloads, videos and scrolls, is off.',
        'signals_off' => 'Google Signals and granular location/device collection are disabled.',
        'advertising_off' => 'Advertising links, audiences, personalization and advertising data sharing are disabled.',
        'user_data_off' => 'User-ID, user-provided data, patient identifiers and cross-domain patient-system links are absent.',
        'sole_tag_source' => 'All other analytics/tag sources have been removed and runtime requests reviewed.',
        'patient_integrations_reviewed' => 'Patient sessions, forms, confirmations, dynamic content and return navigation have been tested.',
        'site_tests_reviewed' => 'Real-tag evidence and additional site tests (authentication, caches, cross-tab, back/forward and storage failure) were reviewed.',
        'legal_review_done' => 'The eligible pages, actual disclosures, Google terms, privacy notice and applicable privacy obligations were reviewed.',
    ];

    public static function register_hooks(): void
    {
        add_action('admin_post_ask_first_analytics_record_verification', [self::class, 'handle_record']);
        add_action('admin_post_ask_first_analytics_export_verification', [self::class, 'handle_export']);
        add_action('admin_post_ask_first_analytics_clear_verification', [self::class, 'handle_clear']);
    }

    public static function qualification_mode(): bool
    {
        return defined('ASK_FIRST_ANALYTICS_QUALIFICATION') && true === ASK_FIRST_ANALYTICS_QUALIFICATION
            && function_exists('wp_get_environment_type')
            && in_array(wp_get_environment_type(), ['local', 'development', 'staging'], true);
    }

    public static function collection_permitted(array $settings): bool
    {
        $scan = get_option(Ask_First_Analytics_Diagnostics::OPTION_NAME, []);
        return (self::qualification_mode() || self::is_current($settings))
            && 'checked' === Ask_First_Analytics_Diagnostics::scan_status(
                is_array($scan) ? $scan : [], self::context_hash($settings)
            )
            && Ask_First_Analytics_Diagnostics::sources_clear($settings);
    }

    public static function is_current(array $settings): bool
    {
        return 'verified' === self::report($settings)['status'];
    }

    public static function site_origin(): string
    {
        $parts = wp_parse_url(home_url('/'));
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        return strtolower($parts['scheme'] . '://' . $parts['host'])
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** Tracks the reviewed build, destination, consent contract and installed context. */
    public static function context_hash(array $settings): string
    {
        $contract = array_intersect_key($settings, array_flip([
            'healthcare_mode', 'measurement_id', 'privacy_policy_url', 'site_name',
            'excluded_page_ids', 'excluded_path_prefixes', 'excluded_post_types',
            'exclude_logged_in', 'sensitive_block_names', 'banner_description',
            'grant_button_label', 'deny_button_label',
        ]));
        $files = array_merge(glob(ASK_FIRST_ANALYTICS_DIR . 'includes/*.php') ?: [], [
            ASK_FIRST_ANALYTICS_DIR . 'ask-first-analytics.php',
            ASK_FIRST_ANALYTICS_DIR . 'assets/consent.js',
        ]);
        sort($files);
        $build = [];
        foreach ($files as $file) {
            $build[basename($file)] = is_readable($file) ? hash_file('sha256', $file) : 'unreadable';
        }
        $pages = [];
        foreach (Ask_First_Analytics_Healthcare::approved_posts() as $page) {
            $pages[(int) $page['id']] = (string) $page['review']['current_fingerprint'];
        }
        ksort($pages);
        $plugins = (array) get_option('active_plugins', []);
        sort($plugins);
        $network_plugins = function_exists('get_site_option') ? (array) get_site_option('active_sitewide_plugins', []) : [];
        ksort($network_plugins);
        $versions = [];
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (function_exists('get_plugins')) {
            foreach (get_plugins() as $file => $data) {
                if (in_array($file, $plugins, true) || isset($network_plugins[$file])) {
                    $versions[$file] = (string) ($data['Version'] ?? '');
                }
            }
            ksort($versions);
        }
        $theme = function_exists('wp_get_theme') ? wp_get_theme() : null;
        $context = [
            'origin' => self::site_origin(), 'version' => ASK_FIRST_ANALYTICS_VERSION,
            'settings' => $contract, 'build' => $build, 'pages' => $pages,
            'plugins' => $plugins, 'network_plugins' => $network_plugins, 'plugin_versions' => $versions,
            'theme' => $theme ? [$theme->get_stylesheet(), $theme->get('Version')] : [],
            'site_kit' => get_option('googlesitekit_analytics-4_settings', []),
            'privacy_content' => get_post_field('post_content', (int) get_option('wp_page_for_privacy_policy', 0)),
            'integration' => apply_filters('ask_first_analytics_review_context', [], 0),
        ];
        $encoded = wp_json_encode($context);
        return is_string($encoded) ? hash('sha256', $encoded) : '';
    }

    /** Pure receipt validation; imported summaries never contain raw visitor requests. */
    public static function receipt_errors(array $receipt, array $settings): array
    {
        $errors = [];
        if (($receipt['schema'] ?? '') !== 'afa-site-acceptance-v1' || ($receipt['status'] ?? '') !== 'passed') {
            $errors[] = 'A complete passed real-tag receipt is required.';
        }
        if (($receipt['plugin_version'] ?? '') !== ASK_FIRST_ANALYTICS_VERSION
            || ($receipt['measurement_id'] ?? '') !== ($settings['measurement_id'] ?? '')
            || ($receipt['site_origin'] ?? '') !== self::site_origin()) {
            $errors[] = 'The receipt must match this plugin version, measurement ID and exact site origin.';
        }
        $context_hash = self::context_hash($settings);
        if (! preg_match('/^[a-f0-9]{64}$/', $context_hash) || ($receipt['context_hash'] ?? '') !== $context_hash) {
            $errors[] = 'The real-tag receipt must match the current reviewed build, configuration and content fingerprints.';
        }
        $time = strtotime((string) ($receipt['captured_at'] ?? ''));
        if (false === $time || $time > time() + 300 || $time < time() - self::MAX_AGE) {
            $errors[] = 'The receipt must be dated within the last 30 days.';
        }
        foreach (['unknown', 'denied', 'approved_payload', 'sensitive', 'withdrawal', 'history'] as $check) {
            if (true !== ($receipt['checks'][$check] ?? null)) {
                $errors[] = 'Missing passing real-tag check: ' . $check;
            }
        }
        $expected = [];
        foreach (Ask_First_Analytics_Healthcare::approved_posts() as $page) {
            $expected[] = rtrim((string) wp_parse_url((string) get_permalink((int) $page['id']), PHP_URL_PATH), '/') ?: '/';
        }
        $actual = self::receipt_paths($receipt['approved_paths'] ?? []);
        if ([] === $expected || [] !== array_diff($expected, $actual)) {
            $errors[] = 'Every currently approved public page must be covered by the receipt.';
        }
        if ([] === self::receipt_paths($receipt['sensitive_paths'] ?? [])) {
            $errors[] = 'At least one excluded patient workflow must be covered by the receipt.';
        }
        return $errors;
    }

    private static function receipt_paths(mixed $paths): array
    {
        if (! is_array($paths)) {
            return [];
        }
        return array_values(array_filter(array_map(static function ($path): string {
            if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//')
                || strpbrk($path, "?#\r\n") !== false) {
                return '';
            }
            return rtrim($path, '/') ?: '/';
        }, $paths)));
    }

    public static function record(array $input, array $settings): array
    {
        if (! current_user_can('manage_options')) {
            return ['status' => 'partial', 'errors' => ['An administrator must record the site review.']];
        }
        $receipt = json_decode((string) ($input['network_receipt'] ?? ''), true);
        $field_errors = [];
        if (! is_array($receipt)) {
            $field_errors['network_receipt'][] = 'Paste the generated acceptance receipt JSON summary, without request bodies or patient information.';
        }
        $receipt = is_array($receipt) ? $receipt : [];
        $field_errors['network_receipt'] = array_merge(
            $field_errors['network_receipt'] ?? [], self::receipt_errors($receipt, $settings)
        );
        foreach (self::CHECKS as $key => $description) {
            if (empty($input['checks'][$key])) {
                $field_errors['checks'][] = 'Review required: ' . $description;
            }
        }
        foreach (['ga_property_id' => 'property', 'ga_stream_id' => 'stream'] as $field => $label) {
            if (! preg_match('/^[0-9]+$/', (string) ($input[$field] ?? ''))) {
                $field_errors[$field][] = 'Enter the numeric GA ' . $label . ' ID from Google Analytics Admin.';
            }
        }
        foreach (['evidence_reference' => 'technical evidence', 'legal_reference' => 'legal/risk review'] as $field => $label) {
            if ('' === trim((string) ($input[$field] ?? ''))) {
                $field_errors[$field][] = 'Enter a reference to the completed ' . $label . ', without patient information.';
            }
        }
        $scan = Ask_First_Analytics_Diagnostics::configuration_report($settings);
        if ('checked' !== ($scan['scan_status'] ?? '') || [] !== ($scan['source_blockers'] ?? [])) {
            $field_errors['scan'][] = 'Run a complete current initial HTML check in Site checks and resolve any known source conflicts before recording this review.';
        }
        $field_errors = array_filter($field_errors);
        $errors = [] === $field_errors ? [] : array_merge(...array_values($field_errors));
        if ([] !== $errors) {
            return ['status' => 'partial', 'errors' => array_values(array_unique($errors)), 'field_errors' => $field_errors];
        }
        // Only keep the bounded receipt fields; never persist full network payloads.
        $summary = array_intersect_key($receipt, array_flip([
            'schema', 'status', 'plugin_version', 'measurement_id', 'site_origin',
            'captured_at', 'context_hash',
        ]));
        $summary['approved_paths'] = self::receipt_paths($receipt['approved_paths']);
        $summary['sensitive_paths'] = self::receipt_paths($receipt['sensitive_paths']);
        $summary['checks'] = array_fill_keys(['unknown', 'denied', 'approved_payload', 'sensitive', 'withdrawal', 'history'], true);
        $record = [
            'status' => 'verified', 'recorded_at' => gmdate('c'),
            'reviewer' => (int) get_current_user_id(),
            'context_hash' => self::context_hash($settings),
            'ga_property_id' => (string) $input['ga_property_id'],
            'ga_stream_id' => (string) $input['ga_stream_id'],
            'evidence_reference' => sanitize_text_field((string) $input['evidence_reference']),
            'legal_reference' => sanitize_text_field((string) $input['legal_reference']),
            'checks' => array_fill_keys(array_keys(self::CHECKS), true), 'network_receipt' => $summary,
        ];
        update_option(self::OPTION_NAME, $record, false);
        if ($record !== get_option(self::OPTION_NAME, [])) {
            $message = 'The site review could not be confirmed as saved. Check the review status, then try again.';
            return ['status' => 'partial', 'errors' => [$message], 'field_errors' => ['save' => [$message]]];
        }
        return $record;
    }

    public static function report(array $settings): array
    {
        $record = get_option(self::OPTION_NAME, []);
        if (! is_array($record) || [] === $record) {
            return ['status' => 'not_assessed', 'record' => []];
        }
        $status = 'partial';
        $checks_complete = true;
        foreach (array_keys(self::CHECKS) as $check) {
            $checks_complete = $checks_complete && true === ($record['checks'][$check] ?? null);
        }
        if (($record['status'] ?? '') === 'verified' && ! empty($record['reviewer'])
            && ! empty($record['evidence_reference']) && ! empty($record['legal_reference'])
            && 1 === preg_match('/^[0-9]+$/', (string) ($record['ga_property_id'] ?? ''))
            && 1 === preg_match('/^[0-9]+$/', (string) ($record['ga_stream_id'] ?? ''))
            && [] === self::receipt_errors((array) ($record['network_receipt'] ?? []), $settings)
            && $checks_complete) {
            $status = ! empty($record['context_hash']) && hash_equals(self::context_hash($settings), (string) $record['context_hash'])
                ? 'verified' : 'stale';
        } elseif (($record['status'] ?? '') === 'verified') {
            $status = 'stale';
        }
        return ['status' => $status, 'record' => $record];
    }

    /** Extension hooks can customize presentation, never the collection gates. */
    public static function protect_config(array $candidate, array $baseline): array
    {
        foreach (['analyticsAllowed', 'serviceAvailable', 'measurementId', 'healthcareMode',
            'approvedPage', 'sensitiveContext', 'siteBasePath', 'pluginVersion', 'environment',
            'qualificationMode', 'reviewContextHash', 'storageKey', 'consentVersion', 'wpConsentApiActive'] as $key) {
            if (array_key_exists($key, $baseline)) {
                $candidate[$key] = $baseline[$key];
            }
        }
        return $candidate;
    }

    private static function authorize(string $action): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('You do not have permission to manage site verification.');
        }
        check_admin_referer($action);
    }

    public static function handle_record(): void
    {
        self::authorize('ask_first_analytics_record_verification');
        $result = self::process_record(wp_unslash($_POST), Ask_First_Analytics_Settings::get_effective_settings());
        self::redirect('verified' === $result['status'] ? 'saved' : 'failed');
    }

    /** Preserve only bounded review-summary inputs so a failed submit can be corrected. */
    public static function process_record(array $input, array $settings): array
    {
        if (! current_user_can('manage_options')) {
            return ['status' => 'partial', 'errors' => ['An administrator must record the site review.']];
        }
        $receipt_text = is_string($input['network_receipt'] ?? null) ? $input['network_receipt'] : '';
        $safe_input = [];
        foreach (['ga_property_id', 'ga_stream_id', 'evidence_reference', 'legal_reference'] as $field) {
            $safe_input[$field] = is_string($input[$field] ?? null)
                ? sanitize_text_field(substr($input[$field], 0, 2000)) : '';
        }
        $checks = is_array($input['checks'] ?? null) ? $input['checks'] : [];
        $safe_input['checks'] = array_intersect_key($checks, self::CHECKS);
        foreach ($safe_input['checks'] as $key => $value) {
            $safe_input['checks'][$key] = ! empty($value) ? '1' : '';
        }
        $safe_input['network_receipt'] = $receipt_text;
        if (strlen($receipt_text) > self::MAX_RECEIPT_BYTES) {
            $message = 'Receipt exceeds 64 KiB. Paste only the generated acceptance receipt JSON summary, without request bodies or patient information. The oversized receipt was not retained.';
            $result = ['status' => 'partial', 'errors' => [$message], 'field_errors' => ['network_receipt' => [$message]]];
        } else {
            $result = self::record($safe_input, $settings);
        }
        $key = 'afa_verification_feedback_' . get_current_user_id();
        if ('verified' === $result['status']) {
            delete_transient($key);
            return $result;
        }
        // Never retain arbitrary JSON extras, full requests, or malformed receipt text.
        $receipt = strlen($receipt_text) <= self::MAX_RECEIPT_BYTES ? json_decode($receipt_text, true) : null;
        $safe_input['network_receipt'] = '';
        if (is_array($receipt)) {
            $summary = [];
            foreach (['schema', 'status', 'plugin_version', 'measurement_id', 'site_origin', 'captured_at', 'context_hash'] as $field) {
                if (is_string($receipt[$field] ?? null)) {
                    $summary[$field] = sanitize_text_field(substr($receipt[$field], 0, 256));
                }
            }
            foreach (['approved_paths', 'sensitive_paths'] as $field) {
                $summary[$field] = self::receipt_paths($receipt[$field] ?? []);
            }
            $receipt_checks = is_array($receipt['checks'] ?? null) ? $receipt['checks'] : [];
            $summary['checks'] = array_intersect_key($receipt_checks, array_flip(['unknown', 'denied', 'approved_payload', 'sensitive', 'withdrawal', 'history']));
            foreach ($summary['checks'] as $check => $value) {
                $summary['checks'][$check] = true === $value;
            }
            $encoded = wp_json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded) && strlen($encoded) <= self::MAX_RECEIPT_BYTES) {
                $safe_input['network_receipt'] = $encoded;
            }
        }
        set_transient($key, [
            'errors' => $result['errors'], 'field_errors' => $result['field_errors'] ?? [], 'input' => $safe_input,
        ], self::FEEDBACK_TTL);
        return $result;
    }

    public static function consume_feedback(): array
    {
        if (! current_user_can('manage_options')) {
            return [];
        }
        $key = 'afa_verification_feedback_' . get_current_user_id();
        $feedback = get_transient($key);
        delete_transient($key);
        return is_array($feedback) ? $feedback : [];
    }

    public static function handle_clear(): void
    {
        self::authorize('ask_first_analytics_clear_verification');
        $result = self::process_clear();
        self::redirect('cleared' === $result['status'] ? 'cleared' : 'failed');
    }

    public static function process_clear(): array
    {
        if (! current_user_can('manage_options')) {
            return ['status' => 'partial', 'errors' => ['An administrator must invalidate the site review.']];
        }
        delete_option(self::OPTION_NAME);
        $key = 'afa_verification_feedback_' . get_current_user_id();
        if (null !== get_option(self::OPTION_NAME, null)) {
            $message = 'The review could not be invalidated. Turn off collection in Setup and purge site caches, then retry invalidating the review.';
            $feedback = ['action' => 'clear', 'errors' => [$message], 'field_errors' => ['clear' => [$message]]];
            set_transient($key, $feedback, self::FEEDBACK_TTL);
            return ['status' => 'partial'] + $feedback;
        }
        delete_transient($key);
        return ['status' => 'cleared'];
    }

    public static function handle_export(): void
    {
        self::authorize('ask_first_analytics_export_verification');
        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $export = [
            'schema' => 'afa-review-record-v1', 'exported_at' => gmdate('c'),
            'plugin_version' => ASK_FIRST_ANALYTICS_VERSION, 'site_origin' => self::site_origin(),
            'settings' => array_diff_key($settings, array_flip(['consent_revision_history'])),
            'verification' => self::report($settings),
            'approved_pages' => Ask_First_Analytics_Healthcare::approved_posts(),
            'diagnostics' => Ask_First_Analytics_Diagnostics::configuration_report($settings),
            'limitation' => 'Site-owner evidence record; not independent verification or HIPAA certification.',
        ];
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ask-first-analytics-review.json"');
        echo wp_json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function redirect(string $result): void
    {
        wp_safe_redirect(add_query_arg('afa_review', $result, admin_url('options-general.php?page=ask-first-analytics&tab=verification')));
        exit;
    }
}
