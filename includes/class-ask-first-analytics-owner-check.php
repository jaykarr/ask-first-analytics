<?php
/**
 * Browser check that a site owner can run without a developer.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Opens real pages in the owner's browser as a logged-out visitor, makes each
 * choice and lists which tracking addresses the browser contacted.
 *
 * It sees request addresses, not request bodies, and only on the pages it
 * opens. The developer test in docs/ covers more; this check never claims to.
 */
final class Ask_First_Analytics_Owner_Check
{
    private const PARAMETER = 'afa_check';
    private const TRANSIENT = 'ask_first_analytics_owner_check';
    private const LIFETIME = 900;
    /** Raise this when an earlier pass no longer says enough. */
    private const GENERATION = 1;

    private static bool $active = false;

    public static function register_hooks(): void
    {
        self::maybe_activate();
        add_action('wp_ajax_ask_first_analytics_owner_check_start', [self::class, 'handle_start']);
        add_action('wp_ajax_ask_first_analytics_owner_check_save', [self::class, 'handle_save']);
    }

    public static function is_check_request(): bool
    {
        return self::$active;
    }

    /** Turns a request that carries a valid token into an ordinary visitor request. */
    private static function maybe_activate(): void
    {
        $token = isset($_GET[self::PARAMETER]) && is_string($_GET[self::PARAMETER]) ? $_GET[self::PARAMETER] : '';
        $state = '' === $token ? false : get_transient(self::TRANSIENT);

        if (! is_array($state) || ! hash_equals((string) ($state['token'] ?? ''), hash('sha256', $token))) {
            return;
        }

        self::$active = true;
        unset($_GET[self::PARAMETER], $_REQUEST[self::PARAMETER]);
        // The plugin treats any query as request data, so the page must not see this one.
        $_SERVER['REQUEST_URI'] = remove_query_arg(self::PARAMETER, (string) ($_SERVER['REQUEST_URI'] ?? '/'));
        $_SERVER['QUERY_STRING'] = (string) wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);

        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        add_filter('determine_current_user', '__return_zero', PHP_INT_MAX);
        add_filter('show_admin_bar', '__return_false', PHP_INT_MAX);
        add_action('init', static function (): void { wp_set_current_user(0); }, 0);
        add_action('template_redirect', 'nocache_headers', 0);
        // Busy pages fill the browser's default request log before the check can read it.
        add_action('wp_head', static function (): void {
            wp_print_inline_script_tag('performance.setResourceTimingBufferSize(5000);');
        }, 0);
    }

    /** @param array<string, mixed> $settings */
    public static function passed(array $settings): bool
    {
        $record = (array) Ask_First_Analytics_Site_Check::status()['owner_check'];

        return ! empty($record['passed']) && self::GENERATION === (int) ($record['generation'] ?? 0)
            && ($record['context'] ?? '') === Ask_First_Analytics_Site_Check::context($settings);
    }

    /** @return array<string, mixed> */
    public static function record(): array
    {
        return (array) Ask_First_Analytics_Site_Check::status()['owner_check'];
    }

    public static function handle_start(): void
    {
        self::authorize();
        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $pages = self::choose_pages($settings);

        if (0 === $pages['included']) {
            wp_send_json_error(['message' => __('Include a page and let the page check finish first.', 'ask-first-analytics')]);
        }

        $token = wp_generate_password(40, false);
        set_transient(self::TRANSIENT, ['token' => hash('sha256', $token), 'post_id' => $pages['included']], self::LIFETIME);

        wp_send_json_success([
            'included' => add_query_arg(self::PARAMETER, $token, (string) get_permalink($pages['included'])),
            'excluded' => '' === $pages['excluded'] ? '' : add_query_arg(self::PARAMETER, $token, $pages['excluded']),
            'trackers' => Ask_First_Analytics_Signals::tracker_hosts(),
            'storageKey' => 'ask_first_analytics_check',
        ]);
    }

    public static function handle_save(): void
    {
        self::authorize();
        $state = get_transient(self::TRANSIENT);

        if (! is_array($state)) {
            wp_send_json_error(['message' => __('The check took too long. Run it again.', 'ask-first-analytics')]);
        }

        delete_transient(self::TRANSIENT);
        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $seen = json_decode(wp_unslash((string) ($_POST['observations'] ?? '')), true);
        $results = self::evaluate(is_array($seen) ? $seen : [], $settings, (int) $state['post_id']);
        $passed = ! in_array('fail', array_column($results, 'status'), true);

        Ask_First_Analytics_Site_Check::update_status(['owner_check' => [
            'passed'     => $passed,
            'context'    => Ask_First_Analytics_Site_Check::context($settings),
            'generation' => self::GENERATION,
            'checked_at' => time(),
            'user'       => get_current_user_id(),
            'post_id'    => (int) $state['post_id'],
            'results'    => $results,
        ]]);
        Ask_First_Analytics_Site_Check::purge_page_caches();

        wp_send_json_success(['passed' => $passed, 'results' => $results]);
    }

    /**
     * Turns browser observations into plain results.
     *
     * @param array<string, mixed> $seen
     * @return array<int, array{status: string, message: string}>
     */
    public static function evaluate(array $seen, array $settings, int $post_id): array
    {
        $healthcare = ! empty($settings['healthcare_mode']);
        $results = [];
        $add = static function (string $status, string $message) use (&$results): void {
            $results[] = ['status' => $status, 'message' => $message];
        };
        $trackers = static fn (string $step): array => array_values(array_filter((array) ($seen[$step]['trackers'] ?? []), 'is_string'));
        $names = static fn (array $ids): string => implode(', ', array_map([Ask_First_Analytics_Signals::class, 'tracker_label'], array_unique($ids)));

        if (empty($seen['before']['opened']) || empty($seen['before']['allowed'])) {
            $add('fail', empty($seen['before']['opened'])
                ? __('Your page could not be opened inside this screen. A security plugin or your host may block it.', 'ask-first-analytics')
                : __('Analytics is not allowed on the test page yet. Run the page check again, then retry.', 'ask-first-analytics'));
            return $results;
        }
        if (empty($seen['before']['running'])) {
            $add('fail', __('The banner did not start on your page. A speed or caching plugin may be delaying its script. In that plugin, exclude “ask-first-analytics” from delayed and combined JavaScript, clear the cache and run the check again.', 'ask-first-analytics'));
            return $results;
        }

        [] === $trackers('before')
            ? $add('pass', __('Before a choice: no known tracking service was contacted.', 'ask-first-analytics'))
            /* translators: %s: Names of tracking services. */
            : $add('fail', sprintf(__('Before a choice: your page contacted %s. Something else on your site loads it.', 'ask-first-analytics'), $names($trackers('before'))));

        $stopped = (string) ($seen['allowed']['stopped'] ?? '');
        $stop_reasons = [
            'form'        => __('After Allow: analytics stayed off because a form, booking tool or portal appeared on the test page after it loaded. Remove it from that page, or stop including the page.', 'ask-first-analytics'),
            'other_tag'   => __('After Allow: analytics stopped because another Google tag appeared on the test page after it loaded.', 'ask-first-analytics'),
            'other_event' => __('After Allow: analytics stopped because another script on the test page tried to send its own event to Google.', 'ask-first-analytics'),
            'address'     => __('After Allow: analytics stopped because a script changed the address of the test page.', 'ask-first-analytics'),
            'storage'     => __('After Allow: this browser could not save the choice. Allow site data for this website, or use another browser.', 'ask-first-analytics'),
        ];

        if ('' !== $stopped && 'not_loaded' !== $stopped) {
            $add('fail', $stop_reasons[$stopped] ?? __('After Allow: analytics stayed off on the test page. Run the page check again, then retry.', 'ask-first-analytics'));
        } elseif (empty($seen['allowed']['tag_loaded'])) {
            $add('fail', __('After Allow: Google Analytics did not load. If you use an ad blocker or privacy browser, turn it off for this check and run it again.', 'ask-first-analytics'));
        } else {
            $others = array_diff($trackers('allowed'), ['google']);
            $add([] === $others ? 'pass' : 'fail', [] === $others
                ? __('After Allow: Google Analytics loaded and no other known tracking service did.', 'ask-first-analytics')
                /* translators: %s: Names of tracking services. */
                : sprintf(__('After Allow: %s was also contacted. In Google Analytics, turn off Google signals and advertising features, or remove the other tracker.', 'ask-first-analytics'), $names($others)));
        }

        $hits = array_values(array_filter((array) ($seen['allowed']['hits'] ?? []), 'is_array'));
        $payload = Ask_First_Analytics_Healthcare::payload($post_id);

        if ([] === $hits) {
            // Some ad blockers swap Google's script for an empty one, which loads and counts nothing.
            if ('' === $stopped && ! empty($seen['allowed']['tag_loaded'])) {
                $add('fail', __('After Allow: Google Analytics loaded, but no visit was seen. An ad blocker can cause this. Turn it off for this site, or run the check in another browser.', 'ask-first-analytics'));
            }
        } else {
            $wrong_id = false;
            $wrong_page = false;
            $extra = [];
            foreach ($hits as $hit) {
                $wrong_id = $wrong_id || ($hit['tid'] ?? '') !== $settings['measurement_id'];
                $wrong_page = $wrong_page || ($healthcare && (($hit['dl'] ?? '') !== $payload['page_location']
                    || ($hit['dt'] ?? '') !== $payload['page_title'] || '' !== (string) ($hit['dr'] ?? '')));
                $event = (string) ($hit['en'] ?? '');
                if ('' !== $event && ! in_array($event, ['page_view', 'user_engagement', 'session_start', 'first_visit'], true)) {
                    $extra[] = sanitize_key($event);
                }
            }
            if ($wrong_id) {
                $add('fail', __('A visit was sent to a different Google Analytics ID than the one you entered.', 'ask-first-analytics'));
            }
            if ($healthcare) {
                $add($wrong_page ? 'fail' : 'pass', $wrong_page
                    ? __('The address sent to Google included the real page name or address.', 'ask-first-analytics')
                    /* translators: %s: Neutral page name. */
                    : sprintf(__('Google received the neutral name “%s”, not the real page title or address.', 'ask-first-analytics'), $payload['page_title']));
            }
            if ([] !== $extra) {
                /* translators: %s: Google Analytics event names. */
                $add($healthcare ? 'fail' : 'note', sprintf(__('Google also recorded: %s. Turn off Enhanced measurement in your Google Analytics web stream.', 'ask-first-analytics'), implode(', ', array_unique($extra))));
            }
        }

        if (empty($seen['excluded'])) {
            $add('note', __('No kept-off page was available to test, such as a contact page.', 'ask-first-analytics'));
        } elseif (empty($seen['excluded']['opened'])) {
            $add('note', __('The kept-off test page could not be opened.', 'ask-first-analytics'));
        } else {
            $add(in_array('google', $trackers('excluded'), true) ? 'fail' : 'pass', in_array('google', $trackers('excluded'), true)
                ? __('Google was contacted on a page that should stay off.', 'ask-first-analytics')
                : __('On a kept-off page: Google was not contacted, even after Allow.', 'ask-first-analytics'));
            $others = array_diff($trackers('excluded'), ['google']);
            if ($healthcare && [] !== $others) {
                /* translators: %s: Names of tracking services. */
                $add('fail', sprintf(__('On a kept-off page: your site contacted %s. Something else on your site loads it.', 'ask-first-analytics'), $names($others)));
            }
            if ($healthcare && ! empty($seen['held']['opened'])) {
                $add(in_array('google', $trackers('held'), true) ? 'fail' : 'pass', in_array('google', $trackers('held'), true)
                    ? __('Analytics started again right after a kept-off page.', 'ask-first-analytics')
                    : __('After a kept-off page: analytics stayed off on the next page.', 'ask-first-analytics'));
            }
        }

        $withdrawn = 'denied' === ($seen['withdrawn']['state'] ?? '') && ! in_array('google', $trackers('withdrawn'), true)
            && empty($seen['withdrawn']['cookies']);
        $add($withdrawn ? 'pass' : 'fail', $withdrawn
            ? __('After turning analytics off: Google was not contacted and its cookies were gone.', 'ask-first-analytics')
            : __('After turning analytics off, Google was still contacted or its cookies remained.', 'ask-first-analytics'));

        return $results;
    }

    /** @return array{included: int, excluded: string} */
    private static function choose_pages(array $settings): array
    {
        $included = 0;
        $excluded = '';
        $pages = Ask_First_Analytics_Site_Check::last_run()['pages'] ?? [];

        foreach ($pages as $page) {
            $post_id = (int) $page['post_id'];
            if ('checked' !== $page['status']) {
                continue;
            }
            $reasons = $post_id > 0 ? Ask_First_Analytics_Page_Policy::reasons_for_post($post_id) : [];
            if (0 === $included && $post_id > 0 && [] === $reasons) {
                $included = $post_id;
            } elseif ('' === $excluded && (('excluded' === $page['kind'] && 0 === $post_id)
                || Ask_First_Analytics_Healthcare::should_hold($reasons))) {
                $excluded = $page['url'];
            }
        }

        return ['included' => $included, 'excluded' => $excluded];
    }

    private static function authorize(): void
    {
        check_ajax_referer('ask_first_analytics_check');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
    }
}
