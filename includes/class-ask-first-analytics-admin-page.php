<?php
/**
 * Setup and settings screens.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Four guided steps the first time, then Status, Pages, Appearance and Advanced.
 * Both views share the same panels.
 */
final class Ask_First_Analytics_Admin_Page
{
    private const LEGACY_TABS = ['overview' => 'status', 'content' => 'pages', 'experience' => 'appearance',
        'diagnostics' => 'status', 'verification' => 'advanced'];
    private const LIST_LIMIT = 100;

    public static function register_hooks(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    /** @param array<string, string> $args */
    public static function url(string $tab, array $args = []): string
    {
        return add_query_arg(
            ['page' => Ask_First_Analytics_Settings::PAGE_SLUG, 'tab' => $tab] + $args,
            admin_url('options-general.php')
        );
    }

    /**
     * The way back to counting visits, in the order the steps unlock.
     *
     * @return array<string, array{title: string, done: bool, needs: array<string, string>}>
     */
    public static function path(array $settings, array $report): array
    {
        $steps = ['connect' => [__('Connect Google Analytics', 'ask-first-analytics'), ['measurement_id', 'privacy_policy']],
            'page-check' => [__('Check your pages for other tracking code', 'ask-first-analytics'), ['site_kit_tag', 'site_check_required', 'site_check_problem', 'site_check_overdue']]];
        if (! empty($settings['healthcare_mode'])) {
            $steps['pages'] = [__('Include the pages you have reviewed', 'ask-first-analytics'), ['pages']];
            $steps['browser-check'] = [__('Run the browser check', 'ask-first-analytics'), ['browser_check_required']];
        }

        $path = array_map(static function (array $step) use ($report): array {
            $needs = array_intersect_key($report['blockers'], array_flip($step[1]));

            return ['title' => $step[0], 'done' => [] === $needs, 'needs' => $needs];
        }, $steps);
        if (empty($settings['enabled'])) {
            $path['turn-on'] = ['title' => __('Turn analytics on', 'ask-first-analytics'), 'done' => false, 'needs' => []];
        }

        return $path;
    }

    /** The first step that is not done. @param array<string, array{title: string, done: bool, needs: array<string, string>}> $path */
    public static function current_step(array $path): string
    {
        return (string) array_key_first(array_filter($path, static fn (array $step): bool => ! $step['done']));
    }

    /**
     * The next step as one sentence and a link, for messages outside the Status tab.
     *
     * @return array{text: string, url: string}
     */
    public static function next_action(array $settings, array $report): array
    {
        $path = self::path($settings, $report);
        $current = self::current_step($path);

        return '' === $current ? ['text' => '', 'url' => self::url('status')] : [
            'text' => sprintf(
                /* translators: 1: Step number, 2: Number of steps, 3: What to do. */
                __('Step %1$d of %2$d: %3$s', 'ask-first-analytics'),
                1 + (int) array_search($current, array_keys($path), true), count($path), $path[$current]['title']),
            'url' => 'pages' === $current ? self::url('pages') : self::url('status') . '#afa-next',
        ];
    }

    /** @return array<string, string> */
    private static function tabs(): array
    {
        return [
            'status'     => __('Status', 'ask-first-analytics'),
            'pages'      => __('Pages', 'ask-first-analytics'),
            'appearance' => __('Appearance', 'ask-first-analytics'),
            'advanced'   => __('Advanced', 'ask-first-analytics'),
        ];
    }

    /** @return array<string, string> */
    private static function steps(bool $healthcare): array
    {
        return [
            'connect'    => __('Connect', 'ask-first-analytics'),
            'appearance' => __('Match your site', 'ask-first-analytics'),
            'pages'      => $healthcare ? __('Choose pages', 'ask-first-analytics') : __('Keep pages off', 'ask-first-analytics'),
            'check'      => __('Check and turn on', 'ask-first-analytics'),
        ];
    }

    private static function current_tab(array $settings): string
    {
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : '';
        $tab = self::LEGACY_TABS[$tab] ?? $tab;

        if ('setup' === $tab || isset(self::tabs()[$tab])) {
            return $tab;
        }

        return $settings['setup_finished'] ? 'status' : 'setup';
    }

    public static function enqueue_assets(string $hook_suffix): void
    {
        if ('settings_page_' . Ask_First_Analytics_Settings::PAGE_SLUG !== $hook_suffix) {
            return;
        }

        foreach (['css', 'js'] as $type) {
            $file = 'assets/admin.' . $type;
            $version = ASK_FIRST_ANALYTICS_VERSION . '-' . (string) filemtime(ASK_FIRST_ANALYTICS_DIR . $file);
            'css' === $type
                ? wp_enqueue_style('ask-first-analytics-admin', ASK_FIRST_ANALYTICS_URL . $file, [], $version)
                : wp_enqueue_script('ask-first-analytics-admin', ASK_FIRST_ANALYTICS_URL . $file, [], $version, true);
        }

        // The media library is only needed to pick a picture for the banner.
        wp_enqueue_media();
        wp_localize_script('ask-first-analytics-admin', 'afaAdmin', [
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('ask_first_analytics_check'),
            'messages' => [
                'presets'           => [
                    'neutral'    => ['text-size' => '16', 'radius' => '6', 'button-radius' => '6', 'shadow' => 'medium'],
                    'shadows'    => Ask_First_Analytics_Appearance::SHADOWS,
                    'sizes'      => array_map(static fn (array $size): object => (object) $size, Ask_First_Analytics_Appearance::SIZES),
                    'systemFont' => Ask_First_Analytics_Appearance::SYSTEM_FONT,
                ],
                'selected'          => __('Selected: %d', 'ask-first-analytics'),
                'checking'          => __('Looking at page %1$d of %2$d…', 'ask-first-analytics'),
                'checkStarting'     => __('Opening your pages…', 'ask-first-analytics'),
                'checkDone'         => __('Done. Updating this screen…', 'ask-first-analytics'),
                'checkDoneStay'     => __('Done. Reload this screen to see the result.', 'ask-first-analytics'),
                'checkFailed'       => __('The check could not finish. Try again in a minute.', 'ask-first-analytics'),
                'browserBefore'     => __('1 of 4: opening an included page as a new visitor…', 'ask-first-analytics'),
                'browserAllow'      => __('2 of 4: choosing Allow…', 'ask-first-analytics'),
                'browserExcluded'   => __('3 of 4: opening a kept-off page…', 'ask-first-analytics'),
                'browserWithdraw'   => __('4 of 4: turning analytics off again…', 'ask-first-analytics'),
                'readable'          => __('Easy to read: the colors have enough contrast.', 'ask-first-analytics'),
                'unreadable'        => __('Hard to read: text color will be adjusted when you save.', 'ask-first-analytics'),
                /* translators: %s: The value found on the site, such as 16 px. */
                'fromSite'          => __('From my site (%s)', 'ask-first-analytics'),
                'pickImage'         => __('Choose a picture', 'ask-first-analytics'),
                'previewTitle'      => __('Your site with the banner', 'ask-first-analytics'),
                'previewFailed'     => __('Your site could not be shown here. The banner still works; check it on your site after saving.', 'ask-first-analytics'),
                'receiptLoaded'     => __('Receipt loaded. Save the record to validate it.', 'ask-first-analytics'),
                'receiptInvalid'    => __('Choose a valid JSON object receipt. The existing text has been kept.', 'ask-first-analytics'),
                'receiptTooLarge'   => __('The receipt must be 64 KiB or smaller. The existing text has been kept.', 'ask-first-analytics'),
                'receiptUnreadable' => __('The file could not be read. Paste the receipt below instead.', 'ask-first-analytics'),
            ],
        ]);
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage analytics privacy.', 'ask-first-analytics'));
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $effective = Ask_First_Analytics_Settings::get_effective_settings();
        $report = Ask_First_Analytics_Diagnostics::configuration_report($effective);
        $tab = self::current_tab($settings);
        $state = self::collection_state($settings, $report);
        ?>
        <div class="wrap afa-admin">
            <div class="afa-admin__header">
                <h1><?php echo 'setup' === $tab ? esc_html__('Set up Ask First Analytics', 'ask-first-analytics') : esc_html__('Ask First Analytics', 'ask-first-analytics'); ?></h1>
                <span class="afa-pill afa-pill--<?php echo esc_attr($state['tone']); ?>"><?php echo esc_html($state['label']); ?></span>
            </div>
            <hr class="wp-header-end">
            <?php
            settings_errors(Ask_First_Analytics_Settings::OPTION_NAME);
            self::render_feedback();

            if ('setup' === $tab) {
                self::render_setup($settings, $effective, $report);
            } else {
                self::render_tabs($tab, $settings);
                match ($tab) {
                    'pages'      => self::render_pages($settings),
                    'appearance' => self::render_appearance($settings, $effective),
                    'advanced'   => self::render_advanced($settings, $effective, $report),
                    default      => self::render_status($settings, $effective, $report, $state),
                };
            }
            ?>
        </div>
        <?php
    }

    /**
     * One word for the owner's main question: is it counting visits?
     *
     * @return array{label: string, tone: string, description: string}
     */
    public static function collection_state(array $settings, array $report): array
    {
        if (! empty($settings['enabled'])) {
            if (empty($report['ready'])) {
                return ['label' => __('Paused', 'ask-first-analytics'), 'tone' => 'review',
                    'description' => __('Analytics is switched on, but nothing is being counted until the steps below are done. It then resumes by itself.', 'ask-first-analytics')];
            }
            return ['label' => __('On', 'ask-first-analytics'), 'tone' => 'good',
                'description' => __('Included pages count a visit when the visitor chooses Allow.', 'ask-first-analytics')];
        }

        return empty($report['ready'])
            ? ['label' => __('Off', 'ask-first-analytics'), 'tone' => 'neutral', 'description' => __('This plugin is not loading analytics for anyone.', 'ask-first-analytics')]
            : ['label' => __('Ready to turn on', 'ask-first-analytics'), 'tone' => 'neutral', 'description' => __('Everything is in place. Nothing is counted until you turn it on.', 'ask-first-analytics')];
    }

    /** The first step that still needs work. */
    public static function next_step(array $report, bool $appearance_saved): string
    {
        $blockers = $report['blockers'];

        return match (true) {
            isset($blockers['measurement_id']) || isset($blockers['privacy_policy']) => 'connect',
            ! $appearance_saved  => 'appearance',
            isset($blockers['pages']) => 'pages',
            default              => 'check',
        };
    }

    private static function render_setup(array $settings, array $effective, array $report): void
    {
        $healthcare = $settings['healthcare_mode'];
        $steps = self::steps($healthcare);
        $order = array_keys($steps);
        $next = self::next_step($report, [] !== $settings['appearance_tokens'] || 'neutral' === $settings['appearance']);
        $wanted = isset($_GET['step']) ? sanitize_key(wp_unslash((string) $_GET['step'])) : $next;
        $step = isset($steps[$wanted]) ? $wanted : $next;

        // Later steps depend on the first one. The rest can be visited in any order.
        if (isset($report['blockers']['measurement_id']) || isset($report['blockers']['privacy_policy'])) {
            $step = 'connect';
        }
        ?>
        <ol class="afa-steps">
            <?php foreach ($order as $index => $id) : ?>
                <?php $done = $index < array_search($next, $order, true); ?>
                <li class="afa-steps__item<?php echo $done ? ' is-done' : ''; ?><?php echo $id === $step ? ' is-current' : ''; ?>">
                    <a href="<?php echo esc_url(self::url('setup', ['step' => $id])); ?>"<?php echo $id === $step ? ' aria-current="step"' : ''; ?>>
                        <?php echo esc_html(($index + 1) . ' ' . $steps[$id]); ?>
                        <?php if ($done) : ?><span class="screen-reader-text"><?php esc_html_e('(done)', 'ask-first-analytics'); ?></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php
        match ($step) {
            'appearance' => self::render_appearance($settings, $effective, true),
            'pages'      => self::render_pages($settings, true),
            'check'      => self::render_check($settings, $report),
            default      => self::render_connect($settings, $report, true),
        };
    }

    private static function render_status(array $settings, array $effective, array $report, array $state): void
    {
        $path = [] === $report['blockers'] ? [] : self::path($settings, $report);
        $current = self::current_step($path);
        self::panel_start($state['label'], $state['description']);

        if ([] !== $path) {
            self::render_path($settings, $report, $path, $current);
        }
        if ($settings['healthcare_mode'] && 'pages' !== $current) {
            $reviews = array_map([Ask_First_Analytics_Healthcare::class, 'review_for_post'], Ask_First_Analytics_Healthcare::reviewed_ids());
            $stopped = count($reviews) - (int) $report['approved_count'];
            $changed = count(array_filter($reviews, [Ask_First_Analytics_Healthcare::class, 'needs_look']));
            echo '<p>' . esc_html(sprintf(
                /* translators: %d: Number of pages. */
                _n('%d page is included.', '%d pages are included.', (int) $report['approved_count'], 'ask-first-analytics'), (int) $report['approved_count']));
            if ($changed > 0) {
                echo ' ' . esc_html(sprintf(
                    /* translators: %d: Number of pages. */
                    _n('%d of them changed. It still counts visits; look it over when you can.', '%d of them changed. They still count visits; look them over when you can.', $changed, 'ask-first-analytics'), $changed));
            }
            if ($stopped > 0) {
                echo ' ' . esc_html(sprintf(
                    /* translators: %d: Number of pages. */
                    _n('%d more page stopped because of something found on it.', '%d more pages stopped because of something found on them.', $stopped, 'ask-first-analytics'), $stopped));
            }
            echo ' <a href="' . esc_url(self::url('pages')) . '">' . esc_html__('Manage pages', 'ask-first-analytics') . '</a></p>';
        }
        self::panel_end();
        // The open step is shown inside the path, so its controls appear only once.
        if ('page-check' !== $current) {
            self::render_page_check($report);
        }
        if ([] === $path) {
            self::render_browser_check($settings, $report);
        }
        self::render_switch($settings, $report, [] !== $path);
        if ('connect' !== $current) {
            self::render_connect($settings, $report);
        }
    }

    /** @param array<string, array{title: string, done: bool, needs: array<string, string>}> $path */
    private static function render_path(array $settings, array $report, array $path, string $current): void
    {
        echo '<ol class="afa-path">';
        foreach ($path as $id => $step) {
            $now = $id === $current;
            echo '<li class="afa-path__step' . ($step['done'] ? ' is-done' : ($now ? ' is-current' : '')) . '"' . ($now ? ' id="afa-next" aria-current="step"' : '') . '>';
            echo '<h3>' . esc_html($step['title']) . ' <span class="afa-path__state">'
                . ($step['done'] ? esc_html__('Done', 'ask-first-analytics') : ($now ? esc_html__('Do this now', 'ask-first-analytics') : esc_html__('Later', 'ask-first-analytics'))) . '</span></h3>';
            if ($now) {
                // Both checks print their own findings below.
                $needs = match ($id) {
                    'browser-check' => [],
                    'page-check'    => array_diff_key($step['needs'], ['site_check_required' => 1, 'site_check_problem' => 1]),
                    'pages'         => [__('Only pages you have looked at can count visits. Open each one, then include it.', 'ask-first-analytics')],
                    default         => $step['needs'],
                };
                foreach ($needs as $need) {
                    echo '<p>' . esc_html($need) . '</p>';
                }
                match ($id) {
                    'connect'       => self::render_connect($settings, $report, false, true),
                    'page-check'    => self::page_check_body($report),
                    'browser-check' => self::browser_check_body($settings, $report),
                    default         => print('<p><a class="button button-primary" href="' . esc_url(self::url('pages')) . '">' . esc_html__('Choose pages', 'ask-first-analytics') . '</a></p>'),
                };
            }
            echo '</li>';
        }
        echo '</ol>';
    }

    private static function render_connect(array $settings, array $report, bool $setup = false, bool $inline = false): void
    {
        $site_kit_id = (string) $report['site_kit']['measurement_id'];
        $policy = (string) get_privacy_policy_url();
        if (! $inline) {
            self::panel_start(__('Connect Google Analytics', 'ask-first-analytics'));
        }
        self::form_start($setup ? self::url('setup', ['step' => 'appearance']) : '');
        ?>
        <div class="afa-field">
            <label for="afa-measurement-id"><?php esc_html_e('Measurement ID', 'ask-first-analytics'); ?></label>
            <input id="afa-measurement-id" class="regular-text code" type="text" name="<?php echo esc_attr(self::name('measurement_id')); ?>" value="<?php echo esc_attr((string) $settings['measurement_id']); ?>" placeholder="G-XXXXXXXXXX" autocomplete="off" spellcheck="false" required aria-describedby="afa-measurement-help">
            <p id="afa-measurement-help" class="description">
                <?php esc_html_e('In Google Analytics, open Admin → Data streams → your web stream. It starts with G-.', 'ask-first-analytics'); ?>
                <?php
                if ('' !== $site_kit_id && $site_kit_id !== $settings['measurement_id']) {
                    /* translators: %s: Measurement ID. */
                    echo esc_html(sprintf(__('Site Kit uses %s.', 'ask-first-analytics'), $site_kit_id));
                }
                ?>
            </p>
        </div>
        <div class="afa-field">
            <label for="afa-privacy-url"><?php esc_html_e('Privacy policy', 'ask-first-analytics'); ?></label>
            <input id="afa-privacy-url" class="regular-text code" type="url" name="<?php echo esc_attr(self::name('privacy_policy_url')); ?>" value="<?php echo esc_attr((string) $settings['privacy_policy_url']); ?>" placeholder="<?php echo esc_attr($policy); ?>" <?php echo '' === $policy ? 'required' : ''; ?> aria-describedby="afa-privacy-help">
            <p id="afa-privacy-help" class="description">
                <?php echo '' === $policy
                    ? esc_html__('Enter the address of the privacy policy on this site.', 'ask-first-analytics')
                    : esc_html__('Leave blank to use the page chosen in WordPress.', 'ask-first-analytics'); ?>
                <a href="<?php echo esc_url(admin_url('options-privacy.php?tab=policyguide')); ?>"><?php esc_html_e('See suggested wording for your policy', 'ask-first-analytics'); ?></a>
            </p>
        </div>
        <details class="afa-details" <?php echo $setup ? 'open' : ''; ?>>
            <summary><?php esc_html_e('Settings to change in Google Analytics', 'ask-first-analytics'); ?></summary>
            <p class="description"><?php esc_html_e('This plugin cannot see or change these. Tick them off for your own record; they do not switch anything on or off here.', 'ask-first-analytics'); ?></p>
            <input type="hidden" name="<?php echo esc_attr(self::name('google_checklist')); ?>[]" value="">
            <?php foreach (Ask_First_Analytics_Settings::google_checklist() as $key => $label) : ?>
                <p><label><input type="checkbox" name="<?php echo esc_attr(self::name('google_checklist')); ?>[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $settings['google_checklist'], true)); ?>> <?php echo esc_html($label); ?></label></p>
            <?php endforeach; ?>
        </details>
        <?php if ($setup) : ?>
            <p class="description"><?php echo $settings['healthcare_mode']
                ? esc_html__('Healthcare protections are on: only pages you include can count visits, Google sees neutral page names, and contact, intake and portal pages stay off.', 'ask-first-analytics')
                : esc_html__('Healthcare protections are off for this site. Turn them on in Advanced if you offer health services.', 'ask-first-analytics'); ?></p>
        <?php endif; ?>
        <?php
        submit_button($setup ? __('Save and continue', 'ask-first-analytics') : __('Save', 'ask-first-analytics'));
        self::form_end();
        if (! $inline) {
            self::panel_end();
        }
    }

    private static function render_check(array $settings, array $report): void
    {
        self::render_page_check($report);
        self::render_browser_check($settings, $report);
        self::render_switch($settings, $report);
    }

    private static function render_page_check(array $report): void
    {
        self::panel_start(__('Page check', 'ask-first-analytics'), __('Loads your public pages the way a visitor would and looks for forms, portals and other tracking code. It runs again by itself every day and after changes.', 'ask-first-analytics'));
        self::page_check_body($report);
        self::panel_end();
    }

    private static function page_check_body(array $report): void
    {
        $status = $report['site_status'];
        $run = Ask_First_Analytics_Site_Check::last_run();
        $current = $report['site_status_current'] && '' !== $status['result'];
        [$tone, $summary] = match (true) {
            ! $current                       => ['neutral', __('Not checked yet.', 'ask-first-analytics')],
            'clear' === $status['result']    => (int) $status['pending_since'] > 0
                ? ['review', __('Something on your site changed. A new check is due.', 'ask-first-analytics')]
                : ['good', __('No other tracking code was found on the checked pages.', 'ask-first-analytics')],
            default                          => ['review', __('Something needs attention.', 'ask-first-analytics')],
        };
        ?>
        <p><span class="afa-pill afa-pill--<?php echo esc_attr($tone); ?>"><?php echo esc_html($summary); ?></span>
            <?php if ($current) : ?><span class="description"><?php echo esc_html(self::ago((int) $status['checked_at'])); ?></span><?php endif; ?></p>
        <?php if ($current && [] !== $status['problems']) : ?>
            <ul class="ul-disc"><?php foreach ($status['problems'] as $problem) : ?><li><?php echo esc_html($problem); ?></li><?php endforeach; ?></ul>
            <?php if ([] !== $report['candidate_plugins']) : ?><p class="description"><?php
                /* translators: %s: Plugin names. */
                echo esc_html(sprintf(__('Active plugins that can add tracking code: %s.', 'ask-first-analytics'), implode(', ', $report['candidate_plugins']))); ?></p><?php endif; ?>
        <?php endif; ?>
        <?php self::render_check_button(self::needs_automatic_check($report)); ?>
        <?php if ([] !== $run) : ?>
            <details class="afa-details">
                <summary><?php
                    /* translators: %d: Number of pages. */
                    echo esc_html(sprintf(__('What was checked (%d pages)', 'ask-first-analytics'), count($run['pages']))); ?></summary>
                <?php $hosts = Ask_First_Analytics_Site_Check::third_party_hosts(); ?>
                <p><?php esc_html_e('Other companies whose files your pages load:', 'ask-first-analytics'); ?>
                    <?php echo [] === $hosts ? esc_html__('none found.', 'ask-first-analytics') : '<code>' . implode('</code> <code>', array_map('esc_html', $hosts)) . '</code>'; ?></p>
                <ul class="afa-checked-pages">
                    <?php foreach ($run['pages'] as $page) : ?>
                        <li><a href="<?php echo esc_url($page['url']); ?>"><?php echo esc_html((string) (wp_parse_url($page['url'], PHP_URL_PATH) ?: '/')); ?></a>
                            <?php echo esc_html(self::page_result($page)); ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <?php
    }

    private static function page_result(array $page): string
    {
        return match ($page['status']) {
            'missing' => __('No page here.', 'ask-first-analytics'),
            'checked' => [] === $page['trackers'] ? __('Checked.', 'ask-first-analytics')
                : implode(', ', array_map([Ask_First_Analytics_Signals::class, 'tracker_label'], $page['trackers'])),
            /* translators: %s: Error text or status code. */
            default   => sprintf(__('Could not be opened (%s).', 'ask-first-analytics'), $page['message'] ?: $page['http_code']),
        };
    }

    /** Runs without a click when there is no usable result, but never in a loop. */
    private static function needs_automatic_check(array $report): bool
    {
        $status = $report['site_status'];
        $recent = (int) (Ask_First_Analytics_Site_Check::last_run()['finished_at'] ?? 0) > time() - 300;

        return ! isset($report['blockers']['measurement_id'])
            && ('' === $status['result'] || ! $report['site_status_current'] || (int) $status['pending_since'] > 0) && ! $recent;
    }

    private static function render_check_button(bool $automatic, bool $reload = true): void
    {
        ?>
        <div class="afa-check" data-afa-page-check data-afa-automatic="<?php echo $automatic ? '1' : '0'; ?>" data-afa-reload="<?php echo $reload ? '1' : '0'; ?>">
            <button type="button" class="button" data-afa-start="1" disabled><?php esc_html_e('Check my pages now', 'ask-first-analytics'); ?></button>
            <span data-afa-progress role="status"></span>
            <noscript><?php esc_html_e('Turn on JavaScript to run checks from this screen.', 'ask-first-analytics'); ?></noscript>
        </div>
        <?php
    }

    private static function render_browser_check(array $settings, array $report): void
    {
        self::panel_start(__('Browser check', 'ask-first-analytics'));
        self::browser_check_body($settings, $report);
        self::panel_end();
    }

    private static function browser_check_body(array $settings, array $report): void
    {
        $record = Ask_First_Analytics_Owner_Check::record();
        $passed = Ask_First_Analytics_Owner_Check::passed($settings);
        $current = $passed || ($record['context'] ?? '') === Ask_First_Analytics_Site_Check::context(Ask_First_Analytics_Settings::get_effective_settings());
        $ready = array_intersect_key($report['blockers'], array_flip(['measurement_id', 'privacy_policy', 'pages', 'site_check_required', 'site_check_problem', 'site_check_overdue', 'site_kit_tag'])) === [];
        $passed = $current && ! empty($record['passed']);
        ?>
        <p class="afa-panel__intro"><?php echo esc_html(__('Opens your site here as a new visitor, makes each choice and lists the tracking services your browser contacts. It sends one or two test visits to your Google Analytics.', 'ask-first-analytics')); ?></p>
        <?php if ($current && [] !== $record) : ?>
            <p><span class="afa-pill afa-pill--<?php echo $passed ? 'good' : 'review'; ?>"><?php echo $passed ? esc_html__('Passed', 'ask-first-analytics') : esc_html__('Did not pass', 'ask-first-analytics'); ?></span>
                <span class="description"><?php echo esc_html(self::ago((int) $record['checked_at'])); ?></span></p>
            <ul class="afa-results">
                <?php foreach ((array) $record['results'] as $result) : ?>
                    <li class="afa-results__<?php echo esc_attr($result['status']); ?>"><span class="screen-reader-text"><?php echo esc_html(match ($result['status']) {
                        'pass' => __('Passed:', 'ask-first-analytics'), 'fail' => __('Problem:', 'ask-first-analytics'), default => __('Note:', 'ask-first-analytics'),
                    }); ?></span> <?php echo esc_html($result['message']); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p><strong><?php esc_html_e('Before you start:', 'ask-first-analytics'); ?></strong> <?php esc_html_e('turn off any ad blocker for this site and reload this screen. In Brave or another privacy browser, turn off its shields too. A blocked Google tag makes the check fail.', 'ask-first-analytics'); ?></p>
        <div class="afa-check" data-afa-browser-check>
            <button type="button" class="button<?php echo $ready && ! $passed ? ' button-primary' : ''; ?>" data-afa-start="<?php echo $ready ? '1' : '0'; ?>" disabled><?php echo $current && [] !== $record ? esc_html__('Run it again', 'ask-first-analytics') : esc_html__('Run the browser check', 'ask-first-analytics'); ?></button>
            <span data-afa-progress role="status"><?php echo $ready ? '' : esc_html__('Available once the page check is clear.', 'ask-first-analytics'); ?></span>
            <div data-afa-frame></div>
        </div>
        <p class="description"><?php esc_html_e('What it cannot tell you: it covers only the pages and browser used here, does not read everything inside a request, and says nothing about your legal obligations. The developer test in Advanced goes further.', 'ask-first-analytics'); ?></p>
        <?php
    }

    private static function render_switch(array $settings, array $report, bool $path_shown = false): void
    {
        $on = $settings['enabled'];
        self::panel_start($on ? __('Turn analytics off', 'ask-first-analytics') : __('Turn analytics on', 'ask-first-analytics'));
        self::form_start(self::url('status'));
        ?>
        <input type="hidden" name="<?php echo esc_attr(self::name('enabled')); ?>" value="<?php echo $on ? '0' : '1'; ?>">
        <?php if ($on) : ?>
            <p><?php esc_html_e('Stops counting for everyone. Your pages, wording and checks are kept.', 'ask-first-analytics'); ?></p>
        <?php elseif ($path_shown) : ?>
            <p><?php esc_html_e('Available once the steps above are done.', 'ask-first-analytics'); ?></p>
        <?php elseif ([] !== $report['blockers']) : ?>
            <p><?php esc_html_e('Still needed:', 'ask-first-analytics'); ?></p>
            <ul class="ul-disc"><?php foreach ($report['blockers'] as $blocker) : ?><li><?php echo esc_html($blocker); ?></li><?php endforeach; ?></ul>
        <?php else : ?>
            <p><?php esc_html_e('Visitors will see your banner. Nothing is counted unless they choose Allow.', 'ask-first-analytics'); ?></p>
        <?php endif; ?>
        <p><button type="submit" class="button <?php echo $on ? '' : 'button-primary'; ?>" <?php disabled(! $on && [] !== $report['blockers']); ?>><?php echo $on ? esc_html__('Turn off', 'ask-first-analytics') : esc_html__('Turn on', 'ask-first-analytics'); ?></button></p>
        <?php
        self::form_end();
        self::panel_end();
    }

    /** Keeps the owner on the way back while they are on the Pages tab. */
    private static function render_path_reminder(array $settings, array $report): void
    {
        if ([] === $report['blockers'] || empty($settings['enabled'])) {
            return;
        }
        $next = self::next_action($settings, $report);
        $here = isset($report['blockers']['pages']) && 'pages' === self::current_step(self::path($settings, $report));
        echo '<div class="notice notice-warning inline afa-path-reminder"><p><strong>' . esc_html__('Analytics is paused.', 'ask-first-analytics') . '</strong> ' . esc_html($next['text']) . '.';
        echo $here ? ' ' . esc_html__('Open the pages below, tick the ones you reviewed and include them.', 'ask-first-analytics')
            : ' <a class="button button-primary" href="' . esc_url($next['url']) . '">' . esc_html__('Continue', 'ask-first-analytics') . '</a>';
        echo '</p></div>';
    }

    private static function render_pages(array $settings, bool $setup = false): void
    {
        $healthcare = $settings['healthcare_mode'];
        $report = Ask_First_Analytics_Diagnostics::configuration_report();
        $request = [
            's'    => isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '',
            'type' => isset($_GET['content_type']) ? sanitize_key(wp_unslash((string) $_GET['content_type'])) : '',
        ];
        if (! $setup) {
            self::render_path_reminder($settings, $report);
        }
        $first_run = $healthcare && [] === Ask_First_Analytics_Site_Check::last_run() && '' === $report['site_status']['result'];
        self::panel_start(
            $healthcare ? __('Which pages can count visits?', 'ask-first-analytics') : __('Which pages should stay off?', 'ask-first-analytics'),
            $healthcare ? __('Nothing is counted until you include a page. Open each one before you include it.', 'ask-first-analytics')
                : __('Every public page can count visits after a visitor allows it. Keep off anything private.', 'ask-first-analytics')
        );

        if ($healthcare) {
            self::render_check_button(self::needs_automatic_check($report), $first_run);
        }
        if ($first_run) {
            self::panel_end();
            return;
        }

        if ($healthcare) {
            self::render_scope_switch($settings, $setup);
        }

        $list = Ask_First_Analytics_Content_Inventory::query($request);
        self::render_site_wide($list['site_wide'], $setup);
        ?>
        <form method="get" action="<?php echo esc_url(admin_url('options-general.php')); ?>" class="afa-filters">
            <input type="hidden" name="page" value="<?php echo esc_attr(Ask_First_Analytics_Settings::PAGE_SLUG); ?>">
            <input type="hidden" name="tab" value="<?php echo $setup ? 'setup' : 'pages'; ?>">
            <?php if ($setup) : ?><input type="hidden" name="step" value="pages"><?php endif; ?>
            <label><span class="screen-reader-text"><?php esc_html_e('Search pages', 'ask-first-analytics'); ?></span>
                <input type="search" name="s" value="<?php echo esc_attr($request['s']); ?>" placeholder="<?php echo $healthcare ? esc_attr__('Title or “Public page 12”', 'ask-first-analytics') : esc_attr__('Search pages', 'ask-first-analytics'); ?>"></label>
            <label><span class="screen-reader-text"><?php esc_html_e('Content type', 'ask-first-analytics'); ?></span>
                <select name="content_type">
                    <option value=""><?php esc_html_e('Pages, posts and everything else', 'ask-first-analytics'); ?></option>
                    <?php foreach (Ask_First_Analytics_Content_Inventory::public_post_types() as $type) : ?>
                        <option value="<?php echo esc_attr($type); ?>" <?php selected($type, $request['type']); ?>><?php echo esc_html(get_post_type_object($type)->labels->name ?? $type); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <button type="submit" class="button"><?php esc_html_e('Filter', 'ask-first-analytics'); ?></button>
        </form>
        <?php
        $include = ['approve' => __('Include the pages I reviewed', 'ask-first-analytics')];
        $groups = $healthcare ? [
            'changed'  => [__('Changed since you included them', 'ask-first-analytics'), __('These still count visits. Look them over, then clear the reminder.', 'ask-first-analytics'), ['approve' => __('I looked: these are fine', 'ask-first-analytics'), 'revoke' => __('Stop including', 'ask-first-analytics')]],
            'ready'    => [__('Ready for you to review', 'ask-first-analytics'), __('No forms, booking links or portals were found.', 'ask-first-analytics'), $include + ['exclude' => __('Keep off', 'ask-first-analytics')]],
            'look'     => [__('Worth a closer look', 'ask-first-analytics'), __('Usually fine, but check the reason first. Including a page records that you looked at what is listed.', 'ask-first-analytics'), $include + ['exclude' => __('Keep off', 'ask-first-analytics')]],
            'included' => [__('Included', 'ask-first-analytics'), __('Google never sees the real title or address, only the neutral name shown here.', 'ask-first-analytics'), ['revoke' => __('Stop including', 'ask-first-analytics')]],
            'off'      => [__('Kept off', 'ask-first-analytics'), __('These never count visits, and visiting a form, intake or portal page keeps analytics off until the visitor closes their browser.', 'ask-first-analytics'), ['include' => __('Undo my “keep off”', 'ask-first-analytics')]],
        ] : [
            'included' => [__('Can count visits', 'ask-first-analytics'), '', ['exclude' => __('Keep off', 'ask-first-analytics')]],
            'off'      => [__('Kept off', 'ask-first-analytics'), '', ['include' => __('Undo my “keep off”', 'ask-first-analytics')]],
        ];

        foreach ($groups as $id => [$title, $help, $actions]) {
            if ([] !== $list['groups'][$id]) {
                if ('exclude' === $settings['service_pages'] && $healthcare) {
                    $actions += 'off' === $id ? ['not_service' => __('This is not about a service', 'ask-first-analytics')] : ['service' => __('This is about a service', 'ask-first-analytics')];
                }
                self::render_page_group($id, $title, $help, $actions, $list['groups'][$id], $setup);
            }
        }
        if ([] === array_filter($list['groups'])) {
            echo '<p>' . esc_html__('No published pages match.', 'ask-first-analytics') . '</p>';
        }
        if ($list['capped']) {
            echo '<p class="description">' . esc_html__('Only the first 500 pages are listed. Search to find others.', 'ask-first-analytics') . '</p>';
        }
        if ($setup) {
            $can_continue = ! isset($report['blockers']['pages']);
            echo '<p class="afa-continue">';
            echo $can_continue
                ? '<a class="button button-primary" href="' . esc_url(self::url('setup', ['step' => 'check'])) . '">' . esc_html__('Continue', 'ask-first-analytics') . '</a>'
                : esc_html__('Include at least one page to continue.', 'ask-first-analytics');
            echo '</p>';
        }
        self::panel_end();

    }

    /** @param array<int, array{code: string, detail: string}> $findings */
    private static function render_site_wide(array $findings, bool $setup): void
    {
        $confirm = array_filter($findings, static fn (array $finding): bool => Ask_First_Analytics_Signals::CONFIRM === Ask_First_Analytics_Signals::tier($finding['code']));
        $block = array_diff_key($findings, $confirm);

        if ([] !== $block) {
            echo '<div class="afa-callout afa-callout--review"><p><strong>' . esc_html__('Something on every page keeps them all off:', 'ask-first-analytics') . '</strong></p><ul class="ul-disc">';
            foreach ($block as $finding) {
                echo '<li>' . esc_html(Ask_First_Analytics_Signals::label($finding)) . '</li>';
            }
            echo '</ul><p>' . esc_html__('It is probably in your header, footer or a pop-up. Move it to its own page, then check your pages again.', 'ask-first-analytics') . '</p></div>';
        }
        if ([] === $confirm) {
            return;
        }
        ?>
        <form class="afa-callout" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ask_first_analytics_confirm_site_wide">
            <?php if ($setup) : ?><input type="hidden" name="return_to" value="setup"><?php endif; ?>
            <?php wp_nonce_field('ask_first_analytics_confirm_site_wide'); ?>
            <p><strong><?php esc_html_e('Found on every page, probably in your header or footer:', 'ask-first-analytics'); ?></strong></p>
            <ul class="ul-disc">
                <?php foreach ($confirm as $finding) : ?>
                    <li><?php echo esc_html(Ask_First_Analytics_Signals::label($finding)); ?>
                        <input type="hidden" name="findings[]" value="<?php echo esc_attr(Ask_First_Analytics_Signals::signature($finding)); ?>"></li>
                <?php endforeach; ?>
            </ul>
            <p><?php esc_html_e('That is fine if visitors do not type health details there. What they type or click is not sent to Google by this plugin.', 'ask-first-analytics'); ?></p>
            <button type="submit" class="button"><?php esc_html_e('I looked: this is fine on every page', 'ask-first-analytics'); ?></button>
        </form>
        <?php
    }

    /**
     * @param array<string, string> $actions
     * @param array<int, array<string, mixed>> $items
     */
    private static function render_page_group(string $id, string $title, string $help, array $actions, array $items, bool $setup): void
    {
        $shown = array_slice($items, 0, self::LIST_LIMIT);
        ?>
        <form class="afa-group" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-inventory-form data-afa-group="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="action" value="ask_first_analytics_bulk_content">
            <?php if ($setup) : ?><input type="hidden" name="return_to" value="setup"><?php endif; ?>
            <?php wp_nonce_field('ask_first_analytics_bulk_content'); ?>
            <h3><?php echo esc_html($title . ' (' . count($items) . ')'); ?></h3>
            <?php if ('' !== $help) : ?><p class="description"><?php echo esc_html($help); ?></p><?php endif; ?>
            <ul class="afa-list">
                <?php foreach ($shown as $item) : ?>
                    <?php $selectable = 'off' !== $id || $item['owner_excluded'] || $item['service_page']; ?>
                    <li class="afa-list__row">
                        <label class="afa-list__title">
                            <?php if ($selectable) : ?><input type="checkbox" name="content_ids[]" value="<?php echo esc_attr((string) $item['id']); ?>" data-afa-row-checkbox><?php endif; ?>
                            <span><?php echo esc_html($item['title']); ?></span>
                        </label>
                        <span class="afa-list__why"><?php echo esc_html('' !== $item['reported_as']
                            /* translators: %s: Neutral page name. */
                            ? sprintf(__('“%s” in Google Analytics.', 'ask-first-analytics'), $item['reported_as']) . ' ' . implode(' ', $item['reasons'])
                            : implode(' ', $item['reasons'])); ?></span>
                        <a class="afa-list__open" href="<?php echo esc_url($item['url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open page', 'ask-first-analytics'); ?><span class="screen-reader-text"> <?php echo esc_html($item['title']); ?></span></a>
                        <?php if ([] !== $item['seen']) : ?><input type="hidden" name="seen[<?php echo esc_attr((string) $item['id']); ?>]" value="<?php echo esc_attr(implode(' ', $item['seen'])); ?>"><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($items) > count($shown)) : ?><p class="description"><?php
                /* translators: %d: Number of pages. */
                echo esc_html(sprintf(__('And %d more. Search to find them.', 'ask-first-analytics'), count($items) - count($shown))); ?></p><?php endif; ?>
            <div class="afa-actions">
                <label class="afa-select-all"><input type="checkbox" data-afa-select-all> <?php esc_html_e('Select all', 'ask-first-analytics'); ?></label>
                <?php foreach ($actions as $operation => $label) : ?>
                    <button type="submit" name="bulk_operation" value="<?php echo esc_attr($operation); ?>" class="button<?php echo 'approve' === $operation ? ' button-primary' : ''; ?>" data-afa-bulk-submit><?php echo esc_html($label); ?></button>
                <?php endforeach; ?>
                <span data-afa-selection-status role="status"></span>
                <?php if ('included' === $id && '' !== $items[0]['reported_as']) : ?>
                    <a class="afa-list__open" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=ask_first_analytics_page_key'), 'ask_first_analytics_page_key')); ?>"><?php esc_html_e('Download names, titles and addresses (CSV)', 'ask-first-analytics'); ?></a>
                <?php endif; ?>
            </div>
        </form>
        <?php
    }

    /** The owner's choice between every reviewed page and general pages only. */
    private static function render_scope_switch(array $settings, bool $setup): void
    {
        $name = self::name('service_pages');
        self::form_start($setup ? self::url('setup', ['step' => 'pages']) : self::url('pages'), 'data-afa-autosave');
        ?>
        <div class="afa-scope">
        <input type="hidden" name="<?php echo esc_attr($name); ?>" value="allow">
        <label class="afa-switch">
            <input type="checkbox" role="switch" name="<?php echo esc_attr($name); ?>" value="exclude" aria-describedby="afa-scope-help" <?php checked('exclude', $settings['service_pages']); ?>>
            <span><?php esc_html_e('Leave out service and condition pages', 'ask-first-analytics'); ?></span>
        </label>
        <p class="description" id="afa-scope-help"><?php esc_html_e('Off (standard): any public page you review can count visits, under a neutral name. On (conservative): pages about the care you provide, such as “Trauma therapy”, stay off, and only general pages such as your home page, about page and blog can count. Google tells healthcare organizations covered by HIPAA not to use its tags on pages about health care services.', 'ask-first-analytics'); ?></p>
        <button type="submit" class="button" data-afa-autosave-button><?php esc_html_e('Save', 'ask-first-analytics'); ?></button>
        </div>
        <?php
        self::form_end();
    }

    private static function render_appearance(array $settings, array $effective, bool $setup = false): void
    {
        $tokens = $settings['appearance_tokens'];
        $defaults = Ask_First_Analytics_Plugin::wording(array_fill_keys(['banner_title', 'banner_description', 'privacy_link_label', 'grant_button_label', 'deny_button_label'], '') + $effective);
        $variant = in_array($settings['prompt_variant'], ['card', 'corner'], true) ? 'card-right' : $settings['prompt_variant'];
        self::panel_start(__('Make the banner look like yours', 'ask-first-analytics'));
        ?>
        <div class="afa-appearance">
            <div>
                <?php self::form_start($setup ? self::url('setup', ['step' => 'pages']) : '', 'data-afa-appearance'); ?>
                <?php
                self::choices('appearance', __('Style', 'ask-first-analytics'), $settings['appearance'], [
                    'match'   => __('Match my site', 'ask-first-analytics'),
                    'neutral' => __('Neutral', 'ask-first-analytics'),
                    'custom'  => __('Custom', 'ask-first-analytics'),
                ]);
                ?>
                <div class="afa-field" data-afa-colors hidden>
                    <?php foreach (['surface' => __('Panel', 'ask-first-analytics'), 'text' => __('Text', 'ask-first-analytics'), 'primary-bg' => __('Buttons', 'ask-first-analytics')] as $token => $label) : ?>
                        <label class="afa-color"><input type="color" data-afa-color="<?php echo esc_attr($token); ?>"> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                </div>
                <p data-afa-contrast role="status"></p>
                <?php foreach (['surface', 'text', 'link', 'primary-bg', 'primary-text', 'font-body', 'font-heading', 'text-size', 'radius', 'button-radius', 'shadow'] as $token) : ?>
                    <input type="hidden" data-afa-token="<?php echo esc_attr($token); ?>" name="<?php echo esc_attr(self::name('appearance_tokens')); ?>[<?php echo esc_attr($token); ?>]" value="<?php echo esc_attr($tokens[$token] ?? ''); ?>">
                <?php endforeach; ?>
                <?php
                self::choices('appearance_scheme', __('Light or dark', 'ask-first-analytics'), $settings['appearance_scheme'], [
                    'site' => __('Same as my site', 'ask-first-analytics'),
                    'dark' => __('Dark', 'ask-first-analytics'),
                    'auto' => __('Follow the visitor’s device', 'ask-first-analytics'),
                ]);
                ?>
                <p class="description" data-afa-scheme-note hidden><?php esc_html_e('Best when your site has a dark version too. Otherwise visitors who use dark mode see a dark banner on your light site.', 'ask-first-analytics'); ?></p>
                <?php
                self::choices('prompt_variant', __('Layout', 'ask-first-analytics'), $variant, [
                    'banner'      => __('Bottom bar', 'ask-first-analytics'),
                    'bar-top'     => __('Top bar', 'ask-first-analytics'),
                    'card-left'   => __('Card, left', 'ask-first-analytics'),
                    'card-center' => __('Card, center', 'ask-first-analytics'),
                    'card-right'  => __('Card, right', 'ask-first-analytics'),
                    'modal'       => __('Centered pop-up', 'ask-first-analytics'),
                ]);
                ?>
                <p class="description" data-afa-modal-note hidden><?php esc_html_e('Covers the page until the visitor answers or presses Escape, which leaves analytics off. Pages where analytics never runs, such as your contact page, show a card instead so nobody looking for help is stopped.', 'ask-first-analytics'); ?></p>
                <?php
                self::render_shape($settings);
                self::render_media($settings);
                self::choices('banner_motion', __('Animation', 'ask-first-analytics'), $settings['banner_motion'], [
                    'none'  => __('None', 'ask-first-analytics'),
                    'fade'  => __('Fade in', 'ask-first-analytics'),
                    'slide' => __('Slide in', 'ask-first-analytics'),
                    'zoom'  => __('Grow in', 'ask-first-analytics'),
                ]);
                ?>
                <p class="description"><?php esc_html_e('Visitors who ask their device for less motion never see it.', 'ask-first-analytics'); ?></p>
                <?php
                self::choices('fallback_position', __('“Privacy choices” control', 'ask-first-analytics'), $settings['fallback_position'], [
                    'bottom-right' => __('Floating, right', 'ask-first-analytics'),
                    'bottom-left'  => __('Floating, left', 'ask-first-analytics'),
                    'footer'       => __('Below my footer', 'ask-first-analytics'),
                ]);
                ?>
                <p class="description"><?php esc_html_e('To put it inside your own footer or menu, add the “Analytics privacy choices” block or the [ask_first_analytics_privacy_choices] shortcode there. It then replaces this one.', 'ask-first-analytics'); ?></p>
                <details class="afa-details">
                    <summary><?php esc_html_e('Edit wording', 'ask-first-analytics'); ?></summary>
                    <p class="description"><?php esc_html_e('Leave a field blank for the standard wording. Say that Google Analytics is used, what it receives and that it is optional. Do not call it anonymous. Changing the wording asks every visitor again.', 'ask-first-analytics'); ?></p>
                    <?php
                    foreach ([
                        'banner_title'       => [__('Heading', 'ask-first-analytics'), 'title'],
                        'banner_description' => [__('Message', 'ask-first-analytics'), 'description'],
                        'privacy_link_label' => [__('Privacy policy link', 'ask-first-analytics'), 'link'],
                        'deny_button_label'  => [__('“No” button', 'ask-first-analytics'), 'deny'],
                        'grant_button_label' => [__('“Yes” button', 'ask-first-analytics'), 'grant'],
                    ] as $field => [$label, $part]) :
                        ?>
                        <div class="afa-field">
                            <label for="afa-<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?></label>
                            <?php if ('description' === $part) : ?>
                                <textarea id="afa-<?php echo esc_attr($field); ?>" class="large-text" rows="5" name="<?php echo esc_attr(self::name($field)); ?>" placeholder="<?php echo esc_attr($defaults[$part]); ?>" data-afa-text="<?php echo esc_attr($part); ?>"><?php echo esc_textarea((string) $settings[$field]); ?></textarea>
                            <?php else : ?>
                                <input id="afa-<?php echo esc_attr($field); ?>" class="regular-text" type="text" name="<?php echo esc_attr(self::name($field)); ?>" value="<?php echo esc_attr((string) $settings[$field]); ?>" placeholder="<?php echo esc_attr($defaults[$part]); ?>" data-afa-text="<?php echo esc_attr($part); ?>">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </details>
                <?php submit_button($setup ? __('Save and continue', 'ask-first-analytics') : __('Save', 'ask-first-analytics')); ?>
                <?php self::form_end(); ?>
            </div>
            <div class="afa-preview" data-afa-preview data-afa-preview-url="<?php echo esc_url(Ask_First_Analytics_Appearance::preview_url()); ?>">
                <div class="afa-preview__sizes" role="group" aria-label="<?php esc_attr_e('Preview light or dark', 'ask-first-analytics'); ?>" data-afa-schemes hidden>
                    <button type="button" class="button" data-afa-night="0" aria-pressed="true"><?php esc_html_e('Light', 'ask-first-analytics'); ?></button>
                    <button type="button" class="button" data-afa-night="1" aria-pressed="false"><?php esc_html_e('Dark', 'ask-first-analytics'); ?></button>
                </div>
                <div class="afa-preview__sizes" role="group" aria-label="<?php esc_attr_e('Preview size', 'ask-first-analytics'); ?>">
                    <button type="button" class="button" data-afa-size="desktop" aria-pressed="true"><?php esc_html_e('Desktop', 'ask-first-analytics'); ?></button>
                    <button type="button" class="button" data-afa-size="phone" aria-pressed="false"><?php esc_html_e('Phone', 'ask-first-analytics'); ?></button>
                </div>
                <div class="afa-preview__stage" data-afa-stage></div>
            </div>
        </div>
        <?php
        self::panel_end();
    }

    /** Fonts, sizes, corners and shadow. Each follows the site until the owner changes it. */
    private static function render_shape(array $settings): void
    {
        $adjusted = $settings['appearance_adjust'];
        $name = self::name('appearance_adjust');
        $select = static function (string $key, string $label, array $options) use ($adjusted, $name): void {
            printf('<div class="afa-shape"><label for="afa-adjust-%1$s">%2$s</label><select id="afa-adjust-%1$s" name="%3$s[%1$s]" data-afa-adjust="%1$s">', esc_attr($key), esc_html($label), esc_attr($name));
            foreach ($options as $value => $text) {
                printf('<option value="%s" %s>%s</option>', esc_attr($value), selected($adjusted[$key] ?? '', $value, false), esc_html($text));
            }
            echo '</select></div>';
        };
        $range = static function (string $key, string $label) use ($adjusted, $name): void {
            [$least, $most] = Ask_First_Analytics_Appearance::RANGES[$key];
            ?>
            <div class="afa-shape">
                <label for="afa-adjust-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                <input type="hidden" name="<?php echo esc_attr($name . '[' . $key . ']'); ?>" value="<?php echo esc_attr($adjusted[$key] ?? ''); ?>" data-afa-adjust="<?php echo esc_attr($key); ?>">
                <input id="afa-adjust-<?php echo esc_attr($key); ?>" type="range" min="<?php echo esc_attr((string) $least); ?>" max="<?php echo esc_attr((string) $most); ?>" data-afa-range="<?php echo esc_attr($key); ?>" aria-describedby="afa-value-<?php echo esc_attr($key); ?>">
                <span class="afa-shape__value"><span id="afa-value-<?php echo esc_attr($key); ?>" data-afa-value="<?php echo esc_attr($key); ?>"></span>
                <button type="button" class="button-link" data-afa-reset="<?php echo esc_attr($key); ?>" aria-label="<?php
                    /* translators: %s: Name of the setting, such as Text size. */
                    echo esc_attr(sprintf(__('%s: use my site’s', 'ask-first-analytics'), $label)); ?>" hidden><?php esc_html_e('Use my site’s', 'ask-first-analytics'); ?></button></span>
            </div>
            <?php
        };
        echo '<fieldset class="afa-field"><legend>' . esc_html__('Font, size, corners and shadow', 'ask-first-analytics') . '</legend>';
        $select('font', __('Font', 'ask-first-analytics'), [
            ''        => __('From my site', 'ask-first-analytics'),
            'body'    => __('My text font everywhere', 'ask-first-analytics'),
            'heading' => __('My heading font everywhere', 'ask-first-analytics'),
            'system'  => __('Simple system font', 'ask-first-analytics'),
        ]);
        $range('text-size', __('Text size', 'ask-first-analytics'));
        $range('radius', __('Panel corners', 'ask-first-analytics'));
        $range('button-radius', __('Button corners', 'ask-first-analytics'));
        $select('shadow', __('Shadow', 'ask-first-analytics'), [
            ''       => __('From my site', 'ask-first-analytics'),
            'none'   => __('None', 'ask-first-analytics'),
            'soft'   => __('Soft', 'ask-first-analytics'),
            'medium' => __('Medium', 'ask-first-analytics'),
            'strong' => __('Strong', 'ask-first-analytics'),
        ]);
        $select('size', __('Banner size', 'ask-first-analytics'), [
            'small' => __('Compact', 'ask-first-analytics'),
            ''      => __('Standard', 'ask-first-analytics'),
            'large' => __('Roomy', 'ask-first-analytics'),
        ]);
        echo '</fieldset>';
    }

    private static function render_media(array $settings): void
    {
        $options = ['none' => __('None', 'ask-first-analytics')];
        foreach (['logo' => __('My logo', 'ask-first-analytics'), 'site-icon' => __('My site icon', 'ask-first-analytics')] as $media => $label) {
            if ('' !== Ask_First_Analytics_Appearance::image_url($media, $settings) || $media === $settings['banner_media']) {
                $options[$media] = $label;
            }
        }
        $options += [
            'shield' => __('Shield', 'ask-first-analytics'),
            'chart'  => __('Chart', 'ask-first-analytics'),
            'image'  => __('Another picture', 'ask-first-analytics'),
        ];
        self::choices('banner_media', __('Logo or icon', 'ask-first-analytics'), $settings['banner_media'], $options);
        foreach (array_diff(array_keys($options), ['none', 'image']) as $media) {
            echo '<template data-afa-media="' . esc_attr($media) . '">' . Ask_First_Analytics_Appearance::media_html($media, $settings) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        ?>
        <template data-afa-media="image"><span class="ask-first-analytics-media" data-afa-part="media" aria-hidden="true"><img src="<?php echo esc_url(Ask_First_Analytics_Appearance::image_url('image', $settings)); ?>" alt=""></span></template>
        <p data-afa-image hidden>
            <input type="hidden" name="<?php echo esc_attr(self::name('banner_image_id')); ?>" value="<?php echo esc_attr((string) $settings['banner_image_id']); ?>" data-afa-image-id>
            <button type="button" class="button" data-afa-pick><?php esc_html_e('Choose a picture', 'ask-first-analytics'); ?></button>
        </p>
        <?php
    }

    private static function render_advanced(array $settings, array $effective, array $report): void
    {
        self::panel_start(__('Rules that keep content off', 'ask-first-analytics'), __('These apply before anything you include under Pages.', 'ask-first-analytics'));
        self::form_start();
        ?>
        <div class="afa-field">
            <label for="afa-excluded-paths"><?php esc_html_e('Addresses', 'ask-first-analytics'); ?></label>
            <textarea id="afa-excluded-paths" class="large-text code" rows="4" name="<?php echo esc_attr(self::name('excluded_path_prefixes')); ?>"><?php echo esc_textarea(implode("\n", $settings['excluded_path_prefixes'])); ?></textarea>
            <p class="description"><?php esc_html_e('One per line. /apply covers /apply, /Apply and everything under them, but not /application.', 'ask-first-analytics'); ?></p>
        </div>
        <fieldset class="afa-field">
            <legend><?php esc_html_e('Content types', 'ask-first-analytics'); ?></legend>
            <input type="hidden" name="<?php echo esc_attr(self::name('excluded_post_types')); ?>[]" value="">
            <?php foreach (Ask_First_Analytics_Content_Inventory::public_post_types() as $type) : ?>
                <label class="afa-inline"><input type="checkbox" name="<?php echo esc_attr(self::name('excluded_post_types')); ?>[]" value="<?php echo esc_attr($type); ?>" <?php checked(in_array($type, $settings['excluded_post_types'], true)); ?>> <?php echo esc_html(get_post_type_object($type)->labels->name ?? $type); ?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="afa-field">
            <label for="afa-sensitive-blocks"><?php esc_html_e('Blocks', 'ask-first-analytics'); ?></label>
            <textarea id="afa-sensitive-blocks" class="large-text code" rows="2" name="<?php echo esc_attr(self::name('sensitive_block_names')); ?>"><?php echo esc_textarea(implode("\n", $settings['sensitive_block_names'])); ?></textarea>
            <p class="description"><?php esc_html_e('One block name per line, such as acf/site-form. Any page containing it stays off.', 'ask-first-analytics'); ?></p>
        </div>
        <div class="afa-field">
            <label for="afa-excluded-ids"><?php esc_html_e('Page IDs', 'ask-first-analytics'); ?></label>
            <textarea id="afa-excluded-ids" class="large-text code" rows="2" name="<?php echo esc_attr(self::name('excluded_page_ids')); ?>"><?php echo esc_textarea(implode("\n", $settings['excluded_page_ids'])); ?></textarea>
            <p class="description"><?php esc_html_e('Filled in when you choose “Keep off” under Pages.', 'ask-first-analytics'); ?></p>
        </div>
        <?php if (! $settings['healthcare_mode']) : ?>
            <p><input type="hidden" name="<?php echo esc_attr(self::name('exclude_logged_in')); ?>" value="0">
                <label><input type="checkbox" name="<?php echo esc_attr(self::name('exclude_logged_in')); ?>" value="1" <?php checked($settings['exclude_logged_in']); ?>> <?php esc_html_e('Do not count logged-in users', 'ask-first-analytics'); ?></label></p>
        <?php endif; ?>
        <?php
        submit_button(__('Save rules', 'ask-first-analytics'));
        self::form_end();
        self::panel_end();

        self::panel_start(__('Healthcare protections', 'ask-first-analytics'), __('Page review, neutral page names, automatic checks and the pause after private pages.', 'ask-first-analytics'));
        self::form_start('', 'data-afa-confirm="' . esc_attr__('Change healthcare protections? Every visitor is asked again. Without them, all public pages report their real titles and addresses to Google.', 'ask-first-analytics') . '"');
        ?>
        <input type="hidden" name="<?php echo esc_attr(self::name('healthcare_mode')); ?>" value="0">
        <p><label><input type="checkbox" name="<?php echo esc_attr(self::name('healthcare_mode')); ?>" value="1" <?php checked($settings['healthcare_mode']); ?>> <?php esc_html_e('This site offers health or therapy services', 'ask-first-analytics'); ?></label></p>
        <p class="description"><?php esc_html_e('A visitor’s Allow is not a HIPAA authorization, and Google Analytics must never receive patient information.', 'ask-first-analytics'); ?></p>
        <?php
        submit_button(__('Save', 'ask-first-analytics'), 'secondary');
        self::form_end();
        self::panel_end();

        self::panel_start(__('Ask visitors again', 'ask-first-analytics'), __('Happens by itself after 12 months, and when your wording, privacy policy or Google Analytics ID changes.', 'ask-first-analytics'));
        ?>
        <p><?php
            /* translators: 1: Date, 2: Reason. */
            echo esc_html(sprintf(__('Last time: %1$s. Reason: %2$s.', 'ask-first-analytics'), self::format_date($settings['consent_revision_updated_at']), $settings['consent_revision_reason'] ?: __('first setup', 'ask-first-analytics'))); ?></p>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-confirm="<?php esc_attr_e('Ask every visitor again?', 'ask-first-analytics'); ?>">
            <input type="hidden" name="action" value="ask_first_analytics_reset_consent">
            <?php wp_nonce_field('ask_first_analytics_reset_consent'); ?>
            <button type="submit" class="button"><?php esc_html_e('Ask everyone again now', 'ask-first-analytics'); ?></button>
        </form>
        <?php
        self::panel_end();
        self::render_evidence($effective, $report);
    }

    private static function evidence_label(string $status): string
    {
        return match ($status) {
            'verified' => __('Current', 'ask-first-analytics'),
            'stale' => __('Needs renewal', 'ask-first-analytics'),
            'partial' => __('Incomplete', 'ask-first-analytics'),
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

    private static function render_evidence(array $settings, array $report): void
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
        $open = [] !== $errors || isset($_GET['afa_review']);
        $page_check_open = array_intersect_key($report['blockers'], array_flip(['site_kit_tag', 'site_check_required', 'site_check_problem', 'site_check_overdue']));
        self::panel_start(__('Developer test record (optional)', 'ask-first-analytics'), __('For organizations that want a deeper, documented review. It never switches analytics on or off, and it does not certify HIPAA compliance.', 'ask-first-analytics'), 'afa-evidence');
        ?>
        <details class="afa-details" <?php echo $open ? 'open' : ''; ?>>
        <summary><?php
            /* translators: %s: Status of the record. */
            echo esc_html(sprintf(__('Record: %s', 'ask-first-analytics'), self::evidence_label((string) $verification['status']))); ?></summary>
        <p><?php esc_html_e('A developer runs the real-Google tests on an isolated copy of this site with made-up data and gives you acceptance-receipt.json.', 'ask-first-analytics'); ?>
            <a href="<?php echo esc_url(ASK_FIRST_ANALYTICS_URL . 'docs/healthcare-site-verification.md'); ?>"><?php esc_html_e('Developer instructions', 'ask-first-analytics'); ?></a></p>
        <?php if (! empty($record['recorded_at'])) : ?><p><?php
            /* translators: %s: Date. */
            echo esc_html(sprintf(__('Last recorded %s.', 'ask-first-analytics'), self::format_date((string) $record['recorded_at']))); ?></p><?php endif; ?>
        <?php if (Ask_First_Analytics_Verification::qualification_mode()) : ?><p><strong><?php esc_html_e('Test mode is active on this non-production site: the browser check is not required.', 'ask-first-analytics'); ?></strong></p><?php endif; ?>
        <?php if ([] !== $page_check_open) : ?><p><?php esc_html_e('The page check must be clear before a record can be saved.', 'ask-first-analytics'); ?> <a href="<?php echo esc_url(self::url('status')); ?>"><?php esc_html_e('Go to Status', 'ask-first-analytics'); ?></a></p><?php endif; ?>
        <?php if ($errors) : ?>
            <div id="afa-review-errors" class="notice notice-error inline" role="alert" tabindex="-1">
                <h3><?php echo ($feedback['action'] ?? '') === 'clear' ? esc_html__('The record could not be deleted', 'ask-first-analytics') : esc_html__('The record was not saved', 'ask-first-analytics'); ?></h3>
                <p><?php echo ($feedback['action'] ?? '') === 'clear'
                    ? esc_html__('Try again.', 'ask-first-analytics')
                    : esc_html__('Your entries have been kept where safe. Correct the items below and submit again.', 'ask-first-analytics'); ?></p>
                <ul class="ul-disc"><?php foreach ($errors as $error) : ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="afa-form afa-review-sections">
            <input type="hidden" name="action" value="ask_first_analytics_record_verification">
            <?php wp_nonce_field('ask_first_analytics_record_verification'); ?>
            <?php if (! empty($field_errors['checks'])) : ?><div id="afa-error-checks" class="afa-field-error"><p><?php esc_html_e('Confirm each review statement before saving:', 'ask-first-analytics'); ?></p><ul class="ul-disc"><?php foreach ($field_errors['checks'] as $error) : ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <fieldset class="afa-field"><legend><?php esc_html_e('1. Google destination and settings', 'ask-first-analytics'); ?></legend>
                <p><?php echo esc_html(sprintf(__('Measurement ID: %s', 'ask-first-analytics'), $settings['measurement_id'] ?: __('Not configured', 'ask-first-analytics'))); ?></p>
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
            <?php submit_button(__('Save the record', 'ask-first-analytics'), 'secondary'); ?>
        </form>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-afa-confirm="<?php esc_attr_e('Delete the developer test record?', 'ask-first-analytics'); ?>">
            <input type="hidden" name="action" value="ask_first_analytics_clear_verification">
            <?php wp_nonce_field('ask_first_analytics_clear_verification'); ?>
            <button type="submit" class="button"><?php esc_html_e('Delete the record', 'ask-first-analytics'); ?></button>
        </form>
        </details>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="ask_first_analytics_export_verification">
            <?php wp_nonce_field('ask_first_analytics_export_verification'); ?>
            <p><button type="submit" class="button"><?php esc_html_e('Download settings, page decisions and checks', 'ask-first-analytics'); ?></button></p>
        </form>
        <?php
        self::panel_end();
    }

    private static function render_feedback(): void
    {
        $bulk = Ask_First_Analytics_Content_Inventory::consume_feedback();
        if ([] !== $bulk) {
            $tone = [] !== $bulk['errors'] ? 'warning' : 'success';
            echo '<div class="notice notice-' . esc_attr($tone) . ' is-dismissible"><p>';
            /* translators: 1: Number changed, 2: Number selected. */
            echo esc_html(sprintf(__('%1$d of %2$d selected pages updated.', 'ask-first-analytics'), (int) $bulk['succeeded'], (int) $bulk['selected']));
            echo '</p>';
            if ([] !== $bulk['errors']) {
                echo '<ul class="ul-disc">';
                foreach ($bulk['errors'] as $error) {
                    echo '<li>' . esc_html($error) . '</li>';
                }
                echo '</ul>';
            }
            echo '</div>';
        }

        $notices = [
            'afa_review' => ['saved' => __('Developer test record saved.', 'ask-first-analytics'), 'cleared' => __('Developer test record deleted.', 'ask-first-analytics')],
            'afa_reset'  => ['complete' => __('Every visitor will be asked again.', 'ask-first-analytics')],
        ];
        foreach ($notices as $parameter => $messages) {
            $value = isset($_GET[$parameter]) ? sanitize_key(wp_unslash((string) $_GET[$parameter])) : '';
            if (isset($messages[$value])) {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($messages[$value]) . '</p></div>';
            }
        }
    }

    private static function render_tabs(string $current, array $settings): void
    {
        echo '<nav class="nav-tab-wrapper afa-tabs" aria-label="' . esc_attr__('Ask First Analytics sections', 'ask-first-analytics') . '">';
        foreach (self::tabs() as $slug => $label) {
            printf(
                '<a class="nav-tab%s" href="%s"%s>%s</a>',
                $current === $slug ? ' nav-tab-active' : '',
                esc_url(self::url($slug)),
                $current === $slug ? ' aria-current="page"' : '',
                esc_html($label)
            );
        }
        if (! $settings['setup_finished']) {
            echo '<a class="nav-tab" href="' . esc_url(self::url('setup')) . '">' . esc_html__('Guided setup', 'ask-first-analytics') . '</a>';
        }
        echo '</nav>';
    }

    private static function panel_start(string $title, string $intro = '', string $id = ''): void
    {
        echo '<section class="afa-panel"' . ('' !== $id ? ' id="' . esc_attr($id) . '"' : '') . '><h2>' . esc_html($title) . '</h2>';
        if ('' !== $intro) {
            echo '<p class="afa-panel__intro">' . esc_html($intro) . '</p>';
        }
    }

    private static function panel_end(): void
    {
        echo '</section>';
    }

    private static function name(string $field): string
    {
        return Ask_First_Analytics_Settings::OPTION_NAME . '[' . $field . ']';
    }

    /** @param string $attributes Extra attributes, already escaped. */
    private static function form_start(string $return_url = '', string $attributes = ''): void
    {
        echo '<form action="options.php" method="post" class="afa-form" ' . $attributes . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        settings_fields(Ask_First_Analytics_Settings::OPTION_GROUP);
        if ('' !== $return_url) {
            // WordPress returns to the last field with this name.
            echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr($return_url) . '">';
        }
    }

    private static function form_end(): void
    {
        echo '</form>';
    }

    /** @param array<string, string> $options */
    private static function choices(string $field, string $legend, string $current, array $options): void
    {
        echo '<fieldset class="afa-choices"><legend>' . esc_html($legend) . '</legend>';
        foreach ($options as $value => $label) {
            printf(
                '<label><input type="radio" name="%1$s" value="%2$s" data-afa-choice="%3$s" %4$s><span>%5$s</span></label>',
                esc_attr(self::name($field)),
                esc_attr($value),
                esc_attr($field),
                checked($value, $current, false),
                esc_html($label)
            );
        }
        echo '</fieldset>';
    }

    private static function ago(int $timestamp): string
    {
        /* translators: %s: Time span, such as "5 minutes". */
        return $timestamp > 0 ? sprintf(__('Checked %s ago.', 'ask-first-analytics'), human_time_diff($timestamp)) : '';
    }

    private static function format_date(string $value): string
    {
        $timestamp = strtotime($value);

        return '' === $value || false === $timestamp
            ? __('not recorded', 'ask-first-analytics')
            : (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
    }
}
