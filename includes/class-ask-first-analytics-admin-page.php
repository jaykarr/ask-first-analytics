<?php
/**
 * Streamlined Analytics Privacy administration screen.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Renders the four administrator workflows.
 */
final class Ask_First_Analytics_Admin_Page
{
    private const TABS = [
        'overview'    => 'Overview',
        'content'     => 'Content exclusions',
        'experience'  => 'Visitor experience',
        'diagnostics' => 'Diagnostics',
    ];

    /**
     * Registers page-specific assets.
     */
    public static function register_hooks(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    /**
     * Loads local styles and behavior only on this settings screen.
     */
    public static function enqueue_assets(string $hook_suffix): void
    {
        if ('settings_page_' . Ask_First_Analytics_Settings::PAGE_SLUG !== $hook_suffix) {
            return;
        }

        wp_enqueue_style(
            'ask-first-analytics-admin',
            ASK_FIRST_ANALYTICS_URL . 'assets/admin.css',
            [],
            ASK_FIRST_ANALYTICS_VERSION
        );
        wp_enqueue_script(
            'ask-first-analytics-admin',
            ASK_FIRST_ANALYTICS_URL . 'assets/admin.js',
            [],
            ASK_FIRST_ANALYTICS_VERSION,
            true
        );
    }

    /**
     * Renders the complete screen.
     */
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage analytics privacy.', 'ask-first-analytics'));
        }

        $tab = self::current_tab();
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $effective = Ask_First_Analytics_Settings::get_effective_settings();
        $report = Ask_First_Analytics_Diagnostics::configuration_report($effective);

        ?>
        <div class="wrap afa-admin">
            <div class="afa-admin__header">
                <div>
                    <h1><?php esc_html_e('Ask First Analytics', 'ask-first-analytics'); ?></h1>
                    <p><?php esc_html_e('Consent-first GA4 configuration, content exclusions, and site checks.', 'ask-first-analytics'); ?></p>
                </div>
                <?php self::render_mode_badge($report); ?>
            </div>

            <?php settings_errors(Ask_First_Analytics_Settings::OPTION_NAME); ?>
            <?php self::render_query_notice(); ?>
            <?php self::render_tabs($tab); ?>

            <div class="afa-admin__body">
                <?php
                if ('content' === $tab) {
                    self::render_content($settings);
                } elseif ('experience' === $tab) {
                    self::render_experience($settings, $effective);
                } elseif ('diagnostics' === $tab) {
                    self::render_diagnostics($report);
                } else {
                    self::render_overview($settings, $effective, $report);
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $effective
     * @param array<string, mixed> $report
     */
    private static function render_overview(array $settings, array $effective, array $report): void
    {
        $site_kit = (array) $report['site_kit'];
        $last_scan = (array) $report['last_scan'];
        $excluded_count = count((array) $settings['excluded_page_ids']);
        $privacy_ready = '' !== (string) $effective['privacy_policy_url'];

        self::section_start(
            __('Site readiness', 'ask-first-analytics'),
            __('Resolve known tag conflicts before allowing Ask First Analytics to load GA4.', 'ask-first-analytics')
        );
        ?>
        <div class="afa-status-grid">
            <?php
            self::status_card(
                __('Ask First loader', 'ask-first-analytics'),
                ! empty($settings['enabled']) ? __('Active', 'ask-first-analytics') : __('Off', 'ask-first-analytics'),
                ! empty($settings['enabled']) ? 'good' : 'neutral',
                ! empty($settings['enabled'])
                    ? __('Eligible pages can load GA4 only after a saved grant.', 'ask-first-analytics')
                    : __('No Google tag can be loaded by this plugin.', 'ask-first-analytics')
            );
            self::status_card(
                __('Site Kit placement', 'ask-first-analytics'),
                self::site_kit_status_label($site_kit, (string) $report['environment']),
                ! empty($site_kit['active']) && true === $site_kit['use_snippet'] ? 'bad' : 'good',
                ! empty($site_kit['active'])
                    ? __('Reporting may remain connected, but code placement must be off.', 'ask-first-analytics')
                    : __('Site Kit is not an active tag source.', 'ask-first-analytics')
            );
            self::status_card(
                __('Privacy Policy', 'ask-first-analytics'),
                $privacy_ready ? __('Available', 'ask-first-analytics') : __('Missing', 'ask-first-analytics'),
                $privacy_ready ? 'good' : 'bad',
                $privacy_ready
                    ? (string) $effective['privacy_policy_url']
                    : __('Select a WordPress Privacy Policy page or enter a same-site URL.', 'ask-first-analytics')
            );
            self::status_card(
                __('Content coverage', 'ask-first-analytics'),
                sprintf(
                    /* translators: %d: Number of directly excluded content items. */
                    _n('%d direct exclusion', '%d direct exclusions', $excluded_count, 'ask-first-analytics'),
                    $excluded_count
                ),
                $excluded_count > 0 ? 'good' : 'review',
                __('Review suggested forms, inquiry pages, portals, and confirmations.', 'ask-first-analytics')
            );
            ?>
        </div>
        <?php

        if ([] !== $report['blockers']) {
            ?>
            <div class="notice notice-error inline afa-notice">
                <p><strong><?php esc_html_e('Action needed before enabling analytics', 'ask-first-analytics'); ?></strong></p>
                <ul>
                    <?php foreach ($report['blockers'] as $blocker) : ?>
                        <li><?php echo esc_html((string) $blocker); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (! empty($site_kit['active']) && true === $site_kit['use_snippet']) : ?>
                    <p>
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=googlesitekit-settings#/connected-services/analytics/edit')); ?>">
                            <?php esc_html_e('Open Site Kit Analytics settings', 'ask-first-analytics'); ?>
                        </a>
                    </p>
                <?php endif; ?>
            </div>
            <?php
        }

        if ([] !== $last_scan && ! empty($last_scan['scanned_at'])) {
            printf(
                '<p class="description">%s</p>',
                esc_html(
                    sprintf(
                        /* translators: %s: ISO timestamp. */
                        __('Last rendered-page check: %s', 'ask-first-analytics'),
                        self::format_date((string) $last_scan['scanned_at'])
                    )
                )
            );
        }
        self::section_end();

        self::section_start(
            __('Analytics configuration', 'ask-first-analytics'),
            __('Ask First Analytics must be the only component that places the GA tag.', 'ask-first-analytics')
        );
        ?>
        <form action="options.php" method="post" class="afa-form">
            <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="overview">

            <div class="afa-field">
                <label for="afa-measurement-id"><?php esc_html_e('GA4 measurement ID', 'ask-first-analytics'); ?></label>
                <input
                    id="afa-measurement-id"
                    class="regular-text code"
                    type="text"
                    name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[measurement_id]"
                    value="<?php echo esc_attr((string) $settings['measurement_id']); ?>"
                    placeholder="G-XXXXXXXXXX"
                    autocomplete="off"
                    spellcheck="false"
                >
                <?php if ('' !== (string) ($site_kit['measurement_id'] ?? '')) : ?>
                    <p class="description">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: Measurement ID configured in Site Kit. */
                                __('Site Kit reports %s for this site.', 'ask-first-analytics'),
                                (string) $site_kit['measurement_id']
                            )
                        );
                        ?>
                    </p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('Use the existing GA4 web-stream ID. This is public configuration, not a secret.', 'ask-first-analytics'); ?></p>
                <?php endif; ?>
            </div>

            <div class="afa-field afa-field--switch">
                <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[enabled]" value="0">
                <label>
                    <input
                        type="checkbox"
                        name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[enabled]"
                        value="1"
                        <?php checked(! empty($settings['enabled'])); ?>
                        <?php disabled([] !== $report['blockers'] && empty($settings['enabled'])); ?>
                    >
                    <span>
                        <strong><?php esc_html_e('Enable consent-controlled analytics', 'ask-first-analytics'); ?></strong><br>
                        <?php esc_html_e('Loads GA4 only after consent on a page allowed by the exclusion policy.', 'ask-first-analytics'); ?>
                    </span>
                </label>
            </div>

            <?php submit_button(__('Save analytics settings', 'ask-first-analytics')); ?>
        </form>
        <?php
        self::section_end();
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function render_content(array $settings): void
    {
        $request = [
            'paged'            => isset($_GET['paged']) ? absint($_GET['paged']) : 1,
            's'                => isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '',
            'inventory_view'   => isset($_GET['inventory_view']) ? sanitize_key(wp_unslash((string) $_GET['inventory_view'])) : 'suggested',
            'post_type_filter' => isset($_GET['post_type_filter']) ? sanitize_key(wp_unslash((string) $_GET['post_type_filter'])) : '',
        ];
        $inventory = Ask_First_Analytics_Content_Inventory::query($request);

        self::section_start(
            __('Content inventory', 'ask-first-analytics'),
            __('Suggestions identify likely sensitive surfaces for review; they never exclude content automatically.', 'ask-first-analytics')
        );
        self::render_inventory_filters($request);
        ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="ask_first_analytics_bulk_content">
            <?php wp_nonce_field('ask_first_analytics_bulk_content'); ?>
            <div class="afa-bulk-actions">
                <label for="afa-bulk-operation" class="screen-reader-text"><?php esc_html_e('Bulk action', 'ask-first-analytics'); ?></label>
                <select id="afa-bulk-operation" name="bulk_operation">
                    <option value=""><?php esc_html_e('Bulk actions', 'ask-first-analytics'); ?></option>
                    <option value="exclude"><?php esc_html_e('Exclude from analytics', 'ask-first-analytics'); ?></option>
                    <option value="include"><?php esc_html_e('Remove direct exclusion', 'ask-first-analytics'); ?></option>
                    <option value="reviewed"><?php esc_html_e('Dismiss suggestion', 'ask-first-analytics'); ?></option>
                    <option value="reconsider"><?php esc_html_e('Reconsider suggestion', 'ask-first-analytics'); ?></option>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Apply', 'ask-first-analytics'); ?></button>
            </div>
            <div class="afa-table-scroll">
                <table class="wp-list-table widefat fixed striped table-view-list afa-inventory">
                    <thead>
                        <tr>
                            <td class="manage-column check-column">
                                <input type="checkbox" data-afa-select-all aria-label="<?php esc_attr_e('Select all content on this page', 'ask-first-analytics'); ?>">
                            </td>
                            <th scope="col"><?php esc_html_e('Content', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Type / ID', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Analytics status', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Review evidence', 'ask-first-analytics'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ([] === $inventory['items']) : ?>
                            <tr><td colspan="5"><?php esc_html_e('No content matches this view on the current inventory page.', 'ask-first-analytics'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($inventory['items'] as $item) : ?>
                                <?php self::render_inventory_row($item); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
        <?php
        if (! empty($inventory['capped'])) {
            printf(
                '<div class="notice notice-warning inline"><p>%s</p></div>',
                esc_html__('Showing the first 500 matched items. Use the search field to narrow results.', 'ask-first-analytics')
            );
        }
        ?>
        <?php self::render_inventory_pagination($inventory, $request); ?>
        <?php self::section_end(); ?>

        <?php
        self::section_start(
            __('Advanced exclusion rules', 'ask-first-analytics'),
            __('Use broad rules for entire routes, content types, or embedded blocks.', 'ask-first-analytics'),
            true
        );
        ?>
        <form action="options.php" method="post" class="afa-form">
            <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="content">

            <div class="afa-field">
                <label for="afa-excluded-page-ids"><?php esc_html_e('Direct content IDs', 'ask-first-analytics'); ?></label>
                <textarea id="afa-excluded-page-ids" class="large-text code" rows="3" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[excluded_page_ids]"><?php echo esc_textarea(implode("\n", array_map('strval', $settings['excluded_page_ids']))); ?></textarea>
                <p class="description"><?php esc_html_e('Usually managed with the inventory table. This field supports migration and manual recovery.', 'ask-first-analytics'); ?></p>
            </div>

            <div class="afa-field">
                <label for="afa-excluded-paths"><?php esc_html_e('Excluded path prefixes', 'ask-first-analytics'); ?></label>
                <textarea id="afa-excluded-paths" class="large-text code" rows="4" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[excluded_path_prefixes]"><?php echo esc_textarea(implode("\n", $settings['excluded_path_prefixes'])); ?></textarea>
                <p class="description"><?php esc_html_e('One path per line. /apply matches /apply and its descendants, but not /application.', 'ask-first-analytics'); ?></p>
            </div>

            <fieldset class="afa-field">
                <legend><?php esc_html_e('Excluded content types', 'ask-first-analytics'); ?></legend>
                <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[excluded_post_types][]" value="">
                <div class="afa-check-grid">
                    <?php foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $post_type) : ?>
                        <?php if ('attachment' === $post_type->name) { continue; } ?>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[excluded_post_types][]" value="<?php echo esc_attr($post_type->name); ?>" <?php checked(in_array($post_type->name, $settings['excluded_post_types'], true)); ?>>
                            <?php echo esc_html($post_type->labels->name); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="afa-field">
                <label for="afa-sensitive-blocks"><?php esc_html_e('Sensitive block names', 'ask-first-analytics'); ?></label>
                <textarea id="afa-sensitive-blocks" class="large-text code" rows="4" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[sensitive_block_names]"><?php echo esc_textarea(implode("\n", $settings['sensitive_block_names'])); ?></textarea>
                <p class="description"><?php esc_html_e('One namespace/block name per line, such as acf/site-form.', 'ask-first-analytics'); ?></p>
            </div>

            <div class="afa-field afa-field--switch">
                <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[exclude_logged_in]" value="0">
                <label>
                    <input type="checkbox" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[exclude_logged_in]" value="1" <?php checked(! empty($settings['exclude_logged_in'])); ?>>
                    <span><strong><?php esc_html_e('Disable analytics for logged-in users', 'ask-first-analytics'); ?></strong></span>
                </label>
            </div>

            <?php submit_button(__('Save exclusion rules', 'ask-first-analytics')); ?>
        </form>
        <?php self::section_end(true); ?>
        <?php
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $effective
     */
    private static function render_experience(array $settings, array $effective): void
    {
        self::section_start(
            __('Visitor experience', 'ask-first-analytics'),
            __('Preview the neutral component structure. The active theme supplies its design tokens on the public site.', 'ask-first-analytics')
        );
        ?>
        <div class="afa-experience-grid">
            <form action="options.php" method="post" class="afa-form">
                <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
                <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="experience">

                <div class="afa-field">
                    <label for="afa-site-name"><?php esc_html_e('Site name', 'ask-first-analytics'); ?></label>
                    <input id="afa-site-name" class="regular-text" type="text" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[site_name]" value="<?php echo esc_attr((string) $settings['site_name']); ?>" placeholder="<?php echo esc_attr((string) get_bloginfo('name')); ?>">
                    <p class="description"><?php esc_html_e('Leave empty to use the WordPress site title dynamically.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-privacy-url"><?php esc_html_e('Privacy Policy URL', 'ask-first-analytics'); ?></label>
                    <input id="afa-privacy-url" class="regular-text code" type="url" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[privacy_policy_url]" value="<?php echo esc_attr((string) $settings['privacy_policy_url']); ?>" placeholder="<?php echo esc_attr((string) get_privacy_policy_url()); ?>">
                    <p class="description"><?php esc_html_e('Leave empty to use WordPress’s configured Privacy Policy page.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-banner-description"><?php esc_html_e('Prompt description override', 'ask-first-analytics'); ?></label>
                    <textarea id="afa-banner-description" class="large-text" rows="4" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[banner_description]"><?php echo esc_textarea((string) $settings['banner_description']); ?></textarea>
                    <p class="description"><?php esc_html_e('Optional plain text. Leave empty for the reviewed default.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-prompt-variant"><?php esc_html_e('Initial prompt layout', 'ask-first-analytics'); ?></label>
                    <select id="afa-prompt-variant" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[prompt_variant]">
                        <option value="banner" <?php selected('banner', $settings['prompt_variant']); ?>><?php esc_html_e('Bottom banner (full width)', 'ask-first-analytics'); ?></option>
                        <option value="card-right" <?php selected(in_array($settings['prompt_variant'], ['card-right', 'corner', 'card'], true)); ?>><?php esc_html_e('Card — Bottom right', 'ask-first-analytics'); ?></option>
                        <option value="card-center" <?php selected('card-center', $settings['prompt_variant']); ?>><?php esc_html_e('Card — Bottom center', 'ask-first-analytics'); ?></option>
                        <option value="card-left" <?php selected('card-left', $settings['prompt_variant']); ?>><?php esc_html_e('Card — Bottom left', 'ask-first-analytics'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('The full width banner reserves page space while visible. Card layouts float above the page content without changing the layout.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-fallback-position"><?php esc_html_e('Fallback control position', 'ask-first-analytics'); ?></label>
                    <select id="afa-fallback-position" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[fallback_position]">
                        <option value="bottom-right" <?php selected('bottom-right', $settings['fallback_position']); ?>><?php esc_html_e('Bottom right', 'ask-first-analytics'); ?></option>
                        <option value="bottom-left" <?php selected('bottom-left', $settings['fallback_position']); ?>><?php esc_html_e('Bottom left', 'ask-first-analytics'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('Used only when the theme has not placed the Privacy Choices block, shortcode, or render API.', 'ask-first-analytics'); ?></p>
                </div>

                <?php submit_button(__('Save visitor experience', 'ask-first-analytics')); ?>
            </form>

            <div class="afa-preview" aria-label="<?php esc_attr_e('Consent prompt preview', 'ask-first-analytics'); ?>">
                <span class="afa-preview__eyebrow"><?php esc_html_e('Preview', 'ask-first-analytics'); ?></span>
                <h3><?php esc_html_e('Your privacy choices', 'ask-first-analytics'); ?></h3>
                <p>
                    <?php
                    $description = (string) $settings['banner_description'];
                    if ('' === $description) {
                        $description = sprintf(
                            /* translators: %s: Effective site name. */
                            __('%s uses optional Google Analytics to understand general website use and improve the site. Analytics is not required to use the site.', 'ask-first-analytics'),
                            (string) $effective['site_name']
                        );
                    }
                    echo esc_html($description);
                    ?>
                </p>
                <div class="afa-preview__actions">
                    <span><?php esc_html_e('Allow analytics', 'ask-first-analytics'); ?></span>
                    <span><?php esc_html_e('Continue without analytics', 'ask-first-analytics'); ?></span>
                </div>
                <?php if ('' !== (string) $effective['privacy_policy_url']) : ?>
                    <a href="<?php echo esc_url((string) $effective['privacy_policy_url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Learn about website privacy', 'ask-first-analytics'); ?></a>
                <?php endif; ?>
            </div>
        </div>
        <?php self::section_end(); ?>

        <?php
        self::section_start(
            __('Automatic visitor-choice renewal', 'ask-first-analytics'),
            __('The plugin renews choices automatically when the analytics consent contract materially expands.', 'ask-first-analytics')
        );
        ?>
        <dl class="afa-definition-list">
            <div><dt><?php esc_html_e('Current generation', 'ask-first-analytics'); ?></dt><dd><?php echo esc_html((string) $settings['consent_version']); ?></dd></div>
            <div><dt><?php esc_html_e('Current since', 'ask-first-analytics'); ?></dt><dd><?php echo esc_html(self::format_date((string) $settings['consent_revision_updated_at'])); ?></dd></div>
            <div><dt><?php esc_html_e('Last reason', 'ask-first-analytics'); ?></dt><dd><?php echo esc_html((string) ($settings['consent_revision_reason'] ?: __('Initial consent contract', 'ask-first-analytics'))); ?></dd></div>
        </dl>
        <p class="description"><?php esc_html_e('Measurement destination, visitor wording, Privacy Policy, analytics behavior, and less-protective exclusions can renew choices. Styling and more-protective exclusions do not.', 'ask-first-analytics'); ?></p>

        <details class="afa-advanced-action">
            <summary><?php esc_html_e('Advanced: ask every visitor again', 'ask-first-analytics'); ?></summary>
            <p><?php esc_html_e('Use only for a material policy change the plugin could not observe.', 'ask-first-analytics'); ?></p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-confirm="<?php esc_attr_e('Renew all saved analytics choices? Visitors will be asked again.', 'ask-first-analytics'); ?>">
                <input type="hidden" name="action" value="ask_first_analytics_reset_consent">
                <?php wp_nonce_field('ask_first_analytics_reset_consent'); ?>
                <button type="submit" class="button"><?php esc_html_e('Ask all visitors again', 'ask-first-analytics'); ?></button>
            </form>
        </details>
        <?php self::section_end(); ?>
        <?php
    }

    /**
     * @param array<string, mixed> $report
     */
    private static function render_diagnostics(array $report): void
    {
        $site_kit = (array) $report['site_kit'];
        $last_scan = (array) $report['last_scan'];

        self::section_start(
            __('Analytics-source checks', 'ask-first-analytics'),
            __('Checks use WordPress configuration and same-origin public HTML. They do not execute scripts or contact Google.', 'ask-first-analytics')
        );
        ?>
        <table class="widefat striped afa-diagnostics-table">
            <tbody>
                <tr><th><?php esc_html_e('WordPress environment', 'ask-first-analytics'); ?></th><td><?php echo esc_html((string) $report['environment']); ?></td></tr>
                <tr><th><?php esc_html_e('Ask First loader', 'ask-first-analytics'); ?></th><td><?php echo ! empty($report['enabled']) ? esc_html__('Enabled', 'ask-first-analytics') : esc_html__('Disabled', 'ask-first-analytics'); ?></td></tr>
                <tr><th><?php esc_html_e('Ask First measurement ID', 'ask-first-analytics'); ?></th><td><code><?php echo esc_html((string) ($report['measurement_id'] ?: __('Not configured', 'ask-first-analytics'))); ?></code></td></tr>
                <tr><th><?php esc_html_e('Site Kit', 'ask-first-analytics'); ?></th><td><?php echo esc_html(self::site_kit_status_label($site_kit, (string) $report['environment'])); ?></td></tr>
                <tr><th><?php esc_html_e('Site Kit measurement ID', 'ask-first-analytics'); ?></th><td><code><?php echo esc_html((string) ($site_kit['measurement_id'] ?: __('Not available', 'ask-first-analytics'))); ?></code></td></tr>
                <tr><th><?php esc_html_e('Measurement IDs', 'ask-first-analytics'); ?></th><td><?php echo esc_html(self::id_match_label($site_kit)); ?></td></tr>
            </tbody>
        </table>

        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="afa-scan-action">
            <input type="hidden" name="action" value="ask_first_analytics_run_scan">
            <?php wp_nonce_field('ask_first_analytics_run_scan'); ?>
            <button type="submit" class="button button-primary"><?php esc_html_e('Run initial HTML audit', 'ask-first-analytics'); ?></button>
            <span><?php esc_html_e('Audits the homepage, Privacy Policy, recent content, and excluded pages for initial HTML tag placement.', 'ask-first-analytics'); ?></span>
        </form>
        <?php self::section_end(); ?>

        <?php
        self::section_start(
            __('Last initial HTML audit', 'ask-first-analytics'),
            [] !== $last_scan && ! empty($last_scan['scanned_at'])
                ? sprintf(
                    /* translators: %s: Formatted scan time. */
                    __('Completed %s', 'ask-first-analytics'),
                    self::format_date((string) $last_scan['scanned_at'])
                )
                : __('No audit has been run yet.', 'ask-first-analytics')
        );

        if (empty($last_scan['pages']) || ! is_array($last_scan['pages'])) {
            echo '<p>' . esc_html__('Run the audit to inspect current public HTML for loader and tag placement.', 'ask-first-analytics') . '</p>';
        } else {
            ?>
            <div class="afa-table-scroll">
                <table class="widefat striped afa-scan-results">
                    <thead><tr><th><?php esc_html_e('URL', 'ask-first-analytics'); ?></th><th><?php esc_html_e('Result', 'ask-first-analytics'); ?></th><th><?php esc_html_e('Source evidence', 'ask-first-analytics'); ?></th><th><?php esc_html_e('IDs observed', 'ask-first-analytics'); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($last_scan['pages'] as $page) : ?>
                            <?php
                            $evidence = [];
                            if (($page['source'] ?? '') === 'ask_first_analytics' || ! empty($page['afa_present'])) {
                                $evidence[] = __('Ask First Analytics loader present', 'ask-first-analytics');
                            }
                            if (! empty($page['signals']) && is_array($page['signals'])) {
                                $evidence = array_merge($evidence, $page['signals']);
                            }
                            $evidence_text = implode(', ', array_unique($evidence));
                            if ('' === $evidence_text) {
                                $evidence_text = (string) ($page['message'] ?? __('Clean initial HTML (No static tracking tags)', 'ask-first-analytics'));
                            }
                            ?>
                            <tr>
                                <td><a href="<?php echo esc_url((string) ($page['url'] ?? '')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html((string) ($page['url'] ?? '')); ?></a></td>
                                <td><?php echo esc_html(self::scan_result_label((array) $page)); ?></td>
                                <td><?php echo esc_html($evidence_text); ?></td>
                                <td><code><?php echo esc_html(implode(', ', (array) ($page['ids'] ?? [])) ?: '—'); ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
        }
        ?>
        <p class="description"><?php esc_html_e('Ask First Analytics loads Google Analytics in the browser after visitor consent. This audit verifies that Ask First Analytics is enqueued and that no unconsented static tracking scripts exist in the initial HTML before consent.', 'ask-first-analytics'); ?></p>
        <?php self::section_end(); ?>

        <?php
        self::section_start(
            __('Active plugins to review', 'ask-first-analytics'),
            __('These plugins have names commonly associated with analytics or script insertion. Presence alone does not prove tag placement.', 'ask-first-analytics'),
            true
        );
        if ([] === $report['candidate_plugins']) {
            echo '<p>' . esc_html__('No candidate plugins were identified by name.', 'ask-first-analytics') . '</p>';
        } else {
            echo '<ul class="ul-disc">';
            foreach ($report['candidate_plugins'] as $plugin) {
                echo '<li><strong>' . esc_html((string) $plugin['name']) . '</strong> <code>' . esc_html((string) $plugin['file']) . '</code></li>';
            }
            echo '</ul>';
        }
        self::section_end(true);
    }

    /**
     * @param array<string, mixed> $request
     */
    private static function render_inventory_filters(array $request): void
    {
        ?>
        <form method="get" action="<?php echo esc_url(admin_url('options-general.php')); ?>" class="afa-inventory-filters">
            <input type="hidden" name="page" value="<?php echo esc_attr(Ask_First_Analytics_Settings::PAGE_SLUG); ?>">
            <input type="hidden" name="tab" value="content">
            <label>
                <span class="screen-reader-text"><?php esc_html_e('Inventory view', 'ask-first-analytics'); ?></span>
                <select name="inventory_view">
                    <option value="suggested" <?php selected('suggested', $request['inventory_view']); ?>><?php esc_html_e('Suggested for review', 'ask-first-analytics'); ?></option>
                    <option value="excluded" <?php selected('excluded', $request['inventory_view']); ?>><?php esc_html_e('Excluded', 'ask-first-analytics'); ?></option>
                    <option value="allowed" <?php selected('allowed', $request['inventory_view']); ?>><?php esc_html_e('Allowed and not suggested', 'ask-first-analytics'); ?></option>
                    <option value="all" <?php selected('all', $request['inventory_view']); ?>><?php esc_html_e('All content', 'ask-first-analytics'); ?></option>
                </select>
            </label>
            <label>
                <span class="screen-reader-text"><?php esc_html_e('Content type', 'ask-first-analytics'); ?></span>
                <select name="post_type_filter">
                    <option value=""><?php esc_html_e('All content types', 'ask-first-analytics'); ?></option>
                    <?php foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $post_type) : ?>
                        <?php if ('attachment' === $post_type->name) { continue; } ?>
                        <option value="<?php echo esc_attr($post_type->name); ?>" <?php selected($post_type->name, $request['post_type_filter']); ?>><?php echo esc_html($post_type->labels->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span class="screen-reader-text"><?php esc_html_e('Search content', 'ask-first-analytics'); ?></span>
                <input type="search" name="s" value="<?php echo esc_attr((string) $request['s']); ?>" placeholder="<?php esc_attr_e('Search title or content', 'ask-first-analytics'); ?>">
            </label>
            <button type="submit" class="button"><?php esc_html_e('Filter', 'ask-first-analytics'); ?></button>
        </form>
        <?php
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function render_inventory_row(array $item): void
    {
        $status_class = ! empty($item['excluded']) ? 'good' : (! empty($item['suggested']) ? 'review' : 'neutral');
        $status_label = ! empty($item['excluded'])
            ? __('Excluded', 'ask-first-analytics')
            : (! empty($item['suggested']) ? __('Review suggested', 'ask-first-analytics') : __('Allowed', 'ask-first-analytics'));
        ?>
        <tr>
            <th scope="row" class="check-column"><input type="checkbox" name="content_ids[]" value="<?php echo esc_attr((string) $item['id']); ?>" data-afa-row-checkbox aria-label="<?php echo esc_attr(sprintf(__('Select %s', 'ask-first-analytics'), (string) $item['title'])); ?>"></th>
            <td class="column-primary">
                <strong><a href="<?php echo esc_url((string) $item['edit_url']); ?>"><?php echo esc_html((string) $item['title']); ?></a></strong>
                <div class="row-actions">
                    <span><a href="<?php echo esc_url((string) $item['preview_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo 'publish' === $item['post_status'] ? esc_html__('View', 'ask-first-analytics') : esc_html__('Preview', 'ask-first-analytics'); ?></a></span>
                    <?php if ('' !== (string) $item['url']) : ?><span> | <code><?php echo esc_html((string) wp_parse_url((string) $item['url'], PHP_URL_PATH)); ?></code></span><?php endif; ?>
                </div>
            </td>
            <td><?php echo esc_html((string) $item['post_type_label']); ?><br><code>#<?php echo esc_html((string) $item['id']); ?></code></td>
            <td><span class="afa-status-pill afa-status-pill--<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
                <?php if (! empty($item['reviewed'])) : ?><br><small><?php esc_html_e('Suggestion dismissed', 'ask-first-analytics'); ?></small><?php endif; ?>
            </td>
            <td>
                <?php if (! empty($item['exclusion_reasons'])) : ?>
                    <strong><?php echo esc_html(implode(', ', array_map([self::class, 'exclusion_reason_label'], $item['exclusion_reasons']))); ?></strong>
                <?php endif; ?>
                <?php if (! empty($item['suggestion_labels'])) : ?>
                    <ul class="afa-reasons">
                        <?php foreach ($item['suggestion_labels'] as $label) : ?><li><?php echo esc_html((string) $label); ?></li><?php endforeach; ?>
                    </ul>
                <?php elseif (empty($item['exclusion_reasons'])) : ?>
                    <span aria-hidden="true">—</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    /**
     * @param array<string, mixed> $inventory
     * @param array<string, mixed> $request
     */
    private static function render_inventory_pagination(array $inventory, array $request): void
    {
        if ((int) $inventory['pages'] < 2) {
            return;
        }

        $base = add_query_arg(
            [
                'page'             => Ask_First_Analytics_Settings::PAGE_SLUG,
                'tab'              => 'content',
                'inventory_view'   => $request['inventory_view'],
                'post_type_filter' => $request['post_type_filter'],
                's'                => $request['s'],
                'paged'            => '%#%',
            ],
            admin_url('options-general.php')
        );
        $links = paginate_links(
            [
                'base'      => $base,
                'format'    => '',
                'current'   => (int) $inventory['page'],
                'total'     => (int) $inventory['pages'],
                'type'      => 'list',
                'prev_text' => __('Previous', 'ask-first-analytics'),
                'next_text' => __('Next', 'ask-first-analytics'),
            ]
        );

        if (is_string($links)) {
            echo '<nav class="afa-pagination" aria-label="' . esc_attr__('Content inventory pages', 'ask-first-analytics') . '">' . wp_kses_post($links) . '</nav>';
        }
    }

    /**
     * @param array<string, mixed> $report
     */
    private static function render_mode_badge(array $report): void
    {
        $class = ! empty($report['enabled']) ? 'good' : ([] === $report['blockers'] ? 'review' : 'bad');
        $label = ! empty($report['enabled'])
            ? __('Analytics active', 'ask-first-analytics')
            : ([] === $report['blockers'] ? __('Ready to enable', 'ask-first-analytics') : __('Setup action needed', 'ask-first-analytics'));
        echo '<span class="afa-mode-badge afa-mode-badge--' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }

    private static function render_tabs(string $current): void
    {
        echo '<nav class="nav-tab-wrapper afa-tabs" aria-label="' . esc_attr__('Analytics Privacy sections', 'ask-first-analytics') . '">';
        foreach (self::TABS as $slug => $label) {
            $url = add_query_arg(
                ['page' => Ask_First_Analytics_Settings::PAGE_SLUG, 'tab' => $slug],
                admin_url('options-general.php')
            );
            printf(
                '<a class="nav-tab %s" href="%s"%s>%s</a>',
                $current === $slug ? 'nav-tab-active' : '',
                esc_url($url),
                $current === $slug ? ' aria-current="page"' : '',
                esc_html($label)
            );
        }
        echo '</nav>';
    }

    private static function current_tab(): string
    {
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : 'overview';

        return isset(self::TABS[$tab]) ? $tab : 'overview';
    }

    private static function render_query_notice(): void
    {
        if (isset($_GET['afa_scan']) && 'complete' === sanitize_key(wp_unslash((string) $_GET['afa_scan']))) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Rendered-page checks completed.', 'ask-first-analytics') . '</p></div>';
        }
        if (isset($_GET['afa_bulk']) && 'complete' === sanitize_key(wp_unslash((string) $_GET['afa_bulk']))) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Content review choices updated.', 'ask-first-analytics') . '</p></div>';
        }
        if (isset($_GET['afa_reset']) && 'complete' === sanitize_key(wp_unslash((string) $_GET['afa_reset']))) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Visitors will be asked for a fresh analytics choice.', 'ask-first-analytics') . '</p></div>';
        }
    }

    private static function section_start(string $title, string $description = '', bool $collapsible = false): void
    {
        if ($collapsible) {
            echo '<details class="afa-section afa-section--details"><summary><span>' . esc_html($title) . '</span></summary><div class="afa-section__content">';
        } else {
            echo '<section class="afa-section"><div class="afa-section__content"><h2>' . esc_html($title) . '</h2>';
        }

        if ('' !== $description) {
            echo '<p class="afa-section__intro">' . esc_html($description) . '</p>';
        }
    }

    private static function section_end(bool $collapsible = false): void
    {
        echo $collapsible ? '</div></details>' : '</div></section>';
    }

    private static function status_card(string $title, string $value, string $state, string $description): void
    {
        ?>
        <article class="afa-status-card afa-status-card--<?php echo esc_attr($state); ?>">
            <span><?php echo esc_html($title); ?></span>
            <strong><?php echo esc_html($value); ?></strong>
            <p><?php echo esc_html($description); ?></p>
        </article>
        <?php
    }

    /**
     * @param array<string, mixed> $site_kit
     */
    private static function site_kit_status_label(array $site_kit, string $environment): string
    {
        if (empty($site_kit['installed'])) {
            return __('Not installed', 'ask-first-analytics');
        }
        if (empty($site_kit['active'])) {
            return __('Installed, inactive', 'ask-first-analytics');
        }
        if (true === $site_kit['use_snippet']) {
            return 'production' === $environment
                ? __('Configured to place GA code', 'ask-first-analytics')
                : sprintf(
                    /* translators: %s: WordPress environment name. */
                    __('Configured to place GA code; suppressed in %s', 'ask-first-analytics'),
                    $environment
                );
        }
        if (false === $site_kit['use_snippet']) {
            return __('Connected, code placement off', 'ask-first-analytics');
        }
        return __('Active, placement status unknown', 'ask-first-analytics');
    }

    /**
     * @param array<string, mixed> $site_kit
     */
    private static function id_match_label(array $site_kit): string
    {
        if (true === $site_kit['measurement_matches']) {
            return __('Match', 'ask-first-analytics');
        }
        if (false === $site_kit['measurement_matches']) {
            return __('Conflict', 'ask-first-analytics');
        }
        return __('Not enough information', 'ask-first-analytics');
    }

    /**
     * @param array<string, mixed> $page
     */
    private static function scan_result_label(array $page): string
    {
        if (! empty($page['competing_tag_observed'])) {
            return __('Competing static tag detected', 'ask-first-analytics');
        }

        if (($page['source'] ?? '') === 'ask_first_analytics' || ! empty($page['afa_present'])) {
            return __('Managed by Ask First Analytics', 'ask-first-analytics');
        }

        return match ((string) ($page['status'] ?? '')) {
            'checked'     => __('No Google tag or Ask First loader in initial HTML', 'ask-first-analytics'),
            'unavailable' => __('Could not retrieve this page', 'ask-first-analytics'),
            'http_error'  => __('Page returned an HTTP error', 'ask-first-analytics'),
            default       => __('Unknown', 'ask-first-analytics'),
        };
    }

    private static function exclusion_reason_label(string $reason): string
    {
        $labels = [
            'excluded_page_id'    => __('Direct page selection', 'ask-first-analytics'),
            'sensitive_post_meta' => __('Sensitive-page checkbox', 'ask-first-analytics'),
            'excluded_post_type'  => __('Content-type rule', 'ask-first-analytics'),
            'excluded_path'       => __('Path rule', 'ask-first-analytics'),
            'sensitive_block'     => __('Sensitive block', 'ask-first-analytics'),
        ];

        return $labels[$reason] ?? $reason;
    }

    private static function format_date(string $value): string
    {
        if ('' === $value) {
            return __('Not recorded yet', 'ask-first-analytics');
        }

        $timestamp = strtotime($value);

        if (false === $timestamp) {
            return $value;
        }

        $formatted = wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);

        return false !== $formatted ? $formatted : $value;
    }
}
