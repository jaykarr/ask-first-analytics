<?php
/**
 * Automatic check of the pages visitors receive.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Requests public pages the way a visitor would, records what is on them and
 * keeps one small status that decides whether healthcare collection may run.
 *
 * A page check reads delivered HTML only. It cannot see what scripts add later;
 * that is what the owner-run browser check is for.
 */
final class Ask_First_Analytics_Site_Check
{
    public const STATUS_OPTION = 'ask_first_analytics_site_status';
    public const RUN_OPTION = 'ask_first_analytics_site_check';
    public const CRON_DAILY = 'ask_first_analytics_daily_check';
    public const CRON_STEP = 'ask_first_analytics_check_step';

    /** Raise this when detection changes enough that every site should be checked again. */
    private const GENERATION = 2;
    /** Unfinished rechecks and missed daily checks pause collection after these ages. */
    private const PENDING_LIMIT = 86400;
    private const MAX_AGE = 7 * 86400;
    private const MAX_CANDIDATES = 200;
    private const LOCK_SECONDS = 90;

    public static function register_hooks(): void
    {
        add_action('init', [self::class, 'ensure_schedule']);
        add_action(self::CRON_DAILY, [self::class, 'run_scheduled']);
        add_action(self::CRON_STEP, [self::class, 'run_scheduled']);
        add_action('wp_ajax_ask_first_analytics_check_step', [self::class, 'handle_ajax_step']);

        foreach (['switch_theme', 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete',
            'wp_update_nav_menu', 'customize_save_after', 'update_option_sidebars_widgets', 'update_option_widget_block',
            'update_option_widget_text', 'update_option_widget_custom_html'] as $hook) {
            add_action($hook, [self::class, 'request_recheck'], 10, 0);
        }
        add_action('save_post', [self::class, 'handle_saved_post'], 30, 2);
        // Fires only when a stored value really changed, such as switching analytics off.
        add_action('update_option_' . Ask_First_Analytics_Settings::OPTION_NAME, [self::class, 'purge_page_caches'], 10, 0);
        add_action('deleted_post', [Ask_First_Analytics_Page_Policy::class, 'reset_cache'], 10, 0);
    }

    /** Collection depends on this summary, so it stays small and autoloaded. @return array<string, mixed> */
    public static function status(): array
    {
        $stored = get_option(self::STATUS_OPTION, []);

        return array_merge(
            ['context' => '', 'result' => '', 'checked_at' => 0, 'pending_since' => 0, 'generation' => 0,
                'problems' => [], 'owner_check' => []],
            is_array($stored) ? $stored : []
        );
    }

    public static function update_status(array $changes): void
    {
        // A long page check may still hold the status from before another request changed it.
        wp_cache_delete('alloptions', 'options');
        $status = array_merge(self::status(), $changes);
        update_option(self::STATUS_OPTION, $status, true);
        Ask_First_Analytics_Page_Policy::reset_cache();
    }

    /** What the owner configured. A change here means earlier checks describe a different setup. */
    public static function context(array $settings): string
    {
        return hash('sha256', (string) wp_json_encode([
            strtolower(home_url('/')),
            ! empty($settings['healthcare_mode']),
            (string) ($settings['measurement_id'] ?? ''),
            (string) ($settings['privacy_policy_url'] ?? ''),
        ]));
    }

    /**
     * Site-wide reasons healthcare collection is paused. Reads one autoloaded option.
     *
     * @return string[]
     */
    public static function pause_codes(array $settings, bool $during_owner_check = false): array
    {
        $status = self::status();
        $codes = [];
        $now = time();

        if (Ask_First_Analytics_Diagnostics::site_kit_places_tag()) {
            $codes[] = 'site_kit_tag';
        }

        if ('' === $status['result'] || $status['context'] !== self::context($settings)) {
            $codes[] = 'site_check_required';
        } elseif ('clear' !== $status['result']) {
            $codes[] = 'site_check_problem';
        } elseif (((int) $status['pending_since'] > 0 && $now - (int) $status['pending_since'] > self::PENDING_LIMIT)
            || $now - (int) $status['checked_at'] > self::MAX_AGE) {
            $codes[] = 'site_check_overdue';
        }

        if (! $during_owner_check && ! Ask_First_Analytics_Verification::qualification_mode()
            && ! Ask_First_Analytics_Owner_Check::passed($settings)) {
            $codes[] = 'browser_check_required';
        }

        return $codes;
    }

    /** When the current check result stops counting, unless a newer check replaces it. */
    public static function valid_until(): int
    {
        $status = self::status();
        $deadline = (int) $status['checked_at'] + self::MAX_AGE;

        return (int) $status['pending_since'] > 0 ? min($deadline, (int) $status['pending_since'] + self::PENDING_LIMIT) : $deadline;
    }

    /** @return array<string, string> */
    public static function pause_labels(): array
    {
        return [
            'site_kit_tag'           => __('Site Kit is set to add its own Google Analytics code. Turn that off in Site Kit.', 'ask-first-analytics'),
            'site_check_required'    => __('The page check has not run for the current settings.', 'ask-first-analytics'),
            'site_check_problem'     => __('The page check found something to fix.', 'ask-first-analytics'),
            'site_check_overdue'     => __('The automatic page check has not been able to finish.', 'ask-first-analytics'),
            'browser_check_required' => __('The browser check has not passed for the current settings.', 'ask-first-analytics'),
        ];
    }

    /** Something around the pages changed: keep collecting, and check again soon. */
    public static function request_recheck(): void
    {
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $status = self::status();

        if ('' === $status['result'] && empty($settings['enabled'])) {
            return;
        }
        if (0 === (int) $status['pending_since']) {
            self::update_status(['pending_since' => time()]);
        }
        // A run already in progress may have read pages from before this change.
        delete_option(self::RUN_OPTION);
        if (! wp_next_scheduled(self::CRON_STEP)) {
            wp_schedule_single_event(time() + 60, self::CRON_STEP);
        }
    }

    public static function handle_saved_post(int $post_id, WP_Post $post): void
    {
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id) || 'auto-draft' === $post->post_status) {
            return;
        }
        $shared = in_array($post->post_type, ['wp_template', 'wp_template_part', 'wp_navigation', 'wp_block', 'elementor_library',
            'fl-builder-template', 'et_header_layout', 'et_footer_layout', 'et_body_layout', 'et_template', 'bricks_template',
            'ct_template', 'oxygen_header', 'oxygen_footer', 'kadence_element', 'astra-advanced-hook', 'gp_elements'], true);

        if ($shared || '' !== get_post_meta($post_id, Ask_First_Analytics_Healthcare::META_KEY, true)) {
            self::request_recheck();
        }
    }

    public static function ensure_schedule(): void
    {
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $scheduled = wp_next_scheduled(self::CRON_DAILY);

        if (empty($settings['enabled'])) {
            if ($scheduled) {
                wp_clear_scheduled_hook(self::CRON_DAILY);
            }
            return;
        }
        if (! $scheduled) {
            wp_schedule_event(time() + 3600, 'daily', self::CRON_DAILY);
        }
        if (self::GENERATION !== (int) self::status()['generation'] && '' !== self::status()['result']) {
            self::update_status(['generation' => self::GENERATION]);
            self::request_recheck();
        }
    }

    public static function run_scheduled(): void
    {
        $progress = self::step(20.0);

        if (empty($progress['done'])) {
            wp_schedule_single_event(time() + 60, self::CRON_STEP);
        }
        Ask_First_Analytics_Notices::review_status();
    }

    /** One batch from the open administration screen. */
    public static function handle_ajax_step(): void
    {
        check_ajax_referer('ask_first_analytics_check');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        if (! empty($_POST['restart'])) {
            delete_option(self::RUN_OPTION);
        }
        wp_send_json_success(self::step(8.0));
    }

    /**
     * Checks pages until the time budget is used.
     *
     * @return array{done: bool, checked: int, total: int, result: string}
     */
    public static function step(float $seconds): array
    {
        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $run = get_option(self::RUN_OPTION, []);
        $started = microtime(true);

        if (! is_array($run) || empty($run['queue']) || ($run['context'] ?? '') !== self::context($settings) || ! empty($run['finished'])) {
            $run = ['context' => self::context($settings), 'queue' => self::targets($settings), 'pages' => [],
                'started_at' => time(), 'finished' => false, 'lock' => 0];
        } elseif ((int) ($run['lock'] ?? 0) > time()) {
            return ['done' => false, 'checked' => count($run['pages']), 'total' => count($run['queue']), 'result' => ''];
        }

        $run['lock'] = time() + self::LOCK_SECONDS;
        update_option(self::RUN_OPTION, $run, false);

        while (count($run['pages']) < count($run['queue']) && microtime(true) - $started < $seconds) {
            $run['pages'][] = self::check_page($run['queue'][count($run['pages'])]);
        }

        wp_cache_delete(self::RUN_OPTION, 'options');
        // A change made while pages were loading deletes the run; do not resurrect it.
        if (! is_array(get_option(self::RUN_OPTION, null))) {
            return ['done' => false, 'checked' => 0, 'total' => count($run['queue']), 'result' => ''];
        }

        $done = count($run['pages']) >= count($run['queue']);
        $run['lock'] = 0;
        $run['finished'] = $done;
        $result = '';

        if ($done) {
            $result = self::finish($run, $settings);
        }
        $run['finished_at'] = $done ? time() : 0;
        update_option(self::RUN_OPTION, $run, false);

        return ['done' => $done, 'checked' => count($run['pages']), 'total' => count($run['queue']), 'result' => $result];
    }

    /** Runs a complete check now. @return array<string, mixed> */
    public static function run_now(): array
    {
        delete_option(self::RUN_OPTION);
        do {
            $progress = self::step(30.0);
        } while (empty($progress['done']));

        return self::last_run();
    }

    /** @return array<string, mixed> */
    public static function last_run(): array
    {
        $run = get_option(self::RUN_OPTION, []);

        return is_array($run) && ! empty($run['finished']) ? $run : [];
    }

    /** @param array{url: string, post_id: int, kind: string} $target @return array<string, mixed> */
    private static function check_page(array $target): array
    {
        $post_id = (int) $target['post_id'];
        // Read before the request, so an edit made meanwhile leaves the page unchecked.
        $fingerprint = $post_id > 0 ? Ask_First_Analytics_Healthcare::fingerprint($post_id) : '';
        $result = $target + ['status' => 'unavailable', 'http_code' => 0, 'message' => '', 'findings' => [],
            'trackers' => [], 'hosts' => [], 'ids' => [], 'signals' => [], 'evidence' => [], 'added_by' => [], 'afa_present' => false];

        $response = wp_safe_remote_get(add_query_arg('afa_page_check', (string) wp_rand(), $target['url']), [
            'timeout'     => 12,
            'redirection' => 3,
            'cookies'     => [],
            'headers'     => ['Cache-Control' => 'no-cache'],
            'user-agent'  => 'Ask First Analytics/' . ASK_FIRST_ANALYTICS_VERSION,
            'sslverify'   => apply_filters('https_local_ssl_verify', false),
        ]);

        if (is_wp_error($response)) {
            $result['message'] = sanitize_text_field($response->get_error_message());
            return $result;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $result['http_code'] = $code;

        if (404 === $code || 410 === $code) {
            $result['status'] = 'missing';
        } elseif ($code < 200 || $code >= 300) {
            $result['status'] = 'http_error';
        } elseif (! self::stayed_on_site($response)) {
            // Common for "/portal" addresses. The visitor leaves this site, so there is nothing here to inspect.
            $result['status'] = 'missing';
        } else {
            try {
                $inspection = Ask_First_Analytics_Signals::inspect_html((string) wp_remote_retrieve_body($response));
                $result = array_merge($result, $inspection, ['status' => 'checked']);
            } catch (Throwable $error) {
                $result['status'] = 'unreadable';
                $result['message'] = sanitize_text_field($error->getMessage());
            }
        }

        if ($post_id > 0 && ('checked' === $result['status'] || 'missing' === $result['status'])) {
            $previous = Ask_First_Analytics_Healthcare::rendered_check($post_id);
            $result['changed'] = ($previous['fingerprint'] ?? '') !== $fingerprint || ($previous['status'] ?? '') !== $result['status']
                || ($previous['findings'] ?? []) !== $result['findings'];
            update_post_meta($post_id, Ask_First_Analytics_Healthcare::RENDERED_META_KEY, [
                'fingerprint' => $fingerprint,
                'status'      => $result['status'],
                'checked_at'  => time(),
                'findings'    => $result['findings'],
            ]);
        }

        return $result;
    }

    private static function stayed_on_site(array $response): bool
    {
        $http = $response['http_response'] ?? null;
        $final = $http instanceof WP_HTTP_Requests_Response ? (string) $http->get_response_object()->url : '';

        return '' === $final || strtolower((string) wp_parse_url($final, PHP_URL_HOST)) === strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }

    /** @param array<string, mixed> $run */
    private static function finish(array $run, array $settings): string
    {
        $problems = [];
        $trackers = [];
        $unreachable = 0;
        $required = 0;

        foreach ($run['pages'] as $page) {
            foreach ((array) $page['trackers'] as $tracker) {
                $trackers[$tracker][] = $page['url'];
            }
            if ('candidate' === $page['kind'] || 'missing' === $page['status']) {
                continue;
            }
            ++$required;
            if ('checked' !== $page['status']) {
                ++$unreachable;
            }
        }

        foreach ($trackers as $tracker => $urls) {
            if (empty($settings['healthcare_mode']) && 'google' !== $tracker) {
                continue;
            }
            $problems[] = self::tracker_problem((string) $tracker, $urls, $run['pages']);
        }

        $status = self::status();
        $changes = ['generation' => self::GENERATION, 'problems' => $problems];

        if ([] !== $problems) {
            // A finding pauses collection at once.
            $changes += ['context' => $run['context'], 'result' => 'problem', 'checked_at' => time(), 'pending_since' => 0];
        } elseif ($unreachable > 0 || 0 === $required) {
            $changes['problems'] = [sprintf(
                /* translators: %d: Number of pages. */
                __('%d pages could not be opened by the automatic check. A login wall, firewall or hosting rule may be blocking your site from loading its own pages.', 'ask-first-analytics'),
                max(1, $unreachable)
            )];
            // One slow page must not undo a good result. The age limits still apply.
            if ('clear' !== $status['result'] || $status['context'] !== $run['context']) {
                $changes += ['context' => $run['context'], 'result' => 'incomplete', 'checked_at' => time()];
            } elseif (0 === (int) $status['pending_since']) {
                $changes['pending_since'] = time();
            }
        } else {
            $changes += ['context' => $run['context'], 'result' => 'clear', 'checked_at' => time(), 'pending_since' => 0];
        }

        self::update_status($changes);
        $now = self::status();

        // Pages cached while a check was due expire within a day, so they are replaced as well.
        if ($now['result'] !== $status['result'] || $now['context'] !== $status['context'] || (int) $status['pending_since'] > 0 || [] !== array_filter(array_column($run['pages'], 'changed'))) {
            self::purge_page_caches();
        }

        return $now['result'];
    }

    /** Says what was found, who added it where that is known, and where to remove it. */
    private static function tracker_problem(string $tracker, array $urls, array $pages): string
    {
        $evidence = '';
        $added_by = [];
        $checked = 0;
        foreach ($pages as $page) {
            $checked += 'checked' === $page['status'] ? 1 : 0;
            if (in_array($tracker, (array) $page['trackers'], true)) {
                $evidence = $evidence ?: (string) ($page['evidence'][$tracker] ?? '');
                $added_by = array_merge($added_by, (array) ($page['added_by'] ?? []));
            }
        }
        $parts = [sprintf(
            /* translators: 1: Tracking service, 2: Number of pages, 3: Example address. */
            __('%1$s code was found on %2$d checked pages, for example %3$s.', 'ask-first-analytics'),
            Ask_First_Analytics_Signals::tracker_label($tracker), count($urls), $urls[0]
        )];
        if ('' !== $evidence) {
            /* translators: %s: Start of the code that was found. */
            $parts[] = sprintf(__('The code starts with “%s”.', 'ask-first-analytics'), $evidence);
        }

        $steps = [
            'site_kit_analytics'   => __('Site Kit adds it. In Site Kit, open Settings, Connected Services, Analytics, Edit, and turn off “Place Google Analytics code”.', 'ask-first-analytics'),
            'site_kit_tag_manager' => __('Site Kit adds it. In Site Kit, open Settings, Connected Services, Tag Manager, Edit, and turn off “Let Site Kit place code on your site”.', 'ask-first-analytics'),
            'site_kit_ads'         => __('Site Kit adds it for Google Ads. In Site Kit, open Settings, Connected Services, Ads, and disconnect it.', 'ask-first-analytics'),
        ];
        $known = [];
        foreach (in_array($tracker, ['google', 'google_ads'], true) ? array_unique($added_by) : [] as $name) {
            /* translators: %s: Plugin name. */
            $known[] = $steps[$name] ?? sprintf(__('The %s plugin adds it. Turn off tracking in its settings, or deactivate it.', 'ask-first-analytics'), $name);
        }
        if ([] !== $known) {
            array_push($parts, ...$known);
        } elseif (count($urls) >= $checked && $checked > 2) {
            $parts[] = __('It is on every page, so look in your theme’s header and footer settings and in any plugin that adds code to all pages.', 'ask-first-analytics');
        } else {
            $parts[] = __('It is only on some pages, so look for a code or HTML block in the content of those pages. They are listed below.', 'ask-first-analytics');
        }
        $parts[] = __('Then clear your page cache and check again.', 'ask-first-analytics');

        return implode(' ', $parts);
    }

    /**
     * Findings present on every checked page come from the header, footer or a
     * site-wide widget. Reporting them once is enough.
     *
     * @return array<int, array{code: string, detail: string}>
     */
    public static function site_wide_findings(): array
    {
        $common = null;
        $count = 0;

        foreach (self::last_run()['pages'] ?? [] as $page) {
            if ('checked' !== $page['status']) {
                continue;
            }
            ++$count;
            $page_findings = [];
            foreach ((array) $page['findings'] as $finding) {
                $page_findings[Ask_First_Analytics_Signals::signature($finding)] = $finding;
            }
            $common = null === $common ? $page_findings : array_intersect_key($common, $page_findings);
        }

        return $count >= 3 ? array_values((array) $common) : [];
    }

    /** @return string[] Third-party addresses seen in delivered HTML. */
    public static function third_party_hosts(): array
    {
        $own = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $hosts = [];
        foreach (self::last_run()['pages'] ?? [] as $page) {
            foreach ((array) $page['hosts'] as $host) {
                if ($host !== $own) {
                    $hosts[$host] = true;
                }
            }
        }
        ksort($hosts);

        return array_keys($hosts);
    }

    /** @return array<int, array{url: string, post_id: int, kind: string}> */
    private static function targets(array $settings): array
    {
        $front = 'page' === get_option('show_on_front') ? absint(get_option('page_on_front')) : 0;
        $targets = [['url' => home_url('/'), 'post_id' => $front, 'kind' => 'home']];
        $privacy = absint(get_option('wp_page_for_privacy_policy'));

        if ($privacy > 0 && 'publish' === get_post_status($privacy)) {
            $targets[] = ['url' => (string) get_permalink($privacy), 'post_id' => $privacy, 'kind' => 'privacy'];
        }
        foreach (Ask_First_Analytics_Healthcare::reviewed_ids() as $post_id) {
            $targets[] = ['url' => (string) get_permalink($post_id), 'post_id' => $post_id, 'kind' => 'approved'];
        }
        foreach ((array) $settings['excluded_page_ids'] as $post_id) {
            if ('publish' === get_post_status($post_id)) {
                $targets[] = ['url' => (string) get_permalink($post_id), 'post_id' => (int) $post_id, 'kind' => 'excluded'];
            }
        }
        foreach ((array) $settings['excluded_path_prefixes'] as $path) {
            $targets[] = ['url' => home_url($path), 'post_id' => 0, 'kind' => 'excluded'];
        }
        // Pages first, then recent posts, so the owner's page list already shows what is on them.
        foreach (['page', array_values(array_diff(Ask_First_Analytics_Content_Inventory::public_post_types(), ['page']))] as $types) {
            if ([] === $types) {
                continue;
            }
            foreach (get_posts(['post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
                'posts_per_page' => self::MAX_CANDIDATES / 2, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true]) as $post_id) {
                $targets[] = ['url' => (string) get_permalink($post_id), 'post_id' => absint($post_id), 'kind' => 'candidate'];
            }
        }

        $home = wp_parse_url(home_url('/'));
        $unique = [];
        foreach ($targets as $target) {
            $url = esc_url_raw($target['url'], ['http', 'https']);
            $parts = wp_parse_url($url);
            if ('' === $url || ! is_array($parts) || strtolower((string) ($parts['host'] ?? '')) !== strtolower((string) ($home['host'] ?? ''))
                || ($parts['port'] ?? null) !== ($home['port'] ?? null)) {
                continue;
            }
            $unique[untrailingslashit($url)] ??= ['url' => $url] + $target;
        }

        return array_values($unique);
    }

    /** Cached HTML can carry an old decision, so common page caches are cleared when it changes. */
    public static function purge_page_caches(): void
    {
        foreach (['rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache', 'wpfc_clear_all_cache'] as $function) {
            if (function_exists($function)) {
                $function();
            }
        }
        foreach (['litespeed_purge_all', 'cache_enabler_clear_complete_cache', 'breeze_clear_all_cache', 'wphb_clear_page_cache'] as $hook) {
            do_action($hook);
        }
        /** Runs whenever stored pages may carry an outdated analytics decision. @since 1.4.0 */
        do_action('ask_first_analytics_purge_page_cache');
    }
}
