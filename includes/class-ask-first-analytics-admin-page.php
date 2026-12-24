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
        'overview'    => 'Setup',
        'content'     => 'Pages',
        'experience'  => 'Consent prompt',
        'diagnostics' => 'Site checks',
        'verification' => 'Site review',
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
            ASK_FIRST_ANALYTICS_VERSION . '-' . (string) filemtime(ASK_FIRST_ANALYTICS_DIR . 'assets/admin.css')
        );
        wp_enqueue_script(
            'ask-first-analytics-admin',
            ASK_FIRST_ANALYTICS_URL . 'assets/admin.js',
            [],
            ASK_FIRST_ANALYTICS_VERSION . '-' . (string) filemtime(ASK_FIRST_ANALYTICS_DIR . 'assets/admin.js'),
            true
        );
        wp_localize_script('ask-first-analytics-admin', 'afaAdminMessages', [
            'selected' => __('Selected: %d', 'ask-first-analytics'),
            'receiptLoaded' => __('Receipt loaded. Save the site review to validate it.', 'ask-first-analytics'),
            'receiptInvalid' => __('Choose a valid JSON object receipt. The existing text has been kept.', 'ask-first-analytics'),
            'receiptTooLarge' => __('The receipt must be 64 KiB or smaller. The existing text has been kept.', 'ask-first-analytics'),
            'receiptUnreadable' => __('The file could not be read. Paste the receipt below instead.', 'ask-first-analytics'),
        ]);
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
        $report['qualification_mode'] = Ask_First_Analytics_Verification::qualification_mode();

        ?>
        <div class="wrap afa-admin">
            <div class="afa-admin__header">
                <div>
                    <h1><?php esc_html_e('Ask First Analytics', 'ask-first-analytics'); ?></h1>
                    <p><?php esc_html_e('Set up analytics, choose eligible pages, and maintain your site review.', 'ask-first-analytics'); ?></p>
                </div>
                <?php self::render_mode_badge($report, $settings); ?>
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
                } elseif ('verification' === $tab) {
                    self::render_verification($effective, $report);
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
    /** The next task comes from current evidence, never a separate wizard flag. */
    public static function setup_tasks(array $settings, array $report, int $approved_count): array
    {
        $healthcare = ! empty($settings['healthcare_mode']);
        $configured = Ask_First_Analytics_Settings::is_valid_measurement_id((string) ($settings['measurement_id'] ?? ''))
            && '' !== (string) ($settings['privacy_policy_url'] ?? '');
        $tasks = [
            ['id' => 'config', 'title' => __('Add analytics details', 'ask-first-analytics'),
                'description' => __('Connect a GA4 measurement ID and your same-site privacy notice.', 'ask-first-analytics'),
                'complete' => $configured, 'tab' => 'overview', 'anchor' => 'afa-analytics-details', 'action' => __('Add analytics details', 'ask-first-analytics')],
        ];
        if ($healthcare) {
            $tasks[] = ['id' => 'pages', 'title' => __('Choose public pages', 'ask-first-analytics'),
                'description' => __('Review the actual pages. Approve public content and keep patient workflows excluded.', 'ask-first-analytics'),
                'complete' => $approved_count > 0, 'tab' => 'content', 'anchor' => '', 'action' => __('Choose public pages', 'ask-first-analytics')];
        }
        $tasks[] = ['id' => 'checks', 'title' => __('Check other tag sources', 'ask-first-analytics'),
            'description' => $healthcare ? __('Resolve competing tags and run a complete, current initial HTML check.', 'ask-first-analytics')
                : __('Resolve known competing tags. An initial HTML check can help find them.', 'ask-first-analytics'),
            'complete' => empty($report['source_blockers']) && (! $healthcare || ($report['scan_status'] ?? '') === 'checked'),
            'tab' => 'diagnostics', 'anchor' => '', 'action' => __('Run site checks', 'ask-first-analytics')];
        if ($healthcare) {
            $tasks[] = ['id' => 'review', 'title' => __('Complete the site review', 'ask-first-analytics'),
                'description' => __('Review Google settings and site evidence, then import the acceptance receipt.', 'ask-first-analytics'),
                'complete' => ($report['verification']['status'] ?? '') === 'verified',
                'tab' => 'verification', 'anchor' => '', 'action' => __('Complete site review', 'ask-first-analytics')];
        }
        $tasks[] = ['id' => 'enable', 'title' => __('Turn on analytics', 'ask-first-analytics'),
            'description' => __('Enable collection after the setup requirements are met. Visitor consent is still required.', 'ask-first-analytics'),
            'complete' => ! empty($settings['enabled']) && ! empty($report['ready']) && (! $healthcare || $approved_count > 0),
            'tab' => 'overview', 'anchor' => 'afa-collection', 'action' => __('Turn on analytics', 'ask-first-analytics')];
        return $tasks;
    }

    public static function collection_state(array $settings, array $report, int $approved_count): array
    {
        $ready = ! empty($report['ready']) && (empty($settings['healthcare_mode']) || $approved_count > 0);
        if (! empty($settings['enabled'])) {
            if (! $ready) {
                return ['label' => __('Analytics paused', 'ask-first-analytics'), 'tone' => 'review',
                    'description' => __('The switch is on, but current requirements block collection. Complete the next task or turn the switch off below.', 'ask-first-analytics')];
            }
            if (! empty($report['qualification_mode'])) {
                return ['label' => __('Test collection enabled', 'ask-first-analytics'), 'tone' => 'review',
                    'description' => __('Only synthetic commissioning is permitted. The production site review is still required.', 'ask-first-analytics')];
            }
            return ['label' => __('Analytics enabled', 'ask-first-analytics'), 'tone' => 'good',
                'description' => __('Eligible pages may collect after visitor consent. This status is not a record of live traffic.', 'ask-first-analytics')];
        }
        return $ready
            ? ['label' => ! empty($report['qualification_mode']) ? __('Test collection ready', 'ask-first-analytics') : __('Analytics ready', 'ask-first-analytics'), 'tone' => 'neutral', 'description' => ! empty($report['qualification_mode']) ? __('Synthetic test collection can be enabled. A completed production site review is still required.', 'ask-first-analytics') : __('Setup requirements are met. Collection stays off until you enable it.', 'ask-first-analytics')]
            : ['label' => __('Analytics off', 'ask-first-analytics'), 'tone' => 'neutral', 'description' => __('No analytics loads through this plugin. Work through the setup tasks below.', 'ask-first-analytics')];
    }

    private static function tab_url(string $tab, string $anchor = ''): string
    {
        return add_query_arg(['page' => Ask_First_Analytics_Settings::PAGE_SLUG, 'tab' => $tab], admin_url('options-general.php'))
            . ('' !== $anchor ? '#' . $anchor : '');
    }

    public static function eligible_approved_count(array $settings): int
    {
        $count = 0;
        foreach (Ask_First_Analytics_Healthcare::approved_posts() as $page) {
            if ([] === Ask_First_Analytics_Page_Policy::reasons_for_post((int) $page['id'], $settings)) {
                ++$count;
            }
        }
        return $count;
    }

    private static function render_overview(array $settings, array $effective, array $report): void
    {
        $approved_count = self::eligible_approved_count($settings);
        $tasks = self::setup_tasks($effective, $report, $approved_count);
        $state = self::collection_state($settings, $report, $approved_count);
        $next = null;
        foreach ($tasks as $task) {
            if (! $task['complete']) { $next = $task; break; }
        }
        ?>
        <section class="afa-next-action" aria-labelledby="afa-next-title" data-afa-next-task="<?php echo esc_attr($next['id'] ?? 'complete'); ?>">
            <div class="afa-next-action__body">
                <span class="afa-status-pill afa-status-pill--<?php echo esc_attr($state['tone']); ?>"><?php echo esc_html($state['label']); ?></span>
                <h2 id="afa-next-title"><?php echo esc_html($next ? $next['title'] : __('Setup complete', 'ask-first-analytics')); ?></h2>
                <p><?php echo esc_html($state['description']); ?></p>
                <?php if ($next) : ?><p><?php echo esc_html($next['description']); ?></p><?php endif; ?>
            </div>
            <?php if ($next) : ?><a class="button button-primary" href="<?php echo esc_url(self::tab_url($next['tab'], $next['anchor'])); ?>"><?php echo esc_html($next['action']); ?></a><?php endif; ?>
        </section>
        <?php
        self::section_start(__('Setup checklist', 'ask-first-analytics'),
            __('Each task reflects the current configuration and evidence. Changes may make a completed task need attention again.', 'ask-first-analytics'));
        ?>
        <ol class="afa-setup-steps">
            <?php foreach ($tasks as $task) : ?>
                <?php $current = $next && $next['id'] === $task['id']; ?>
                <li class="afa-setup-step afa-setup-step--<?php echo $task['complete'] ? 'complete' : ($current ? 'current' : 'pending'); ?>" data-afa-setup-step="<?php echo esc_attr($task['id']); ?>">
                    <div class="afa-setup-step__body"><strong><?php echo esc_html($task['title']); ?></strong><p><?php echo esc_html($task['description']); ?></p></div>
                    <span class="afa-setup-step__status"><?php echo $task['complete'] ? esc_html__('Complete', 'ask-first-analytics') : ($current ? esc_html__('Next task', 'ask-first-analytics') : esc_html__('Pending', 'ask-first-analytics')); ?></span>
                    <a class="afa-setup-step__action" href="<?php echo esc_url(self::tab_url($task['tab'], $task['anchor'])); ?>"><?php echo $task['complete'] ? esc_html__('Review', 'ask-first-analytics') : esc_html($task['action']); ?></a>
                </li>
            <?php endforeach; ?>
        </ol>
        <p><a href="<?php echo esc_url(self::tab_url('experience')); ?>"><?php esc_html_e('Review the consent prompt before running site tests', 'ask-first-analytics'); ?></a></p>
        <?php self::section_end(); ?>
        <?php self::section_start(__('Analytics details', 'ask-first-analytics'), __('Use the GA4 web-stream measurement ID, which begins with G-. Property and stream numeric IDs are recorded later in Site review.', 'ask-first-analytics')); ?>
        <form id="afa-analytics-details" action="options.php" method="post" class="afa-form">
            <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="overview">
            <div class="afa-field">
                <label for="afa-measurement-id"><?php esc_html_e('GA4 measurement ID', 'ask-first-analytics'); ?></label>
                <input id="afa-measurement-id" class="regular-text code" type="text" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[measurement_id]" value="<?php echo esc_attr((string) $settings['measurement_id']); ?>" placeholder="G-XXXXXXXXXX" autocomplete="off" spellcheck="false" aria-describedby="afa-measurement-help">
                <p id="afa-measurement-help" class="description"><?php esc_html_e('In Google Analytics: Admin → Data streams → select your web stream → Measurement ID.', 'ask-first-analytics'); ?></p>
                <?php if (! empty($report['site_kit']['measurement_id'])) : ?><p class="description"><?php echo esc_html(sprintf(__('Site Kit currently reports %s. Confirm it is the intended destination.', 'ask-first-analytics'), $report['site_kit']['measurement_id'])); ?></p><?php endif; ?>
            </div>
            <div class="afa-field">
                <label for="afa-setup-privacy-url"><?php esc_html_e('Privacy Policy URL', 'ask-first-analytics'); ?></label>
                <input id="afa-setup-privacy-url" class="regular-text code" type="url" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[privacy_policy_url]" value="<?php echo esc_attr((string) $settings['privacy_policy_url']); ?>" placeholder="<?php echo esc_attr((string) get_privacy_policy_url()); ?>" aria-describedby="afa-privacy-help">
                <p id="afa-privacy-help" class="description"><?php esc_html_e('Leave blank to use the Privacy Policy selected in WordPress. The page must belong to this site.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(admin_url('options-privacy.php')); ?>"><?php esc_html_e('Open WordPress privacy settings', 'ask-first-analytics'); ?></a></p>
            </div>
            <?php submit_button(__('Save analytics details', 'ask-first-analytics')); ?>
        </form>
        <?php self::section_end(); ?>
        <?php self::section_start(__('Collection control', 'ask-first-analytics'), $state['description']); ?>
        <form id="afa-collection" action="options.php" method="post" class="afa-form">
            <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="overview">
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[enabled]" value="0">
            <div class="afa-field afa-field--switch"><label>
                <input type="checkbox" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[enabled]" value="1" <?php checked(! empty($settings['enabled'])); ?> <?php disabled((! $report['ready'] || (! empty($settings['healthcare_mode']) && $approved_count === 0)) && empty($settings['enabled'])); ?> aria-describedby="afa-collection-help">
                <span><strong><?php echo ! empty($report['qualification_mode']) ? esc_html__('Enable synthetic test collection', 'ask-first-analytics') : esc_html__('Enable consent-controlled analytics', 'ask-first-analytics'); ?></strong></span>
            </label></div>
            <p id="afa-collection-help" class="description"><?php esc_html_e('The switch never overrides page restrictions or visitor consent. You can always turn it off, including while collection is paused.', 'ask-first-analytics'); ?></p>
            <?php if (! empty($report['blockers'])) : ?><details><summary><?php esc_html_e('Requirements still blocking collection', 'ask-first-analytics'); ?></summary><ul class="ul-disc"><?php foreach ($report['blockers'] as $blocker) : ?><li><?php echo esc_html($blocker); ?></li><?php endforeach; ?></ul></details><?php endif; ?>
            <?php submit_button(__('Save collection setting', 'ask-first-analytics')); ?>
        </form>
        <?php self::section_end(); ?>
        <?php self::section_start(__('Protection profile', 'ask-first-analytics'), ! empty($settings['healthcare_mode']) ? __('Healthcare safeguards are on. Unreviewed pages and patient workflows stay off.', 'ask-first-analytics') : __('General-site mode is selected. Healthcare approval and evidence gates are not applied.', 'ask-first-analytics'), true); ?>
        <form action="options.php" method="post" class="afa-form" data-afa-confirm="<?php esc_attr_e('Change the protection profile? This renews visitor choices and requires a fresh review. General-site mode removes healthcare safeguards.', 'ask-first-analytics'); ?>">
            <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
            <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[healthcare_mode]" value="0">
            <div class="afa-field afa-field--switch"><label><input type="checkbox" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[healthcare_mode]" value="1" <?php checked(! empty($settings['healthcare_mode'])); ?>><span><strong><?php esc_html_e('Use restricted healthcare mode', 'ask-first-analytics'); ?></strong></span></label></div>
            <p><?php esc_html_e('Turning this off removes the healthcare review gates. It is not a way to approve healthcare use. Consent is not HIPAA authorization, and Google Analytics must never receive PHI.', 'ask-first-analytics'); ?></p>
            <?php submit_button(__('Save protection profile', 'ask-first-analytics'), 'secondary'); ?>
        </form>
        <?php self::section_end(true);
    }

    /** @param array<string, mixed> $settings */
    private static function render_content(array $settings): void
    {
        $request = [
            'paged'            => isset($_GET['paged']) ? absint($_GET['paged']) : 1,
            's'                => isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '',
            'inventory_view'   => isset($_GET['inventory_view']) ? sanitize_key(wp_unslash((string) $_GET['inventory_view'])) : 'all',
            'post_type_filter' => isset($_GET['post_type_filter']) ? sanitize_key(wp_unslash((string) $_GET['post_type_filter'])) : '',
        ];
        if ('excluded' === $request['inventory_view']) {
            $request['inventory_view'] = 'blocked';
        } elseif ('allowed' === $request['inventory_view']) {
            $request['inventory_view'] = ! empty($settings['healthcare_mode']) ? 'approved' : 'all';
        }
        $inventory = Ask_First_Analytics_Content_Inventory::query($request);

        self::section_start(
            __('Choose pages for analytics', 'ask-first-analytics'),
            __('Open each candidate page before deciding. Patient forms, accounts and appointment workflows stay excluded. Approving a public page does not turn analytics on.', 'ask-first-analytics')
        );
        ?>
        <div class="afa-page-summary"><p><?php echo esc_html(sprintf(__('%d pages shown in this view. Unreviewed and changed pages stay off in healthcare mode.', 'ask-first-analytics'), count($inventory['items']))); ?></p>
            <p class="description"><?php esc_html_e('Review again means the page changed after approval. Excluded means a page rule or sensitive-content restriction takes precedence.', 'ask-first-analytics'); ?></p>
        </div>
        <?php
        self::render_inventory_filters($request);
        ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-inventory-form>
            <input type="hidden" name="action" value="ask_first_analytics_bulk_content">
            <?php wp_nonce_field('ask_first_analytics_bulk_content'); ?>
            <div class="afa-bulk-actions">
                <label class="afa-select-shown"><input type="checkbox" data-afa-select-all aria-label="<?php esc_attr_e('Select all content on this page', 'ask-first-analytics'); ?>"> <?php esc_html_e('Select shown pages', 'ask-first-analytics'); ?></label>
                <label for="afa-bulk-operation" class="screen-reader-text"><?php esc_html_e('Bulk action', 'ask-first-analytics'); ?></label>
                <select id="afa-bulk-operation" name="bulk_operation">
                    <option value=""><?php esc_html_e('Choose an action', 'ask-first-analytics'); ?></option>
                    <option value="exclude"><?php esc_html_e('Exclude from analytics', 'ask-first-analytics'); ?></option>
                    <option value="include"><?php esc_html_e('Remove direct exclusion', 'ask-first-analytics'); ?></option>
                    <option value="approve"><?php esc_html_e('Approve reviewed public page', 'ask-first-analytics'); ?></option>
                    <option value="revoke"><?php esc_html_e('Revoke public-page approval', 'ask-first-analytics'); ?></option>
                    <optgroup label="<?php esc_attr_e('Suggestion notes (not page approval)', 'ask-first-analytics'); ?>">
                        <option value="reviewed"><?php esc_html_e('Dismiss suggestion', 'ask-first-analytics'); ?></option>
                        <option value="reconsider"><?php esc_html_e('Reconsider suggestion', 'ask-first-analytics'); ?></option>
                    </optgroup>
                </select>
                <button type="submit" class="button" data-afa-bulk-submit><?php esc_html_e('Apply to selected pages', 'ask-first-analytics'); ?></button>
                <span data-afa-selection-status aria-live="polite" aria-atomic="true"><?php esc_html_e('Selected: 0', 'ask-first-analytics'); ?></span>
            </div>
            <div class="afa-table-scroll">
                <table class="wp-list-table widefat fixed striped table-view-list afa-inventory">
                    <thead>
                        <tr>
                            <th scope="col" class="manage-column check-column"><span class="screen-reader-text"><?php esc_html_e('Selection', 'ask-first-analytics'); ?></span></th>
                            <th scope="col"><?php esc_html_e('Content', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Type / ID', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Page decision', 'ask-first-analytics'); ?></th>
                            <th scope="col"><?php esc_html_e('Why / next action', 'ask-first-analytics'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ([] === $inventory['items']) : ?>
                            <tr><td colspan="5"><?php esc_html_e('No pages match these filters. Try All pages or clear the search.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(self::tab_url('content')); ?>"><?php esc_html_e('Show all pages', 'ask-first-analytics'); ?></a></td></tr>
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
            __('For developers and sites with custom routes or embedded content. Page approvals cannot override these exclusions.', 'ask-first-analytics'),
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
                <p class="description"><?php esc_html_e('Logged-in users are always excluded in restricted healthcare mode, regardless of this general-site setting.', 'ask-first-analytics'); ?></p>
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
            __('Consent prompt', 'ask-first-analytics'),
            __('Review visitor wording before site testing. The text preview updates as you edit; your theme supplies the final appearance.', 'ask-first-analytics')
        );
        ?>
        <div class="afa-experience-grid">
            <form action="options.php" method="post" class="afa-form" data-afa-prompt-form>
                <?php settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP); ?>
                <input type="hidden" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[_section]" value="experience">

                <div class="afa-field">
                    <label for="afa-site-name"><?php esc_html_e('Site name', 'ask-first-analytics'); ?></label>
                    <input id="afa-site-name" class="regular-text" type="text" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[site_name]" value="<?php echo esc_attr((string) $settings['site_name']); ?>" placeholder="<?php echo esc_attr((string) get_bloginfo('name')); ?>">
                    <p class="description"><?php esc_html_e('Leave empty to use the WordPress site title dynamically.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <p><?php esc_html_e('Privacy Policy is configured in Setup.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(self::tab_url('overview', 'afa-analytics-details')); ?>"><?php esc_html_e('Edit analytics details', 'ask-first-analytics'); ?></a></p>
                </div>

                <div class="afa-field">
                    <label for="afa-banner-description"><?php esc_html_e('Prompt description (optional)', 'ask-first-analytics'); ?></label>
                    <textarea id="afa-banner-description" class="large-text" rows="4" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[banner_description]"><?php echo esc_textarea((string) $settings['banner_description']); ?></textarea>
                    <p class="description"><?php esc_html_e('Leave blank for the default. Identify Google Analytics clearly and explain that analytics is optional.', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-grant-button-label"><?php esc_html_e('Accept button text', 'ask-first-analytics'); ?></label>
                    <input id="afa-grant-button-label" class="regular-text" type="text" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[grant_button_label]" value="<?php echo esc_attr((string) $settings['grant_button_label']); ?>" placeholder="<?php esc_attr_e('Allow analytics', 'ask-first-analytics'); ?>">
                    <p class="description"><?php esc_html_e('Custom text for allowing analytics. Leave empty for the default "Allow analytics".', 'ask-first-analytics'); ?></p>
                </div>

                <div class="afa-field">
                    <label for="afa-deny-button-label"><?php esc_html_e('Decline button text', 'ask-first-analytics'); ?></label>
                    <input id="afa-deny-button-label" class="regular-text" type="text" name="<?php echo esc_attr(Ask_First_Analytics_Settings::OPTION_NAME); ?>[deny_button_label]" value="<?php echo esc_attr((string) $settings['deny_button_label']); ?>" placeholder="<?php esc_attr_e('Continue without analytics', 'ask-first-analytics'); ?>">
                    <p class="description"><?php esc_html_e('Custom text for continuing without analytics. Leave empty for the default "Continue without analytics".', 'ask-first-analytics'); ?></p>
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

                <p class="description"><?php esc_html_e('Saving changed wording renews visitor choices and may require a fresh site review.', 'ask-first-analytics'); ?></p>
                <?php submit_button(__('Save consent prompt', 'ask-first-analytics')); ?>
            </form>

            <div class="afa-preview" role="region" aria-label="<?php esc_attr_e('Consent prompt text preview', 'ask-first-analytics'); ?>" data-afa-prompt-preview data-afa-default-description="<?php echo esc_attr(__('%s uses optional Google Analytics to understand general website use and improve the site. Analytics is not required to use the site.', 'ask-first-analytics')); ?>" data-afa-default-site-name="<?php echo esc_attr((string) get_bloginfo('name')); ?>">
                <span class="afa-preview__eyebrow"><?php esc_html_e('Text preview', 'ask-first-analytics'); ?></span>
                <h3><?php esc_html_e('Your privacy choices', 'ask-first-analytics'); ?></h3>
                <p data-afa-preview-description>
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
                    <?php
                    $grant_label = '' !== (string) $settings['grant_button_label']
                        ? (string) $settings['grant_button_label']
                        : __('Allow analytics', 'ask-first-analytics');
                    $deny_label  = '' !== (string) $settings['deny_button_label']
                        ? (string) $settings['deny_button_label']
                        : __('Continue without analytics', 'ask-first-analytics');
                    ?>
                    <span data-afa-preview-deny><?php echo esc_html($deny_label); ?></span>
                    <span data-afa-preview-grant><?php echo esc_html($grant_label); ?></span>
                </div>
                <?php if ('' !== (string) $effective['privacy_policy_url']) : ?>
                    <a href="<?php echo esc_url((string) $effective['privacy_policy_url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Learn about website privacy', 'ask-first-analytics'); ?></a>
                <?php endif; ?>
                <p class="description"><?php esc_html_e('Check the appearance and persistent privacy control on your actual website before completing site review.', 'ask-first-analytics'); ?></p>
            </div>
        </div>
        <?php self::section_end(); ?>

        <?php
        self::section_start(
            __('Visitor-choice history', 'ask-first-analytics'),
            __('Choices renew automatically after relevant changes. A manual reset is rarely needed.', 'ask-first-analytics'), true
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
        <?php self::section_end(true); ?>
        <?php
    }

    /**
     * @param array<string, mixed> $report
     */
    private static function evidence_label(string $status): string
    {
        return match ($status) {
            'verified' => __('Current', 'ask-first-analytics'),
            'checked' => __('Current HTML check', 'ask-first-analytics'),
            'stale' => __('Needs renewal', 'ask-first-analytics'),
            'partial' => __('Incomplete', 'ask-first-analytics'),
            'failed' => __('Needs attention', 'ask-first-analytics'),
            default => __('Not recorded', 'ask-first-analytics'),
        };
    }

    private static function render_review_input(string $field, string $label, array $input, array $field_errors, string $help): void
    {
        $errors = (array) ($field_errors[$field] ?? []);
        $numeric = in_array($field, ['ga_property_id', 'ga_stream_id'], true);
        ?>
        <div class="afa-field">
            <label for="afa-review-<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?></label>
            <input id="afa-review-<?php echo esc_attr($field); ?>" class="regular-text" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr((string) ($input[$field] ?? '')); ?>" required maxlength="500" <?php if ($numeric) : ?>inputmode="numeric" pattern="[0-9]+"<?php endif; ?> aria-describedby="afa-help-<?php echo esc_attr($field); ?><?php echo $errors ? ' afa-error-' . esc_attr($field) : ''; ?>" <?php if ($errors) : ?>aria-invalid="true"<?php endif; ?>>
            <p id="afa-help-<?php echo esc_attr($field); ?>" class="description"><?php echo esc_html($help); ?></p>
            <?php if ($errors) : ?><p id="afa-error-<?php echo esc_attr($field); ?>" class="afa-field-error"><?php echo esc_html(implode(' ', $errors)); ?></p><?php endif; ?>
        </div>
        <?php
    }

    private static function render_review_checks(array $keys, array $input, array $field_errors = []): void
    {
        foreach ($keys as $key) {
            ?>
            <p><label><input type="checkbox" name="checks[<?php echo esc_attr($key); ?>]" value="1" required <?php checked(! empty($input['checks'][$key])); ?> <?php if (! empty($field_errors['checks']) && empty($input['checks'][$key])) : ?>aria-invalid="true" aria-describedby="afa-error-checks"<?php endif; ?>> <?php echo esc_html(Ask_First_Analytics_Verification::CHECKS[$key]); ?></label></p>
            <?php
        }
    }

    private static function render_verification(array $settings, array $report): void
    {
        $verification = Ask_First_Analytics_Verification::report($settings);
        $record = (array) $verification['record'];
        $feedback = Ask_First_Analytics_Verification::consume_feedback();
        if (! $feedback && isset($_GET['afa_review']) && 'failed' === sanitize_key(wp_unslash((string) $_GET['afa_review']))) {
            $feedback = ['errors' => [__('The last review attempt was not saved. Its recovery entries expired or were already shown. Re-enter the fields and choose the generated receipt again.', 'ask-first-analytics')], 'field_errors' => []];
        }
        $input = $feedback['input'] ?? array_merge($record, ['checks' => [], 'network_receipt' => isset($record['network_receipt']) ? (string) wp_json_encode($record['network_receipt'], JSON_PRETTY_PRINT) : '']);
        $field_errors = (array) ($feedback['field_errors'] ?? []);
        $errors = (array) ($feedback['errors'] ?? []);
        self::section_start(__('Complete your site review', 'ask-first-analytics'),
            __('Record the evidence your site reviewer has checked. This plugin does not independently inspect Google settings or certify HIPAA compliance.', 'ask-first-analytics'));
        ?>
        <div class="afa-page-summary">
            <p><strong><?php esc_html_e('Review status:', 'ask-first-analytics'); ?></strong> <?php echo esc_html(self::evidence_label((string) $verification['status'])); ?></p>
            <?php if (! empty($record['recorded_at'])) : ?><p><?php echo esc_html(sprintf(__('Last recorded %s. Relevant changes or evidence older than 30 days require renewal.', 'ask-first-analytics'), self::format_date((string) $record['recorded_at']))); ?></p><?php endif; ?>
            <p><?php esc_html_e('Before recording: approve public pages, resolve site checks, run the synthetic-site tests, and review the actual disclosures and Google settings.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(ASK_FIRST_ANALYTICS_URL . 'docs/healthcare-site-verification.md'); ?>"><?php esc_html_e('Open the verification protocol', 'ask-first-analytics'); ?></a></p>
        </div>
        <?php if (($report['scan_status'] ?? '') !== 'checked' || ! empty($report['source_blockers'])) : ?>
            <div class="notice notice-warning inline"><p><?php esc_html_e('Site checks need attention before this review can be saved.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(self::tab_url('diagnostics')); ?>"><?php esc_html_e('Resolve site checks', 'ask-first-analytics'); ?></a></p></div>
        <?php endif; ?>
        <?php if ($errors) : ?>
            <div id="afa-review-errors" class="notice notice-error inline" role="alert" tabindex="-1">
                <h3><?php echo ($feedback['action'] ?? '') === 'clear' ? esc_html__('Review could not be invalidated', 'ask-first-analytics') : esc_html__('Review was not saved', 'ask-first-analytics'); ?></h3>
                <p><?php echo ($feedback['action'] ?? '') === 'clear'
                    ? esc_html__('The previous review may still be current. Turn collection off in Setup and follow the recovery instructions below.', 'ask-first-analytics')
                    : esc_html__('Your entries have been kept where safe. Correct the items below and submit again.', 'ask-first-analytics'); ?></p>
                <ul class="ul-disc"><?php foreach ($errors as $error) : ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>
        <details class="afa-advanced-action">
            <summary><?php esc_html_e('How to prepare the acceptance receipt', 'ask-first-analytics'); ?></summary>
            <p><?php esc_html_e('A developer runs the real-Google tests on an isolated site with synthetic data and supplies acceptance-receipt.json plus the evidence reference. The receipt must match this exact site, destination, build and approved pages.', 'ask-first-analytics'); ?></p>
            <?php if (! empty($report['qualification_mode'])) : ?><p><strong><?php esc_html_e('Synthetic commissioning is active. Production review is still pending.', 'ask-first-analytics'); ?></strong> <a href="<?php echo esc_url(self::tab_url('overview', 'afa-collection')); ?>"><?php esc_html_e('Manage test collection', 'ask-first-analytics'); ?></a></p><?php endif; ?>
            <p><a href="<?php echo esc_url(ASK_FIRST_ANALYTICS_URL . 'docs/healthcare-site-verification.md'); ?>"><?php esc_html_e('Developer commissioning instructions', 'ask-first-analytics'); ?></a></p>
        </details>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="afa-form afa-review-sections">
            <input type="hidden" name="action" value="ask_first_analytics_record_verification">
            <?php wp_nonce_field('ask_first_analytics_record_verification'); ?>
            <?php if (! empty($field_errors['checks'])) : ?><div id="afa-error-checks" class="afa-field-error"><p><?php esc_html_e('Confirm each review statement before saving:', 'ask-first-analytics'); ?></p><ul class="ul-disc"><?php foreach ($field_errors['checks'] as $error) : ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <fieldset class="afa-field"><legend><?php esc_html_e('1. Google destination and settings', 'ask-first-analytics'); ?></legend>
                <p><?php echo esc_html(sprintf(__('Measurement ID configured in Setup: %s', 'ask-first-analytics'), $settings['measurement_id'] ?: __('Not configured', 'ask-first-analytics'))); ?></p>
                <?php self::render_review_input('ga_property_id', __('GA property ID', 'ask-first-analytics'), $input, $field_errors, __('Numeric property ID from Google Analytics Admin → Property details. This is different from the G- measurement ID.', 'ask-first-analytics')); ?>
                <?php self::render_review_input('ga_stream_id', __('GA web-stream ID', 'ask-first-analytics'), $input, $field_errors, __('Numeric stream ID from Admin → Data streams → select your web stream.', 'ask-first-analytics')); ?>
                <?php self::render_review_checks(['enhanced_measurement_off', 'signals_off', 'advertising_off', 'user_data_off'], $input, $field_errors); ?>
            </fieldset>
            <fieldset class="afa-field"><legend><?php esc_html_e('2. Technical evidence', 'ask-first-analytics'); ?></legend>
                <div class="afa-field afa-receipt-upload">
                    <label for="afa-receipt-file"><?php esc_html_e('Choose acceptance receipt', 'ask-first-analytics'); ?></label>
                    <input id="afa-receipt-file" type="file" accept=".json,application/json" data-afa-receipt-file data-afa-receipt-target="#afa-network-receipt" aria-describedby="afa-receipt-file-help afa-receipt-feedback">
                    <p id="afa-receipt-file-help" class="description"><?php esc_html_e('Choose acceptance-receipt.json from the site tests. Loading it fills the field below; saving validates it.', 'ask-first-analytics'); ?></p>
                    <p id="afa-receipt-feedback" class="afa-receipt-feedback" data-afa-receipt-feedback aria-live="polite" aria-atomic="true"></p>
                </div>
                <div class="afa-field">
                    <label for="afa-network-receipt"><?php esc_html_e('Acceptance receipt JSON', 'ask-first-analytics'); ?></label>
                    <textarea id="afa-network-receipt" name="network_receipt" class="large-text code" rows="7" required maxlength="65536" aria-describedby="afa-receipt-help<?php echo ! empty($field_errors['network_receipt']) ? ' afa-error-network_receipt' : ''; ?>" <?php if (! empty($field_errors['network_receipt'])) : ?>aria-invalid="true"<?php endif; ?>><?php echo esc_textarea((string) ($input['network_receipt'] ?? '')); ?></textarea>
                    <p id="afa-receipt-help" class="description"><?php esc_html_e('Paste the summary here if needed. Use at most 64 KiB. Keep raw requests, credentials and patient data out of this form.', 'ask-first-analytics'); ?></p>
                    <?php if (! empty($field_errors['network_receipt'])) : ?><p id="afa-error-network_receipt" class="afa-field-error"><?php echo esc_html(implode(' ', $field_errors['network_receipt'])); ?></p><?php endif; ?>
                </div>
                <?php self::render_review_input('evidence_reference', __('Technical evidence reference', 'ask-first-analytics'), $input, $field_errors, __('Reference your privately stored test results, settings evidence and integration review, such as a report filename.', 'ask-first-analytics')); ?>
                <?php self::render_review_checks(['sole_tag_source', 'patient_integrations_reviewed', 'site_tests_reviewed'], $input, $field_errors); ?>
            </fieldset>
            <fieldset class="afa-field"><legend><?php esc_html_e('3. Privacy and risk review', 'ask-first-analytics'); ?></legend>
                <?php self::render_review_input('legal_reference', __('Legal / risk review reference', 'ask-first-analytics'), $input, $field_errors, __('Reference the site-specific privacy/risk assessment and the reviewer’s decision. Do not include patient details.', 'ask-first-analytics')); ?>
                <?php self::render_review_checks(['legal_review_done'], $input, $field_errors); ?>
            </fieldset>
            <div class="afa-field"><h3><?php esc_html_e('4. Record the completed review', 'ask-first-analytics'); ?></h3>
                <p><?php esc_html_e('Saving records you as the reviewer and validates the receipt against the current site. The collection switch stays as you set it; an enabled site can resume once all requirements are met. Check Setup after saving.', 'ask-first-analytics'); ?></p>
                <?php submit_button(__('Record completed site review', 'ask-first-analytics')); ?>
            </div>
        </form>
        <?php self::section_end(); ?>
        <?php self::section_start(__('Review record and maintenance', 'ask-first-analytics'), __('Export a copy or invalidate the production healthcare review. To stop collection, including synthetic tests, turn the switch off in Setup and purge caches.', 'ask-first-analytics'), true); ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="ask_first_analytics_export_verification">
            <?php wp_nonce_field('ask_first_analytics_export_verification'); ?>
            <button type="submit" class="button"><?php esc_html_e('Export review record', 'ask-first-analytics'); ?></button>
        </form>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-confirm="<?php esc_attr_e('Invalidate this production healthcare review? Synthetic qualification can still run. To stop all collection through this plugin, turn the switch off in Setup and purge caches.', 'ask-first-analytics'); ?>">
            <input type="hidden" name="action" value="ask_first_analytics_clear_verification">
            <?php wp_nonce_field('ask_first_analytics_clear_verification'); ?>
            <p><button type="submit" class="button"><?php esc_html_e('Invalidate site review', 'ask-first-analytics'); ?></button></p>
        </form>
        <p><a href="<?php echo esc_url(self::tab_url('overview', 'afa-collection')); ?>"><?php esc_html_e('To turn the switch off without deleting the review, use Collection control', 'ask-first-analytics'); ?></a></p>
        <?php self::section_end(true);
    }

    private static function render_diagnostics(array $report): void
    {
        $site_kit = (array) $report['site_kit'];
        $last_scan = (array) $report['last_scan'];

        self::section_start(
            __('Check analytics sources', 'ask-first-analytics'),
            __('Remove competing tags, then run this initial HTML check. Actual browser traffic is tested separately during Site review.', 'ask-first-analytics')
        );
        ?>
        <table class="widefat striped afa-diagnostics-table">
            <tbody>
                <tr><th><?php esc_html_e('WordPress environment', 'ask-first-analytics'); ?></th><td><?php echo esc_html((string) $report['environment']); ?></td></tr>
                <tr><th><?php esc_html_e('Collection switch', 'ask-first-analytics'); ?></th><td><?php echo ! empty($report['enabled']) ? esc_html__('On (requirements still apply)', 'ask-first-analytics') : esc_html__('Off', 'ask-first-analytics'); ?></td></tr>
                <tr><th><?php esc_html_e('Ask First measurement ID', 'ask-first-analytics'); ?></th><td><code><?php echo esc_html((string) ($report['measurement_id'] ?: __('Not configured', 'ask-first-analytics'))); ?></code></td></tr>
                <tr><th><?php esc_html_e('Site Kit', 'ask-first-analytics'); ?></th><td><?php echo esc_html(self::site_kit_status_label($site_kit, (string) $report['environment'])); ?></td></tr>
                <tr><th><?php esc_html_e('Site Kit measurement ID', 'ask-first-analytics'); ?></th><td><code><?php echo esc_html((string) ($site_kit['measurement_id'] ?: __('Not available', 'ask-first-analytics'))); ?></code></td></tr>
                <tr><th><?php esc_html_e('Measurement IDs', 'ask-first-analytics'); ?></th><td><?php echo esc_html(self::id_match_label($site_kit)); ?></td></tr>
            </tbody>
        </table>

        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="afa-scan-action">
            <input type="hidden" name="action" value="ask_first_analytics_run_scan">
            <?php wp_nonce_field('ask_first_analytics_run_scan'); ?>
            <button type="submit" class="button button-primary"><?php esc_html_e('Run initial HTML check', 'ask-first-analytics'); ?></button>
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
        <p><strong><?php esc_html_e('Initial HTML evidence status:', 'ask-first-analytics'); ?></strong> <?php echo esc_html(self::evidence_label((string) $report['scan_status'])); ?></p>
        <p class="description"><?php esc_html_e('This bounded scan inspects initial HTML only. It cannot prove runtime collection, payload safety, Google property settings, cache behavior or absence of later/proxied tags. Healthcare mode requires a complete current scan and separate real-tag/site review evidence.', 'ask-first-analytics'); ?></p>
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
                <span><?php esc_html_e('Show', 'ask-first-analytics'); ?></span>
                <select name="inventory_view">
                    <option value="all" <?php selected('all', $request['inventory_view']); ?>><?php esc_html_e('All pages', 'ask-first-analytics'); ?></option>
                    <?php if (! empty(Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode'])) : ?>
                        <option value="unreviewed" <?php selected('unreviewed', $request['inventory_view']); ?>><?php esc_html_e('Needs review', 'ask-first-analytics'); ?></option>
                        <option value="approved" <?php selected('approved', $request['inventory_view']); ?>><?php esc_html_e('Approved public pages', 'ask-first-analytics'); ?></option>
                        <option value="stale" <?php selected('stale', $request['inventory_view']); ?>><?php esc_html_e('Review again', 'ask-first-analytics'); ?></option>
                    <?php endif; ?>
                    <option value="blocked" <?php selected(in_array($request['inventory_view'], ['blocked', 'excluded'], true)); ?>><?php esc_html_e('Excluded pages', 'ask-first-analytics'); ?></option>
                    <option value="suggested" <?php selected('suggested', $request['inventory_view']); ?>><?php esc_html_e('Suggestions to inspect', 'ask-first-analytics'); ?></option>
                </select>
            </label>
            <label>
                <span><?php esc_html_e('Content type', 'ask-first-analytics'); ?></span>
                <select name="post_type_filter">
                    <option value=""><?php esc_html_e('All content types', 'ask-first-analytics'); ?></option>
                    <?php foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $post_type) : ?>
                        <?php if ('attachment' === $post_type->name) { continue; } ?>
                        <option value="<?php echo esc_attr($post_type->name); ?>" <?php selected($post_type->name, $request['post_type_filter']); ?>><?php echo esc_html($post_type->labels->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e('Search pages', 'ask-first-analytics'); ?></span>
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
        $healthcare = ! empty(Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode']);
        $review = (array) ($item['healthcare_review'] ?? []);
        $hard_reasons = array_values(array_diff((array) $item['exclusion_reasons'], ['healthcare_page_review_required']));
        $status_class = ! empty($item['excluded']) ? 'neutral' : (! empty($item['suggested']) ? 'review' : 'neutral');
        $status_label = ! empty($item['excluded'])
            ? __('Excluded', 'ask-first-analytics')
            : (! empty($item['suggested']) ? __('Review suggested', 'ask-first-analytics') : __('No configured exclusion', 'ask-first-analytics'));
        if ($healthcare) {
            $status_label = [] !== $hard_reasons ? __('Excluded', 'ask-first-analytics') : match ((string) ($review['status'] ?? 'unreviewed')) {
                'approved' => __('Approved', 'ask-first-analytics'),
                'stale' => __('Review again', 'ask-first-analytics'),
                default => __('Needs review', 'ask-first-analytics'),
            };
            $status_class = [] !== $hard_reasons ? 'neutral' : (($review['status'] ?? '') === 'approved' ? 'good' : 'review');
        }
        ?>
        <tr>
            <th scope="row" class="check-column"><input type="checkbox" name="content_ids[]" value="<?php echo esc_attr((string) $item['id']); ?>" data-afa-row-checkbox aria-label="<?php echo esc_attr(sprintf(__('Select %s', 'ask-first-analytics'), (string) $item['title'])); ?>"></th>
            <td class="column-primary" data-label="<?php esc_attr_e('Content', 'ask-first-analytics'); ?>">
                <strong><a href="<?php echo esc_url((string) $item['edit_url']); ?>"><?php echo esc_html((string) $item['title']); ?></a></strong>
                <div class="row-actions">
                    <span><a href="<?php echo esc_url((string) $item['preview_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo 'publish' === $item['post_status'] ? esc_html__('View', 'ask-first-analytics') : esc_html__('Preview', 'ask-first-analytics'); ?></a></span>
                    <?php if ('' !== (string) $item['url']) : ?><span> | <code><?php echo esc_html((string) wp_parse_url((string) $item['url'], PHP_URL_PATH)); ?></code></span><?php endif; ?>
                </div>
            </td>
            <td data-label="<?php esc_attr_e('Type / ID', 'ask-first-analytics'); ?>"><?php echo esc_html((string) $item['post_type_label']); ?><br><code>#<?php echo esc_html((string) $item['id']); ?></code></td>
            <td data-label="<?php esc_attr_e('Page decision', 'ask-first-analytics'); ?>"><span class="afa-status-pill afa-status-pill--<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
                <?php if (! empty($item['reviewed'])) : ?><br><small><?php esc_html_e('Suggestion dismissed', 'ask-first-analytics'); ?></small><?php endif; ?>
            </td>
            <td data-label="<?php esc_attr_e('Why / next action', 'ask-first-analytics'); ?>">
                <?php if ($healthcare) : ?>
                    <p><?php echo esc_html(match (true) {
                        [] !== $hard_reasons => __('Collection stays off for this page. Review the reason below.', 'ask-first-analytics'),
                        ($review['status'] ?? '') === 'approved' => sprintf(__('Reported to GA as Public page %d after site review and consent.', 'ask-first-analytics'), $item['id']),
                        ($review['status'] ?? '') === 'stale' => __('Open the changed page and review it again before reapproving.', 'ask-first-analytics'),
                        default => __('Open the page, then approve it only if it contains eligible public content.', 'ask-first-analytics'),
                    }); ?></p>
                    <?php if (! empty($review['reviewed_at'])) : ?><small><?php echo esc_html(sprintf(__('Reviewed %s', 'ask-first-analytics'), self::format_date((string) $review['reviewed_at']))); ?></small><?php endif; ?>
                <?php endif; ?>
                <?php if (! empty($item['exclusion_reasons'])) : ?>
                    <strong><?php echo esc_html(implode(', ', array_map([self::class, 'exclusion_reason_label'], $item['exclusion_reasons']))); ?></strong>
                <?php endif; ?>
                <?php if (! empty($item['suggestion_labels'])) : ?>
                    <ul class="afa-reasons">
                        <?php foreach ($item['suggestion_labels'] as $label) : ?><li><?php echo esc_html((string) $label); ?></li><?php endforeach; ?>
                    </ul>
                <?php elseif (empty($item['exclusion_reasons']) && ! $healthcare) : ?>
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
    private static function render_mode_badge(array $report, array $settings): void
    {
        $state = self::collection_state($settings, $report, self::eligible_approved_count($settings));
        echo '<span class="afa-mode-badge afa-mode-badge--' . esc_attr($state['tone']) . '">' . esc_html($state['label']) . '</span>';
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
        $bulk = Ask_First_Analytics_Content_Inventory::bulk_feedback();
        if ($bulk) {
            $tone = ! empty($bulk['failed']) || ! empty($bulk['errors']) ? 'warning' : 'success';
            echo '<div class="notice notice-' . esc_attr($tone) . ' is-dismissible" role="status"><p>';
            echo (int) $bulk['selected'] > 0
                ? esc_html(sprintf(__('%d of %d selected pages updated. %d could not be updated.', 'ask-first-analytics'), (int) $bulk['succeeded'], (int) $bulk['selected'], (int) $bulk['failed']))
                : esc_html__('No pages were changed.', 'ask-first-analytics');
            echo '</p>';
            if (! empty($bulk['errors'])) {
                echo '<ul class="ul-disc">';
                foreach ($bulk['errors'] as $error) { echo '<li>' . esc_html($error) . '</li>'; }
                echo '</ul>';
            }
            echo '</div>';
        }
        if (isset($_GET['afa_review'])) {
            $result = sanitize_key(wp_unslash((string) $_GET['afa_review']));
            if ('saved' === $result) {
                echo '<div class="notice notice-success is-dismissible" role="status"><p>' . esc_html__('Site review recorded. Your collection switch is unchanged; check Setup for current eligibility.', 'ask-first-analytics') . ' <a href="' . esc_url(self::tab_url('overview', 'afa-collection')) . '">' . esc_html__('Return to Setup', 'ask-first-analytics') . '</a></p></div>';
            } elseif ('cleared' === $result) {
                echo '<div class="notice notice-warning is-dismissible" role="status"><p>' . esc_html__('Site review invalidated. Production healthcare collection requires a new review. Synthetic qualification can still run; turn the switch off in Setup and purge caches to stop collection through this plugin.', 'ask-first-analytics') . '</p></div>';
            }
        }
        if (isset($_GET['afa_scan']) && 'complete' === sanitize_key(wp_unslash((string) $_GET['afa_scan']))) {
            echo '<div class="notice notice-info is-dismissible" role="status"><p>' . esc_html__('Initial HTML check finished. Review its results below; completion alone does not mean the site passed.', 'ask-first-analytics') . '</p></div>';
        }
        if (isset($_GET['afa_reset']) && 'complete' === sanitize_key(wp_unslash((string) $_GET['afa_reset']))) {
            echo '<div class="notice notice-success is-dismissible" role="status"><p>' . esc_html__('Visitors will be asked for a fresh analytics choice.', 'ask-first-analytics') . '</p></div>';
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
        if (($page['status'] ?? '') !== 'checked') {
            return ($page['status'] ?? '') === 'http_error'
                ? __('Page returned an HTTP error; check incomplete', 'ask-first-analytics')
                : __('Could not retrieve this page; check incomplete', 'ask-first-analytics');
        }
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
            'healthcare_page_review_required' => __('Public-page approval missing or stale', 'ask-first-analytics'),
            'healthcare_non_public_content' => __('Unpublished or protected content', 'ask-first-analytics'),
            'healthcare_sensitive_title_or_path' => __('Patient workflow title or path', 'ask-first-analytics'),
            'healthcare_sensitive_template' => __('Sensitive template', 'ask-first-analytics'),
            'healthcare_form_content' => __('Form content', 'ask-first-analytics'),
            'healthcare_dynamic_shortcode' => __('Dynamic shortcode requires exclusion', 'ask-first-analytics'),
            'healthcare_external_form_or_portal' => __('External form or portal', 'ask-first-analytics'),
            'healthcare_analytics_code_in_content' => __('Independent analytics code', 'ask-first-analytics'),
            'healthcare_form_block' => __('Form or search block', 'ask-first-analytics'),
            'healthcare_unresolved_content' => __('Content could not be safely resolved', 'ask-first-analytics'),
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
