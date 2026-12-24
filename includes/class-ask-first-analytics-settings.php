<?php
/**
 * Ask First Analytics settings.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Owns the per-site Settings API option and administration screen.
 */
final class Ask_First_Analytics_Settings
{
    public const OPTION_NAME = 'ask_first_analytics_settings';
    public const OPTION_GROUP = 'ask_first_analytics';
    public const PAGE_SLUG = 'ask-first-analytics';
    // Settings are read before translations load, so the keys live apart from their labels.
    private const PROMPT_VARIANTS = ['banner', 'bar-top', 'card', 'card-left', 'card-center', 'card-right', 'corner', 'modal'];
    private const GOOGLE_CHECKLIST = ['enhanced_measurement', 'google_signals', 'ads_links', 'user_data', 'retention'];

    /**
     * Registers administration hooks.
     */
    public static function register_hooks(): void
    {
        add_action('admin_init', [self::class, 'register_setting']);
        add_action('admin_menu', [self::class, 'register_page']);
        add_filter(
            'plugin_action_links_' . plugin_basename(ASK_FIRST_ANALYTICS_FILE),
            [self::class, 'add_action_link']
        );
    }

    /**
     * Returns stored defaults. Dynamic WordPress values remain empty here.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $defaults = [
            'enabled'                => false,
            'healthcare_mode'        => true,
            'measurement_id'         => '',
            'consent_version'        => 1,
            'consent_contract_revision' => 3,
            'consent_contract_hash'  => '',
            'consent_revision_updated_at' => '',
            'consent_revision_reason'=> '',
            'consent_revision_history' => [],
            'privacy_policy_content_hash' => '',
            'site_name'              => '',
            'privacy_policy_url'     => '',
            'excluded_page_ids'      => [],
            'excluded_path_prefixes' => [],
            'excluded_post_types'    => [],
            'exclude_logged_in'      => true,
            'sensitive_block_names'  => [],
            'banner_title'           => '',
            'banner_description'     => '',
            'privacy_link_label'     => '',
            'grant_button_label'     => '',
            'deny_button_label'      => '',
            'prompt_variant'         => 'banner',
            'fallback_position'      => 'bottom-right',
            'appearance'             => 'match',
            'appearance_tokens'      => [],
            'appearance_adjust'      => [],
            'appearance_scheme'      => 'site',
            'banner_media'           => 'none',
            'banner_image_id'        => 0,
            'banner_motion'          => 'none',
            'service_pages'          => 'allow',
            'google_checklist'       => [],
            'setup_finished'         => false,
            'debug'                  => false,
        ];

        /**
         * Filters the default settings before they are merged with stored values.
         *
         * Use this hook to pre-configure defaults from a must-use plugin or managed
         * hosting environment without modifying the plugin source.
         *
         * @since 1.2.0
         *
         * @param array<string, mixed> $defaults Default settings array.
         */
        $defaults = (array) apply_filters('ask_first_analytics_settings_defaults', $defaults);
        // Missing saved mode always migrates to restricted collection.
        $defaults['healthcare_mode'] = true;

        return $defaults;
    }

    /**
     * Returns canonical stored settings with safe types.
     *
     * @return array<string, mixed>
     */
    public static function get_stored_settings(): array
    {
        $stored = get_option(self::OPTION_NAME, []);

        if (! is_array($stored)) {
            $stored = [];
        }

        $settings = array_merge(self::defaults(), $stored);

        $settings['enabled'] = ! empty($settings['enabled']);
        $settings['healthcare_mode'] = ! array_key_exists('healthcare_mode', $stored) || ! empty($stored['healthcare_mode']);
        $settings['measurement_id'] = self::normalize_measurement_id((string) ($settings['measurement_id'] ?? ''));
        $settings['consent_version'] = max(1, absint($settings['consent_version'] ?? 1));
        $settings['consent_contract_revision'] = max(1, absint($settings['consent_contract_revision'] ?? 1));
        $settings['consent_contract_hash'] = sanitize_text_field((string) ($settings['consent_contract_hash'] ?? ''));
        $settings['consent_revision_updated_at'] = sanitize_text_field((string) ($settings['consent_revision_updated_at'] ?? ''));
        $settings['consent_revision_reason'] = sanitize_text_field((string) ($settings['consent_revision_reason'] ?? ''));
        $settings['consent_revision_history'] = is_array($settings['consent_revision_history'] ?? null)
            ? array_slice($settings['consent_revision_history'], 0, 10)
            : [];
        $settings['privacy_policy_content_hash'] = sanitize_text_field((string) ($settings['privacy_policy_content_hash'] ?? ''));
        $settings['site_name'] = sanitize_text_field((string) ($settings['site_name'] ?? ''));
        $settings['privacy_policy_url'] = esc_url_raw((string) ($settings['privacy_policy_url'] ?? ''));
        $settings['excluded_page_ids'] = self::positive_integer_list($settings['excluded_page_ids'] ?? []);
        $settings['excluded_path_prefixes'] = self::path_list($settings['excluded_path_prefixes'] ?? []);
        $settings['excluded_post_types'] = self::slug_list($settings['excluded_post_types'] ?? []);
        $settings['exclude_logged_in'] = ! empty($settings['exclude_logged_in']);
        $settings['sensitive_block_names'] = self::block_name_list($settings['sensitive_block_names'] ?? []);
        foreach (['banner_title', 'banner_description', 'privacy_link_label'] as $field) {
            $settings[$field] = sanitize_text_field((string) ($settings[$field] ?? ''));
        }
        $settings['grant_button_label'] = sanitize_text_field((string) ($settings['grant_button_label'] ?? ''));
        $settings['deny_button_label'] = sanitize_text_field((string) ($settings['deny_button_label'] ?? ''));
        $settings['prompt_variant'] = self::allowed_value(
            (string) ($settings['prompt_variant'] ?? 'banner'),
            self::PROMPT_VARIANTS,
            'banner'
        );
        $settings['fallback_position'] = self::allowed_value(
            (string) ($settings['fallback_position'] ?? 'bottom-right'),
            ['bottom-right', 'bottom-left', 'footer'],
            'bottom-right'
        );
        $settings['appearance'] = self::allowed_value((string) ($settings['appearance'] ?? 'match'), ['match', 'neutral', 'custom'], 'match');
        $settings['appearance_tokens'] = Ask_First_Analytics_Appearance::sanitize_tokens($settings['appearance_tokens'] ?? []);
        $settings = array_merge($settings, self::presentation($settings));
        $settings['service_pages'] = self::allowed_value((string) ($settings['service_pages'] ?? 'allow'), ['allow', 'exclude'], 'allow');
        $settings['google_checklist'] = self::checklist($settings['google_checklist'] ?? []);
        $settings['setup_finished'] = ! empty($settings['setup_finished']) || $settings['enabled'];
        $settings['debug'] = ! empty($settings['debug']);

        return $settings;
    }

    /**
     * Resolves dynamic site name and privacy-policy defaults at render time.
     *
     * @return array<string, mixed>
     */
    public static function get_effective_settings(): array
    {
        $settings = self::resolve(self::get_stored_settings());

        // The owner's browser check needs the page exactly as it will be once collection is on.
        if (Ask_First_Analytics_Owner_Check::is_check_request()) {
            $settings['enabled'] = true;
        }

        return $settings;
    }

    /**
     * Fills blank values from WordPress. Saving, checking and rendering all use
     * this, so they can never disagree about a blank field.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private static function resolve(array $settings): array
    {
        if ('' === $settings['site_name']) {
            $settings['site_name'] = (string) get_bloginfo('name');
        }

        if ('' === $settings['privacy_policy_url']) {
            $settings['privacy_policy_url'] = (string) get_privacy_policy_url();
        }

        return $settings;
    }

    /**
     * Returns whether the local consent UI has valid analytics configuration.
     *
     * @param array<string, mixed>|null $settings Optional effective settings.
     */
    public static function is_service_available(?array $settings = null): bool
    {
        $settings ??= self::get_effective_settings();

        return ! empty($settings['enabled'])
            && self::is_valid_measurement_id((string) $settings['measurement_id']);
    }

    /**
     * Registers the single per-site option.
     */
    public static function register_setting(): void
    {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            [
                'type'              => 'array',
                'default'           => self::defaults(),
                'sanitize_callback' => [self::class, 'sanitize'],
                'show_in_rest'      => false,
            ]
        );
    }

    /**
     * Adds Settings -> Ask First Analytics.
     */
    public static function register_page(): void
    {
        add_options_page(
            __('Ask First Analytics', 'ask-first-analytics'),
            __('Ask First Analytics', 'ask-first-analytics'),
            'manage_options',
            self::PAGE_SLUG,
            [self::class, 'render_page']
        );
    }

    /**
     * Adds a direct Settings link on the Plugins screen.
     *
     * @param string[] $links Existing action links.
     * @return string[]
     */
    public static function add_action_link(array $links): array
    {
        array_unshift(
            $links,
            sprintf(
                '<a href="%s">%s</a>',
                esc_url(admin_url('options-general.php?page=' . self::PAGE_SLUG)),
                esc_html__('Settings', 'ask-first-analytics')
            )
        );

        return $links;
    }

    /**
     * Sanitizes the complete settings object.
     *
     * @param mixed $input Submitted value.
     * @return array<string, mixed>
     */
    public static function sanitize(mixed $input): array
    {
        if (! is_array($input)) {
            self::error('invalid_settings', __('Settings were not saved because the submitted value was invalid.', 'ask-first-analytics'));

            return self::defaults();
        }

        $previous_raw = get_option(self::OPTION_NAME, []);
        $previous = array_merge(self::defaults(), is_array($previous_raw) ? $previous_raw : []);
        // Each form submits only the fields it owns. Preserve every other value.
        $input = array_merge($previous, $input);

        $measurement_id = self::normalize_measurement_id((string) ($input['measurement_id'] ?? ''));
        $raw_measurement_id = trim((string) ($input['measurement_id'] ?? ''));

        if ('' !== $raw_measurement_id && '' === $measurement_id) {
            self::error('measurement_id', __('Use a GA4 measurement ID in the form G-XXXXXXXXXX.', 'ask-first-analytics'));
        }

        $privacy_policy_url = self::sanitize_same_origin_url((string) ($input['privacy_policy_url'] ?? ''));

        if ('' !== trim((string) ($input['privacy_policy_url'] ?? '')) && '' === $privacy_policy_url) {
            self::error('privacy_policy_url', __('The privacy-policy URL must use this site’s origin.', 'ask-first-analytics'));
        }

        $paths = self::path_list($input['excluded_path_prefixes'] ?? []);

        if (in_array('/', $paths, true)) {
            self::error('excluded_root', __('The root path exclusion disables analytics on the entire public site.', 'ask-first-analytics'), 'warning');
        }

        $post_types = self::slug_list($input['excluded_post_types'] ?? []);
        $registered_post_types = get_post_types(['public' => true], 'names');
        $unavailable_post_types = array_diff($post_types, $registered_post_types);

        if ([] !== $unavailable_post_types) {
            self::error(
                'unavailable_post_types',
                sprintf(
                    /* translators: %s: Comma-separated post-type slugs. */
                    __('These saved post types are not currently registered and will remain excluded if they return: %s', 'ask-first-analytics'),
                    implode(', ', $unavailable_post_types)
                ),
                'warning'
            );
        }

        $block_names = self::block_name_list($input['sensitive_block_names'] ?? []);
        $registry = class_exists('WP_Block_Type_Registry') ? WP_Block_Type_Registry::get_instance() : null;
        $unavailable_blocks = [];

        if ($registry instanceof WP_Block_Type_Registry) {
            foreach ($block_names as $block_name) {
                if (! $registry->is_registered($block_name)) {
                    $unavailable_blocks[] = $block_name;
                }
            }
        }

        if ([] !== $unavailable_blocks) {
            self::error(
                'unavailable_blocks',
                sprintf(
                    /* translators: %s: Comma-separated block names. */
                    __('These saved blocks are not currently registered and will still be matched in stored content: %s', 'ask-first-analytics'),
                    implode(', ', $unavailable_blocks)
                ),
                'warning'
            );
        }

        $sanitized = [
            'enabled'                => ! empty($input['enabled']),
            'healthcare_mode'        => ! empty($input['healthcare_mode']),
            'measurement_id'         => $measurement_id,
            'consent_version'        => max(1, absint($previous['consent_version'] ?? 1)),
            'consent_contract_revision' => max(1, absint($previous['consent_contract_revision'] ?? Ask_First_Analytics_Consent_Revision::CONTRACT_REVISION)),
            'consent_contract_hash'  => sanitize_text_field((string) ($previous['consent_contract_hash'] ?? '')),
            'consent_revision_updated_at' => sanitize_text_field((string) ($previous['consent_revision_updated_at'] ?? '')),
            'consent_revision_reason'=> sanitize_text_field((string) ($previous['consent_revision_reason'] ?? '')),
            'consent_revision_history' => is_array($previous['consent_revision_history'] ?? null)
                ? array_slice($previous['consent_revision_history'], 0, 10)
                : [],
            'privacy_policy_content_hash' => sanitize_text_field((string) ($previous['privacy_policy_content_hash'] ?? '')),
            'site_name'              => sanitize_text_field((string) ($input['site_name'] ?? '')),
            'privacy_policy_url'     => $privacy_policy_url,
            'excluded_page_ids'      => self::positive_integer_list($input['excluded_page_ids'] ?? []),
            'excluded_path_prefixes' => $paths,
            'excluded_post_types'    => $post_types,
            'exclude_logged_in'      => ! empty($input['exclude_logged_in']),
            'sensitive_block_names'  => $block_names,
            'banner_title'           => sanitize_text_field((string) ($input['banner_title'] ?? '')),
            'banner_description'     => sanitize_text_field((string) ($input['banner_description'] ?? '')),
            'privacy_link_label'     => sanitize_text_field((string) ($input['privacy_link_label'] ?? '')),
            'grant_button_label'     => sanitize_text_field((string) ($input['grant_button_label'] ?? '')),
            'deny_button_label'      => sanitize_text_field((string) ($input['deny_button_label'] ?? '')),
            'prompt_variant'         => self::allowed_value(
                (string) ($input['prompt_variant'] ?? 'banner'),
                self::PROMPT_VARIANTS,
                'banner'
            ),
            'fallback_position'      => self::allowed_value(
                (string) ($input['fallback_position'] ?? 'bottom-right'),
                ['bottom-right', 'bottom-left', 'footer'],
                'bottom-right'
            ),
            'appearance'             => self::allowed_value((string) ($input['appearance'] ?? 'match'), ['match', 'neutral', 'custom'], 'match'),
            'appearance_tokens'      => Ask_First_Analytics_Appearance::sanitize_tokens($input['appearance_tokens'] ?? []),
            ...self::presentation($input),
            'service_pages'          => self::allowed_value((string) ($input['service_pages'] ?? 'allow'), ['allow', 'exclude'], 'allow'),
            'google_checklist'       => self::checklist($input['google_checklist'] ?? []),
            'setup_finished'         => ! empty($previous['setup_finished']),
            'debug'                  => ! empty($input['debug']),
        ];

        // Requirements apply to turning analytics on. Once it is on, the page
        // policy pauses collection by itself and resumes when things are fixed.
        if ($sanitized['enabled'] && empty($previous['enabled'])) {
            $blockers = Ask_First_Analytics_Diagnostics::configuration_report(self::resolve($sanitized))['blockers'];

            if ([] !== $blockers) {
                $sanitized['enabled'] = false;
                self::error(
                    'analytics_blocked',
                    sprintf(
                        /* translators: %s: Reasons analytics could not be enabled. */
                        __('Analytics stayed off. %s', 'ask-first-analytics'),
                        implode(' ', $blockers)
                    ),
                    'warning'
                );
            }
        }

        $sanitized['setup_finished'] = $sanitized['setup_finished'] || $sanitized['enabled'];

        return $sanitized;
    }

    /**
     * Renders the complete administration page.
     */
    public static function render_page(): void
    {
        Ask_First_Analytics_Admin_Page::render();
    }

    /**
     * Validates a GA4 measurement ID.
     */
    public static function is_valid_measurement_id(string $value): bool
    {
        return 1 === preg_match('/^G-[A-Z0-9]+$/', $value);
    }

    /**
     * Normalizes a GA4 measurement ID or returns an empty fail-closed value.
     */
    private static function normalize_measurement_id(string $value): string
    {
        $value = strtoupper(trim($value));

        return self::is_valid_measurement_id($value) ? $value : '';
    }

    /**
     * Restricts a URL to the current home origin.
     */
    private static function sanitize_same_origin_url(string $value): string
    {
        $value = trim($value);

        if ('' === $value) {
            return '';
        }

        if (str_starts_with($value, '//')) {
            return '';
        }

        if (str_starts_with($value, '/')) {
            $value = home_url($value);
        }

        $url = esc_url_raw($value, ['http', 'https']);
        $home = home_url('/');
        $url_parts = wp_parse_url($url);
        $home_parts = wp_parse_url($home);

        if (! is_array($url_parts) || ! is_array($home_parts)) {
            return '';
        }

        $url_scheme = strtolower((string) ($url_parts['scheme'] ?? ''));
        $home_scheme = strtolower((string) ($home_parts['scheme'] ?? ''));
        $url_host = strtolower((string) ($url_parts['host'] ?? ''));
        $home_host = strtolower((string) ($home_parts['host'] ?? ''));
        $url_port = self::effective_port($url_scheme, $url_parts['port'] ?? null);
        $home_port = self::effective_port($home_scheme, $home_parts['port'] ?? null);

        if (
            '' === $url_scheme
            || $url_scheme !== $home_scheme
            || $url_host !== $home_host
            || $url_port !== $home_port
        ) {
            return '';
        }

        return $url;
    }

    /**
     * Returns an explicit or scheme-default port.
     */
    private static function effective_port(string $scheme, mixed $port): int
    {
        if (is_numeric($port)) {
            return (int) $port;
        }

        return 'https' === $scheme ? 443 : 80;
    }

    /**
     * @param mixed $value List or newline/comma-delimited scalar.
     * @return int[]
     */
    private static function positive_integer_list(mixed $value): array
    {
        $items = self::list_items($value);
        $items = array_map('absint', $items);
        $items = array_values(
            array_unique(
                array_filter(
                    $items,
                    static fn (int $post_id): bool => $post_id > 0 && null !== get_post($post_id)
                )
            )
        );
        sort($items, SORT_NUMERIC);

        return $items;
    }

    /**
     * @param mixed $value List or newline/comma-delimited scalar.
     * @return string[]
     */
    private static function path_list(mixed $value): array
    {
        $paths = [];

        foreach (self::list_items($value) as $item) {
            $parts = wp_parse_url(trim((string) $item));

            if (! is_array($parts)) {
                continue;
            }

            $forbidden_parts = array_intersect(
                ['scheme', 'host', 'port', 'user', 'pass', 'query', 'fragment'],
                array_keys($parts)
            );

            if ([] !== $forbidden_parts) {
                continue;
            }

            $path = (string) ($parts['path'] ?? '');

            if ('' === $path) {
                continue;
            }

            $path = rawurldecode($path);
            $path = '/' . ltrim((string) preg_replace('#/+#', '/', $path), '/');
            $path = '/' === $path ? '/' : untrailingslashit($path);

            if (! str_contains($path, "\0")) {
                $paths[] = $path;
            }
        }

        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * @param mixed $value List or newline/comma-delimited scalar.
     * @return string[]
     */
    private static function slug_list(mixed $value): array
    {
        $items = array_map('sanitize_key', self::list_items($value));
        $items = array_values(array_unique(array_filter($items)));
        sort($items, SORT_STRING);

        return $items;
    }

    /**
     * @param mixed $value List or newline/comma-delimited scalar.
     * @return string[]
     */
    private static function block_name_list(mixed $value): array
    {
        $items = [];

        foreach (self::list_items($value) as $item) {
            $item = strtolower(trim((string) $item));

            if (1 === preg_match('#^[a-z0-9][a-z0-9_-]*/[a-z0-9][a-z0-9_-]*$#', $item)) {
                $items[] = $item;
            }
        }

        $items = array_values(array_unique($items));
        sort($items, SORT_STRING);

        return $items;
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private static function presentation(array $values): array
    {
        return [
            'appearance_adjust' => Ask_First_Analytics_Appearance::sanitize_adjustments($values['appearance_adjust'] ?? []),
            'appearance_scheme' => self::allowed_value((string) ($values['appearance_scheme'] ?? 'site'), Ask_First_Analytics_Appearance::SCHEMES, 'site'),
            'banner_media'      => self::allowed_value((string) ($values['banner_media'] ?? 'none'), Ask_First_Analytics_Appearance::MEDIA, 'none'),
            'banner_image_id'   => absint($values['banner_image_id'] ?? 0),
            'banner_motion'     => self::allowed_value((string) ($values['banner_motion'] ?? 'none'), Ask_First_Analytics_Appearance::MOTIONS, 'none'),
        ];
    }

    /** @return string[] */
    private static function checklist(mixed $value): array
    {
        return array_values(array_intersect(self::GOOGLE_CHECKLIST, array_filter((array) $value, 'is_string')));
    }

    /** Google-side switches this plugin cannot set or see. @return array<string, string> */
    public static function google_checklist(): array
    {
        return [
            'enhanced_measurement' => __('Data streams → your web stream: Enhanced measurement is off.', 'ask-first-analytics'),
            'google_signals'       => __('Data collection: Google signals and granular location and device data are off.', 'ask-first-analytics'),
            'ads_links'            => __('Product links: no Google Ads or other advertising links.', 'ask-first-analytics'),
            'user_data'            => __('Data collection: user-provided data is off, and no User-ID is sent.', 'ask-first-analytics'),
            'retention'            => __('Data retention: set to 2 months.', 'ask-first-analytics'),
        ];
    }

    /**
     * Returns a submitted enum value or its fail-safe default.
     *
     * @param string[] $allowed
     */
    private static function allowed_value(string $value, array $allowed, string $default): string
    {
        $value = sanitize_key($value);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param mixed $value List or newline/comma-delimited scalar.
     * @return array<int, mixed>
     */
    private static function list_items(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_scalar($value)) {
            return [];
        }

        return preg_split('/[\r\n,]+/', (string) $value) ?: [];
    }

    /**
     * Adds a Settings API message using the option slug.
     */
    private static function error(string $code, string $message, string $type = 'error'): void
    {
        // Command-line tools save settings without loading the admin screens.
        if (function_exists('add_settings_error')) {
            add_settings_error(self::OPTION_NAME, $code, $message, $type);
        }
    }
}
