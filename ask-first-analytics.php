<?php
/**
 * Plugin Name:       Ask First Analytics
 * Description:       Consent-first Google Analytics 4 for WordPress, with sensitive-page exclusions and no consent vendor.
 * Version:           1.5.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Jay Karr
 * Author URI:        https://jaykarr.com
 * Plugin URI:        https://github.com/jaykarr/ask-first-analytics
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ask-first-analytics
 * Update URI:       https://github.com/jaykarr/ask-first-analytics
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('ASK_FIRST_ANALYTICS_VERSION', '1.5.0');
define('ASK_FIRST_ANALYTICS_FILE', __FILE__);
define('ASK_FIRST_ANALYTICS_DIR', plugin_dir_path(__FILE__));
define('ASK_FIRST_ANALYTICS_URL', plugin_dir_url(__FILE__));

foreach ([
    'appearance', 'settings', 'signals', 'page-policy', 'page-meta', 'consent-revision', 'content-inventory',
    'healthcare', 'site-check', 'owner-check', 'diagnostics', 'verification', 'notices', 'updates', 'admin-page',
] as $ask_first_analytics_file) {
    require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-' . $ask_first_analytics_file . '.php';
}
unset($ask_first_analytics_file);

/**
 * Coordinates the plugin's public hooks and UI.
 */
final class Ask_First_Analytics_Plugin
{
    private static bool $booted = false;
    private static bool $component_rendered = false;
    private static bool $explicit_control_rendered = false;

    /**
     * Registers all plugin hooks once.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        Ask_First_Analytics_Settings::register_hooks();
        Ask_First_Analytics_Page_Meta::register_hooks();
        Ask_First_Analytics_Consent_Revision::register_hooks();
        Ask_First_Analytics_Content_Inventory::register_hooks();
        Ask_First_Analytics_Site_Check::register_hooks();
        Ask_First_Analytics_Owner_Check::register_hooks();
        Ask_First_Analytics_Admin_Page::register_hooks();
        Ask_First_Analytics_Healthcare::register_hooks();
        Ask_First_Analytics_Verification::register_hooks();
        add_action('init', [Ask_First_Analytics_Consent_Revision::class, 'ensure_metadata'], 1);
        add_action('template_redirect', [self::class, 'send_referrer_policy'], 0);
        self::register_wp_consent_api();

        add_action('init', [self::class, 'register_shortcode']);
        add_action('init', [self::class, 'register_block']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_assets'], 100);
        add_filter('show_admin_bar', static fn (bool $show): bool => $show && ! Ask_First_Analytics_Appearance::is_preview());
        $footer_priority = defined('ASK_FIRST_ANALYTICS_FOOTER_PRIORITY')
            ? (int) ASK_FIRST_ANALYTICS_FOOTER_PRIORITY
            : 1;

        /**
         * Filters the wp_footer priority for the consent component.
         *
         * Use this to resolve conflicts when another plugin or theme also renders
         * at the same priority.
         *
         * @since 1.2.0
         *
         * @param int $priority Hook priority. Default 1.
         */
        $footer_priority = (int) apply_filters('ask_first_analytics_footer_priority', $footer_priority);

        add_action('wp_footer', [self::class, 'render_component'], $footer_priority);
        add_action('wp_footer', [self::class, 'render_fallback_control'], 1000);
    }

    /**
     * Google must not learn a page's path from the browser's own request headers.
     *
     * Sent only where analytics may load. A stricter policy set by the site stays.
     */
    public static function send_referrer_policy(): void
    {
        if (headers_sent() || ! Ask_First_Analytics_Page_Policy::current_decision()['allowed']) {
            return;
        }

        foreach (headers_list() as $header) {
            if (1 === preg_match('/^referrer-policy:.*\b(?:no-referrer|same-origin|strict-origin(?:-when-cross-origin)?|origin)\s*$/i', $header)) {
                return;
            }
        }

        header('Referrer-Policy: strict-origin-when-cross-origin');
    }

    /**
     * Registers the persistent-control shortcode.
     */
    public static function register_shortcode(): void
    {
        add_shortcode(
            'ask_first_analytics_privacy_choices',
            static function (array|string $attributes = []): string {
                $attributes = shortcode_atts(
                    [
                        'label'   => __('Privacy choices', 'ask-first-analytics'),
                        'element' => 'button',
                        'class'   => '',
                    ],
                    is_array($attributes) ? $attributes : [],
                    'ask_first_analytics_privacy_choices'
                );

                return self::get_privacy_choices_control($attributes);
            }
        );
    }

    /**
     * Registers the block-editor privacy control.
     */
    public static function register_block(): void
    {
        $script_path = ASK_FIRST_ANALYTICS_DIR . 'assets/block.js';

        wp_register_script(
            'ask-first-analytics-block',
            ASK_FIRST_ANALYTICS_URL . 'assets/block.js',
            ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components'],
            self::asset_version($script_path),
            ['in_footer' => true]
        );

        register_block_type(
            'ask-first-analytics/privacy-choices',
            [
                'api_version'     => 3,
                'title'           => __('Analytics privacy choices', 'ask-first-analytics'),
                'category'        => 'widgets',
                'icon'            => 'privacy',
                'editor_script'   => 'ask-first-analytics-block',
                'attributes'      => [
                    'label'   => ['type' => 'string', 'default' => __('Privacy choices', 'ask-first-analytics')],
                    'element' => ['type' => 'string', 'default' => 'button'],
                    'className' => ['type' => 'string'],
                ],
                'supports'        => ['html' => false],
                'render_callback' => [self::class, 'render_privacy_choices_block'],
            ]
        );
    }

    /**
     * Renders the dynamic privacy-control block.
     *
     * @param array<string, mixed> $attributes Block attributes.
     */
    public static function render_privacy_choices_block(array $attributes): string
    {
        return self::get_privacy_choices_control(
            [
                'label'   => (string) ($attributes['label'] ?? ''),
                'element' => (string) ($attributes['element'] ?? 'button'),
                'class'   => (string) ($attributes['className'] ?? ''),
            ]
        );
    }

    /**
     * Loads only local assets on public HTML requests.
     */
    public static function enqueue_assets(): void
    {
        if (! self::should_render_public_ui()) {
            return;
        }

        $style_path = ASK_FIRST_ANALYTICS_DIR . 'assets/consent.css';
        $script_path = ASK_FIRST_ANALYTICS_DIR . 'assets/consent.js';

        wp_enqueue_style(
            'ask-first-analytics-consent',
            ASK_FIRST_ANALYTICS_URL . 'assets/consent.css',
            [],
            self::asset_version($style_path)
        );

        $tokens = Ask_First_Analytics_Appearance::css(Ask_First_Analytics_Settings::get_stored_settings());
        if ('' !== $tokens) {
            wp_add_inline_style('ask-first-analytics-consent', $tokens);
        }

        // The settings screen shows the real markup and styles, without any behavior.
        if (Ask_First_Analytics_Appearance::is_preview()) {
            return;
        }

        wp_enqueue_script(
            'ask-first-analytics-consent',
            ASK_FIRST_ANALYTICS_URL . 'assets/consent.js',
            self::wp_consent_api_active() ? ['wp-consent-api'] : [],
            self::asset_version($script_path),
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );
    }

    /**
     * Renders the shared prompt, preference panel, and live status region.
     */
    public static function render_component(): void
    {
        if (self::$component_rendered || ! self::should_render_public_ui()) {
            return;
        }

        self::$component_rendered = true;

        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $decision = Ask_First_Analytics_Page_Policy::current_decision();
        $available = Ask_First_Analytics_Settings::is_service_available($settings);
        $preview = Ask_First_Analytics_Appearance::is_preview();
        $healthcare = ! empty($settings['healthcare_mode']);
        $checking = Ask_First_Analytics_Owner_Check::is_check_request();
        $privacy_url = (string) $settings['privacy_policy_url'];
        $wording = self::wording($settings);
        $prompt_variant = (string) $settings['prompt_variant'];
        // Somebody looking for help on a contact or crisis page is not stopped by a question that cannot matter there.
        if ('modal' === $prompt_variant && ! $decision['allowed'] && ! $preview) {
            $prompt_variant = 'card-center';
        }
        // The preview has no script to open a dialog, so it shows the same panel as a plain section.
        $prompt_element = 'modal' === $prompt_variant && ! $preview ? 'dialog' : 'section';
        $media = Ask_First_Analytics_Appearance::media_html((string) $settings['banner_media'], $settings);
        $root_class = 'ask-first-analytics-root ask-first-analytics-root--prompt-' . $prompt_variant
            . ('none' === $settings['banner_motion'] ? '' : ' ask-first-analytics-root--motion-' . $settings['banner_motion'])
            . ('' === $media ? '' : ' ask-first-analytics-root--media');

        $config = [
            'pluginVersion'      => ASK_FIRST_ANALYTICS_VERSION,
            // Costly to compute, and only the developer test reads it.
            'reviewContextHash'  => $healthcare && Ask_First_Analytics_Verification::qualification_mode()
                ? Ask_First_Analytics_Verification::context_hash($settings) : '',
            'environment'        => function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production',
            'qualificationMode'  => Ask_First_Analytics_Verification::qualification_mode(),
            'checkMode'          => $checking,
            // A cached copy of this page must not outlive the checks behind it.
            'validUntil'         => $healthcare ? Ask_First_Analytics_Site_Check::valid_until() : time() + 7 * DAY_IN_SECONDS,
            'healthcareMode'     => $healthcare,
            'siteBasePath'       => rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/') . '/',
            'approvedPage'       => $healthcare && $decision['allowed']
                ? Ask_First_Analytics_Healthcare::payload((int) get_queried_object_id()) : null,
            'sensitiveContext'   => $healthcare && Ask_First_Analytics_Healthcare::should_hold((array) $decision['reasons']),
            'providerHosts'      => $healthcare && $decision['allowed'] ? Ask_First_Analytics_Signals::provider_hosts() : [],
            // General sites report the page's own title, never one a theme built from visitor input.
            'pageTitle'          => ! $healthcare && $decision['allowed'] ? wp_strip_all_tags(wp_get_document_title()) : '',
            'storageKey'         => $checking ? 'ask_first_analytics_check' : 'ask_first_analytics_consent',
            'consentVersion'     => (int) $settings['consent_version'],
            'measurementId'      => (string) $settings['measurement_id'],
            'analyticsAllowed'   => (bool) $decision['allowed'],
            'serviceAvailable'   => $available,
            'privacyPolicyUrl'   => $privacy_url,
            'promptVariant'      => $prompt_variant,
            'storageErrorNotice' => __('Your browser could not save this choice. Analytics will remain off.', 'ask-first-analytics'),
            'savedNotice'        => __('Your analytics choice was saved.', 'ask-first-analytics'),
            'withdrawnNotice'    => __('Analytics is now off. This choice applies going forward.', 'ask-first-analytics'),
            'sensitiveNotice'    => __('Your choice was saved. Analytics stays off on this page.', 'ask-first-analytics'),
            'heldNotice'         => __('Your choice was saved. Because you visited a private page, such as a contact or intake page, analytics stays off until you close your browser.', 'ask-first-analytics'),
            'dismissedNotice'    => __('Analytics stays off. You can choose at any time under Privacy choices.', 'ask-first-analytics'),
            'unavailableNotice'  => __('Optional analytics is not currently enabled on this site.', 'ask-first-analytics'),
            'promptAnnouncement' => __('A privacy choices prompt is now visible.', 'ask-first-analytics'),
            'wpConsentApiActive' => self::wp_consent_api_active(),
        ];

        /**
         * Filters the configuration object passed to the browser consent script.
         *
         * The configuration is rendered as a JSON script element and consumed by
         * consent.js. Use this hook to add custom data attributes or override
         * the storage key for advanced multisite configurations.
         *
         * @since 1.2.0
         *
         * @param array<string, mixed> $config Configuration array.
         * @param array<string, mixed> $settings Effective plugin settings.
         * @param array<string, mixed> $decision Current page policy decision.
         */
        $baseline = $config;
        $config = Ask_First_Analytics_Verification::protect_config(
            (array) apply_filters('ask_first_analytics_consent_config', $config, $settings, $decision), $baseline
        );

        ?>
        <div
            id="ask-first-analytics"
            class="<?php echo esc_attr($root_class); ?>"
            data-analytics-allowed="<?php echo $decision['allowed'] ? 'true' : 'false'; ?>"
            data-service-available="<?php echo $available ? 'true' : 'false'; ?>"
            data-prompt-variant="<?php echo esc_attr($prompt_variant); ?>"
        >
            <script id="ask-first-analytics-config" type="application/json"><?php
                echo wp_json_encode(
                    $config,
                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                );
            ?></script>

            <<?php echo $prompt_element; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

                class="ask-first-analytics-panel ask-first-analytics-prompt"
                data-afa-component="prompt"
                aria-labelledby="ask-first-analytics-prompt-title"
                <?php echo 'dialog' === $prompt_element ? 'aria-describedby="ask-first-analytics-prompt-description"' : ''; ?>

                <?php echo $preview ? '' : 'hidden'; ?>
            >
                <div class="ask-first-analytics-panel__content">
                    <?php echo $media; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

                    <h2
                        id="ask-first-analytics-prompt-title"
                        class="ask-first-analytics-panel__title"
                        data-afa-part="title"
                    >
                        <?php echo esc_html($wording['title']); ?>
                    </h2>
                    <p
                        id="ask-first-analytics-prompt-description"
                        class="ask-first-analytics-panel__description"
                        data-afa-part="description"
                    >
                        <?php echo esc_html($wording['description']); ?>
                    </p>
                    <?php if ('' !== $privacy_url) : ?>
                        <a
                            class="ask-first-analytics-policy-link"
                            data-afa-part="policy"
                            href="<?php echo esc_url($privacy_url); ?>"
                        >
                            <?php echo esc_html($wording['link']); ?>
                        </a>
                    <?php endif; ?>
                    <div
                        class="ask-first-analytics-panel__actions"
                        data-afa-part="actions"
                    >
                        <button
                            class="ask-first-analytics-button ask-first-analytics-button--decision"
                            type="button"
                            data-afa-action="deny"
                        >
                            <?php echo esc_html($wording['deny']); ?>
                        </button>
                        <button
                            class="ask-first-analytics-button ask-first-analytics-button--decision"
                            type="button"
                            data-afa-action="grant"
                        >
                            <?php echo esc_html($wording['grant']); ?>
                        </button>
                    </div>
                </div>
            </<?php echo $prompt_element; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>

            <dialog
                class="ask-first-analytics-panel ask-first-analytics-preferences"
                id="ask-first-analytics-preferences"
                data-afa-component="preferences"
                role="dialog"
                aria-modal="true"
                aria-labelledby="ask-first-analytics-preferences-title"
                hidden
            >
                <form class="ask-first-analytics-panel__content" data-afa-preferences>
                    <h2
                        id="ask-first-analytics-preferences-title"
                        class="ask-first-analytics-panel__title"
                        data-afa-part="title"
                    >
                        <?php esc_html_e('Privacy choices', 'ask-first-analytics'); ?>
                    </h2>
                    <fieldset class="ask-first-analytics-choice" data-afa-part="choice">
                        <legend><?php esc_html_e('Optional analytics', 'ask-first-analytics'); ?></legend>
                        <label class="ask-first-analytics-choice__option">
                            <input type="radio" name="analytics" value="granted">
                            <span><?php esc_html_e('On', 'ask-first-analytics'); ?></span>
                        </label>
                        <label class="ask-first-analytics-choice__option">
                            <input type="radio" name="analytics" value="denied">
                            <span><?php esc_html_e('Off', 'ask-first-analytics'); ?></span>
                        </label>
                    </fieldset>
                    <p class="ask-first-analytics-unavailable" data-afa-unavailable hidden>
                        <?php esc_html_e('Optional analytics is not currently enabled on this site.', 'ask-first-analytics'); ?>
                    </p>
                    <div
                        class="ask-first-analytics-panel__actions"
                        data-afa-part="actions"
                    >
                        <button
                            class="ask-first-analytics-button"
                            type="submit"
                            data-afa-action="save"
                        >
                            <?php esc_html_e('Save choice', 'ask-first-analytics'); ?>
                        </button>
                        <button
                            class="ask-first-analytics-button ask-first-analytics-button--secondary"
                            type="button"
                            data-afa-action="cancel"
                        >
                            <?php esc_html_e('Cancel', 'ask-first-analytics'); ?>
                        </button>
                    </div>
                    <?php if ('' !== $privacy_url) : ?>
                        <a
                            class="ask-first-analytics-policy-link"
                            data-afa-part="policy"
                            href="<?php echo esc_url($privacy_url); ?>"
                        >
                            <?php esc_html_e('Website Privacy Policy', 'ask-first-analytics'); ?>
                        </a>
                    <?php endif; ?>
                </form>
                <p
                    class="ask-first-analytics-status"
                    data-afa-preferences-status
                    aria-live="polite"
                    aria-atomic="true"
                ></p>
            </dialog>

            <p
                class="ask-first-analytics-status"
                data-afa-part="status"
                aria-live="polite"
                aria-atomic="true"
            ></p>
        </div>
        <?php
    }

    /**
     * Banner wording with defaults filled in.
     *
     * @param array<string, mixed> $settings Effective settings.
     * @return array{title: string, description: string, link: string, grant: string, deny: string}
     */
    public static function wording(array $settings): array
    {
        $description = ! empty($settings['healthcare_mode'])
            /* translators: %s: Site name. */
            ? __('%s would like to use Google Analytics to count visits to public pages. If you allow it, Google receives your network (IP) address and which public pages you view, under neutral page names. It is optional and not used for advertising. You can change your choice at any time.', 'ask-first-analytics')
            /* translators: %s: Site name. */
            : __('%s would like to use Google Analytics to count visits. If you allow it, Google receives your network (IP) address and which pages you view. It is optional and not used for advertising. You can change your choice at any time.', 'ask-first-analytics');
        $defaults = [
            'title'       => ['banner_title', __('Your privacy choices', 'ask-first-analytics')],
            'description' => ['banner_description', sprintf($description, (string) $settings['site_name'])],
            'link'        => ['privacy_link_label', __('Learn about website privacy', 'ask-first-analytics')],
            'grant'       => ['grant_button_label', __('Allow analytics', 'ask-first-analytics')],
            'deny'        => ['deny_button_label', __('Continue without analytics', 'ask-first-analytics')],
        ];

        return array_map(
            static fn (array $item): string => '' !== (string) ($settings[$item[0]] ?? '') ? (string) $settings[$item[0]] : $item[1],
            $defaults
        );
    }

    /**
     * Renders a fixed fallback only when analytics is available and the theme
     * has not already placed an explicit control.
     */
    public static function render_fallback_control(): void
    {
        if (
            ! self::should_render_public_ui()
            || self::$explicit_control_rendered
            || (! Ask_First_Analytics_Settings::is_service_available() && ! Ask_First_Analytics_Appearance::is_preview())
        ) {
            return;
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        /**
         * Filters where the automatic privacy control appears.
         *
         * @param string               $position bottom-right, bottom-left or footer.
         * @param array<string, mixed> $settings Canonical plugin settings.
         */
        $position = (string) apply_filters(
            'ask_first_analytics_fallback_position',
            (string) $settings['fallback_position'],
            $settings
        );

        if (! in_array($position, ['bottom-right', 'bottom-left', 'footer'], true)) {
            $position = 'bottom-right';
        }

        echo '<div class="ask-first-analytics-fallback ask-first-analytics-fallback--' . esc_attr($position) . '">';
        echo self::get_privacy_choices_button(false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';
    }

    /**
     * Returns or records the theme/shortcode privacy-choices control.
     */
    public static function get_privacy_choices_button(bool $mark_explicit = true): string
    {
        return self::get_privacy_choices_control([], $mark_explicit);
    }

    /**
     * Builds a theme-safe button or link that opens the preference panel.
     *
     * @param array<string, mixed> $args Rendering options.
     */
    public static function get_privacy_choices_control(array $args = [], bool $mark_explicit = true): string
    {
        $args = wp_parse_args(
            $args,
            [
                'label'   => __('Privacy choices', 'ask-first-analytics'),
                'class'   => '',
                'element' => 'button',
                'href'    => '#ask-first-analytics-preferences',
            ]
        );

        if ($mark_explicit) {
            self::$explicit_control_rendered = true;
        }

        $element = 'a' === strtolower((string) $args['element']) ? 'a' : 'button';
        $extra_classes = is_array($args['class'])
            ? $args['class']
            : preg_split('/\s+/', trim((string) $args['class']));
        $classes = ['ask-first-analytics-launcher'];

        foreach ((array) $extra_classes as $class_name) {
            $class_name = sanitize_html_class((string) $class_name);

            if ('' !== $class_name) {
                $classes[] = $class_name;
            }
        }

        $attributes = sprintf(
            'class="%s" data-afa-component="launcher" data-afa-part="launcher" data-afa-action="open-preferences" aria-controls="ask-first-analytics-preferences" aria-haspopup="dialog"',
            esc_attr(implode(' ', array_unique($classes)))
        );

        if ('a' === $element) {
            $attributes .= ' href="' . esc_url((string) $args['href']) . '"';
        } else {
            $attributes .= ' type="button"';
        }

        $html = sprintf(
            '<%1$s %2$s>%3$s</%1$s>',
            $element,
            $attributes,
            esc_html((string) $args['label'])
        );

        /**
         * Filters the final launcher markup.
         *
         * @param string               $html Rendered button or link.
         * @param array<string, mixed> $args Normalized rendering arguments.
         */
        return (string) apply_filters(
            'ask_first_analytics_launcher_html',
            $html,
            $args
        );
    }

    /**
     * Returns whether this request can contain the local preference UI.
     */
    private static function should_render_public_ui(): bool
    {
        if (is_admin() || wp_doing_ajax()) {
            return false;
        }

        if (
            (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            || is_feed()
            || is_trackback()
            || is_robots()
            || is_favicon()
        ) {
            return false;
        }

        return true;
    }

    /**
     * Uses file modification time during development and the release version
     * when the file cannot be read.
     */
    private static function asset_version(string $path): string
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $modified = @filemtime($path);

            if (false !== $modified) {
                return (string) $modified;
            }
        }

        return ASK_FIRST_ANALYTICS_VERSION;
    }

    /**
     * Registers compatibility with the WP Consent API when present.
     *
     * @see https://wordpress.org/plugins/wp-consent-api/
     */
    private static function register_wp_consent_api(): void
    {
        $plugin = plugin_basename(ASK_FIRST_ANALYTICS_FILE);
        add_filter("wp_consent_api_registered_{$plugin}", '__return_true');

        add_action('plugins_loaded', static function (): void {
            if (! function_exists('wp_add_cookie_info')) {
                return;
            }

            wp_add_cookie_info(
                '_ga',
                'Google Analytics',
                'statistics',
                __('2 years', 'ask-first-analytics'),
                __('Distinguishes unique visitors.', 'ask-first-analytics')
            );
            wp_add_cookie_info(
                '_ga_*',
                'Google Analytics',
                'statistics',
                __('2 years', 'ask-first-analytics'),
                __('Maintains session state.', 'ask-first-analytics')
            );
        });
    }

    /**
     * Returns whether the WP Consent API is available at runtime.
     */
    public static function wp_consent_api_active(): bool
    {
        return function_exists('wp_has_consent');
    }
}

/**
 * Public policy API for themes and site adapters.
 */
function ask_first_analytics_allowed_on_current_request(): bool
{
    return (bool) Ask_First_Analytics_Page_Policy::current_decision()['allowed'];
}

/**
 * Public rendering API for theme footers.
 */
function ask_first_analytics_render_privacy_choices_button(array $args = []): string
{
    $echo = ! array_key_exists('echo', $args) || ! empty($args['echo']);
    unset($args['echo']);

    $html = Ask_First_Analytics_Plugin::get_privacy_choices_control($args);

    if ($echo) {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    return $html;
}

add_action('plugins_loaded', [Ask_First_Analytics_Plugin::class, 'boot']);
Ask_First_Analytics_Notices::register_hooks();
Ask_First_Analytics_Updates::register_hooks();
