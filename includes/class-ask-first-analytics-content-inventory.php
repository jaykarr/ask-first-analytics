<?php
/**
 * The owner's page list, sorted by decision.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Lists public pages with a plain reason for each decision, and saves decisions.
 */
final class Ask_First_Analytics_Content_Inventory
{
    private const LIMIT = 500;
    private const OPERATIONS = ['approve', 'revoke', 'exclude', 'include', 'service', 'not_service'];

    public static function register_hooks(): void
    {
        add_action('admin_post_ask_first_analytics_bulk_content', [self::class, 'handle_bulk_action']);
        add_action('admin_post_ask_first_analytics_confirm_site_wide', [self::class, 'handle_site_wide']);
        add_action('admin_post_ask_first_analytics_page_key', [self::class, 'handle_page_key']);
    }

    /**
     * Returns public, editable content types.
     *
     * @return string[]
     */
    public static function public_post_types(): array
    {
        $types = get_post_types(['public' => true, 'show_ui' => true], 'names');
        unset($types['attachment']);

        return array_values($types);
    }

    /**
     * @param array{s?: string, type?: string} $request
     * @return array{groups: array<string, array<int, array<string, mixed>>>, capped: bool, site_wide: array<int, array{code: string, detail: string}>}
     */
    public static function query(array $request = []): array
    {
        $types = self::public_post_types();
        $type = sanitize_key((string) ($request['type'] ?? ''));
        $search = trim(sanitize_text_field((string) ($request['s'] ?? '')));
        // Names copied from a Google Analytics report lead straight to the page.
        $by_name = 1 === preg_match('/^public page (\d+)$/i', $search, $matches);
        $query = new WP_Query(($by_name ? ['p' => absint($matches[1])] : ['s' => $search]) + [
            'post_type'           => in_array($type, $types, true) ? [$type] : $types,
            'post_status'         => 'publish',
            'posts_per_page'      => self::LIMIT,
            'orderby'             => 'title',
            'order'               => 'ASC',
            'ignore_sticky_posts' => true,
        ]);
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $site_wide = $settings['healthcare_mode'] ? self::unconfirmed_site_wide() : [];
        $groups = ['changed' => [], 'ready' => [], 'look' => [], 'included' => [], 'off' => []];

        foreach ($query->posts as $post) {
            if ($post instanceof WP_Post) {
                $item = self::item($post, $settings, $site_wide);
                $groups[$item['group']][] = $item;
            }
        }

        return ['groups' => $groups, 'capped' => (int) $query->found_posts > self::LIMIT, 'site_wide' => $site_wide];
    }

    /** @return array<int, array{code: string, detail: string}> */
    private static function unconfirmed_site_wide(): array
    {
        $confirmed = Ask_First_Analytics_Healthcare::site_confirmations();

        return array_values(array_filter(
            Ask_First_Analytics_Site_Check::site_wide_findings(),
            static fn (array $finding): bool => ! isset($confirmed[Ask_First_Analytics_Signals::signature($finding)])
        ));
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<int, array{code: string, detail: string}> $site_wide
     * @return array<string, mixed>
     */
    public static function item(WP_Post $post, array $settings, array $site_wide = []): array
    {
        $permalink = get_permalink($post);
        $rules = Ask_First_Analytics_Page_Policy::reasons_for_post($post->ID, ['healthcare_mode' => false] + $settings);
        $reasons = array_map([self::class, 'rule_label'], $rules);
        $seen = [];
        $group = [] === $rules ? 'included' : 'off';
        $review = ['status' => 'unreviewed', 'reviewed_at' => ''];

        if (! empty($settings['healthcare_mode'])) {
            $review = Ask_First_Analytics_Healthcare::review_for_post($post->ID);
            $site_wide_keys = array_map([Ask_First_Analytics_Signals::class, 'signature'], $site_wide);
            $blocked = [] !== $rules || '' !== $post->post_password;
            $look = false;
            $flagged = Ask_First_Analytics_Healthcare::needs_look($review);

            if ($flagged && $review['content_changed']) {
                $reasons[] = __('The page was edited.', 'ask-first-analytics');
            }
            if ('' !== $post->post_password) {
                $reasons[] = __('The page is password protected.', 'ask-first-analytics');
            }
            foreach (Ask_First_Analytics_Healthcare::findings($post->ID) as $finding) {
                $signature = Ask_First_Analytics_Signals::signature($finding);
                $can_confirm = Ask_First_Analytics_Signals::CONFIRM === Ask_First_Analytics_Signals::tier($finding['code']);
                $already = in_array($signature, (array) ($review['confirmed'] ?? []), true);
                if ($can_confirm) {
                    $seen[] = $signature;
                }
                $blocked = $blocked || ! $can_confirm;
                // Something on every page is explained once above the list, not on every row.
                if (! in_array($signature, $site_wide_keys, true)) {
                    $look = $look || ($can_confirm && ! $already);
                    $reasons[] = Ask_First_Analytics_Signals::label($finding);
                }
            }
            if ('exclude' === $settings['service_pages'] && Ask_First_Analytics_Healthcare::is_service_page($post->ID)) {
                $blocked = true;
                $reasons[] = __('This is a service or condition page, and you leave those out.', 'ask-first-analytics');
            }

            $group = match (true) {
                $blocked                         => 'off',
                $flagged                         => 'changed',
                'approved' === $review['status'] => 'included',
                $look                            => 'look',
                default                          => 'ready',
            };
        }

        return [
            'id'           => $post->ID,
            'title'        => get_the_title($post) ?: __('(no title)', 'ask-first-analytics'),
            'type'         => get_post_type_object($post->post_type)?->labels->singular_name ?? $post->post_type,
            'url'          => is_string($permalink) ? $permalink : '',
            'group'        => $group,
            'reasons'      => array_values(array_unique($reasons)),
            'reported_as'  => ! empty($settings['healthcare_mode']) && in_array($group, ['included', 'changed'], true) ? Ask_First_Analytics_Healthcare::payload($post->ID)['page_title'] : '',
            'seen'         => $seen,
            'reviewed_at'  => (string) $review['reviewed_at'],
            'owner_excluded' => in_array($post->ID, (array) $settings['excluded_page_ids'], true),
            'service_page' => Ask_First_Analytics_Healthcare::is_service_page($post->ID),
        ];
    }

    private static function rule_label(string $reason): string
    {
        return match ($reason) {
            'excluded_page_id'    => __('You chose to keep this page off.', 'ask-first-analytics'),
            'sensitive_post_meta' => __('Marked sensitive in the page editor.', 'ask-first-analytics'),
            'excluded_post_type'  => __('This content type is kept off in Advanced.', 'ask-first-analytics'),
            'excluded_path'       => __('The address matches a kept-off path in Advanced.', 'ask-first-analytics'),
            'sensitive_block'     => __('Contains a block that is kept off in Advanced.', 'ask-first-analytics'),
            default               => __('A site rule keeps this page off.', 'ask-first-analytics'),
        };
    }

    public static function handle_bulk_action(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to choose analytics pages.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_bulk_content');
        $operation = sanitize_key(wp_unslash((string) ($_POST['bulk_operation'] ?? '')));
        $ids = is_array($_POST['content_ids'] ?? null) ? array_map('absint', wp_unslash($_POST['content_ids'])) : [];
        $seen = is_array($_POST['seen'] ?? null) ? wp_unslash($_POST['seen']) : [];

        set_transient('afa_bulk_feedback_' . get_current_user_id(), self::apply_bulk_action($operation, $ids, $seen), 300);
        self::redirect_back();
    }

    /** Confirms something that appears on every page, such as a portal link in the menu. */
    public static function handle_site_wide(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to choose analytics pages.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_confirm_site_wide');
        $shown = array_map('strval', array_filter((array) wp_unslash($_POST['findings'] ?? []), 'is_scalar'));
        $confirmed = Ask_First_Analytics_Healthcare::site_confirmations();

        foreach (self::unconfirmed_site_wide() as $finding) {
            $signature = Ask_First_Analytics_Signals::signature($finding);
            if (in_array($signature, $shown, true) && Ask_First_Analytics_Signals::CONFIRM === Ask_First_Analytics_Signals::tier($finding['code'])) {
                $confirmed[$signature] = $finding + ['user' => get_current_user_id(), 'at' => gmdate('c')];
            }
        }

        update_option(Ask_First_Analytics_Healthcare::CONFIRMED_OPTION, $confirmed, true);
        Ask_First_Analytics_Site_Check::purge_page_caches();
        self::redirect_back();
    }

    /** Downloads the owner's private key from neutral names in Google Analytics to real pages. */
    public static function handle_page_key(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to choose analytics pages.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_page_key');
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="analytics-page-names.csv"');
        $output = fopen('php://output', 'w');
        foreach (self::page_key() as $row) {
            fputcsv($output, $row, ',', '"', '');
        }
        exit;
    }

    /** @return array<int, string[]> */
    public static function page_key(): array
    {
        $rows = [[__('Name in Google Analytics', 'ask-first-analytics'), __('Page', 'ask-first-analytics'), __('Address', 'ask-first-analytics'), __('Included now', 'ask-first-analytics')]];
        $reviewed = array_flip(Ask_First_Analytics_Healthcare::reviewed_ids());
        $posts = get_posts(['post_type' => self::public_post_types(), 'post_status' => 'publish', 'numberposts' => -1,
            'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC']);
        // Every page is listed, because one that is off now may still appear in older reports.
        foreach ($posts as $post_id) {
            $title = (string) get_post_field('post_title', $post_id, 'raw');
            $rows[] = [
                Ask_First_Analytics_Healthcare::payload($post_id)['page_title'],
                // Spreadsheets run cells that start with these characters.
                1 === preg_match('/^[=+\-@\t\r]/', $title) ? "'" . $title : $title,
                (string) get_permalink($post_id),
                isset($reviewed[$post_id]) && Ask_First_Analytics_Healthcare::is_approved($post_id) ? __('Yes', 'ask-first-analytics') : __('No', 'ask-first-analytics'),
            ];
        }

        return $rows;
    }

    private static function redirect_back(): void
    {
        $setup = 'setup' === sanitize_key(wp_unslash((string) ($_POST['return_to'] ?? '')));
        wp_safe_redirect($setup ? Ask_First_Analytics_Admin_Page::url('setup', ['step' => 'pages']) : Ask_First_Analytics_Admin_Page::url('pages'));
        exit;
    }

    /**
     * Applies one decision and reports what actually happened.
     *
     * @param int[] $ids
     * @param array<int|string, mixed> $seen Page ID => space-separated finding signatures shown to the owner.
     * @return array{operation: string, selected: int, succeeded: int, failed: int, failed_ids: int[], errors: string[]}
     */
    public static function apply_bulk_action(string $operation, array $ids, array $seen = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $result = ['operation' => $operation, 'selected' => count($ids), 'succeeded' => 0, 'failed' => 0, 'failed_ids' => [], 'errors' => []];
        $refusal = match (true) {
            ! current_user_can('manage_options')             => __('You do not have permission to choose analytics pages.', 'ask-first-analytics'),
            [] === $ids                                      => __('Select at least one page first.', 'ask-first-analytics'),
            count($ids) > self::LIMIT                        => __('Select no more than 500 pages at once. Nothing was changed.', 'ask-first-analytics'),
            ! in_array($operation, self::OPERATIONS, true)   => __('That action is not available. Nothing was changed.', 'ask-first-analytics'),
            default                                          => '',
        };

        if ('' !== $refusal) {
            return ['failed' => count($ids), 'errors' => [$refusal]] + $result;
        }

        $types = self::public_post_types();
        $valid = array_values(array_filter($ids, static fn (int $id): bool => in_array(get_post_type($id), $types, true)));

        if ([] !== $valid && in_array($operation, ['exclude', 'include'], true)) {
            $settings = Ask_First_Analytics_Settings::get_stored_settings();
            $settings['excluded_page_ids'] = 'exclude' === $operation
                ? array_values(array_unique(array_merge($settings['excluded_page_ids'], $valid)))
                : array_values(array_diff($settings['excluded_page_ids'], $valid));
            sort($settings['excluded_page_ids'], SORT_NUMERIC);
            update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
        }

        $excluded = Ask_First_Analytics_Settings::get_stored_settings()['excluded_page_ids'];
        $needs_check = false;

        foreach ($ids as $post_id) {
            $error = '';
            if (! in_array($post_id, $valid, true)) {
                $error = __('This page no longer exists.', 'ask-first-analytics');
            } elseif ('approve' === $operation) {
                $shown = is_string($seen[$post_id] ?? null) ? explode(' ', $seen[$post_id]) : [];
                if (Ask_First_Analytics_Healthcare::approve_post($post_id, $shown)) {
                    $check = Ask_First_Analytics_Healthcare::rendered_check($post_id);
                    $needs_check = $needs_check || ($check['fingerprint'] ?? '') !== Ask_First_Analytics_Healthcare::fingerprint($post_id);
                } else {
                    $error = self::approval_error($post_id, $shown);
                }
            } elseif ('revoke' === $operation) {
                Ask_First_Analytics_Healthcare::revoke_post($post_id);
                $error = empty(get_post_meta($post_id, Ask_First_Analytics_Healthcare::META_KEY, true)) ? '' : __('The change could not be saved. Try again.', 'ask-first-analytics');
            } elseif ('service' === $operation) {
                update_post_meta($post_id, Ask_First_Analytics_Healthcare::SERVICE_META_KEY, '1');
            } elseif ('not_service' === $operation) {
                update_post_meta($post_id, Ask_First_Analytics_Healthcare::SERVICE_META_KEY, '0');
            } elseif (('exclude' === $operation) !== in_array($post_id, $excluded, true)) {
                $error = __('The change could not be saved. Try again.', 'ask-first-analytics');
            }

            if ('' === $error) {
                ++$result['succeeded'];
                continue;
            }
            ++$result['failed'];
            $result['failed_ids'][] = $post_id;
            if (count($result['errors']) < 25) {
                /* translators: 1: Page title, 2: Reason. */
                $result['errors'][] = sprintf(__('%1$s: %2$s', 'ask-first-analytics'), get_the_title($post_id) ?: '#' . $post_id, $error);
            }
        }

        if ($result['failed'] > 25) {
            $result['errors'][] = __('Only the first 25 problems are listed.', 'ask-first-analytics');
        }
        if ($needs_check) {
            Ask_First_Analytics_Site_Check::request_recheck();
        }
        if ($result['succeeded'] > 0) {
            Ask_First_Analytics_Page_Policy::reset_cache();
            Ask_First_Analytics_Site_Check::purge_page_caches();
        }

        return $result;
    }

    /** @param string[] $shown */
    private static function approval_error(int $post_id, array $shown): string
    {
        $post = get_post($post_id);
        $labels = [];
        $unseen = false;

        if ($post instanceof WP_Post) {
            $settings = Ask_First_Analytics_Settings::get_stored_settings();
            foreach (Ask_First_Analytics_Page_Policy::reasons_for_post($post_id, ['healthcare_mode' => false] + $settings) as $reason) {
                $labels[] = self::rule_label($reason);
            }
        }
        foreach (Ask_First_Analytics_Healthcare::findings($post_id) as $finding) {
            $block = Ask_First_Analytics_Signals::BLOCK === Ask_First_Analytics_Signals::tier($finding['code']);
            if ($block) {
                $labels[] = Ask_First_Analytics_Signals::label($finding);
            }
            $unseen = $unseen || (! $block && ! in_array(Ask_First_Analytics_Signals::signature($finding), $shown, true));
        }
        if ([] === $labels && $unseen) {
            $labels[] = __('Something new was found on this page since you opened the list. Look at it again.', 'ask-first-analytics');
        }

        return [] === $labels
            ? __('Only published pages without a password can be included.', 'ask-first-analytics')
            : implode(' ', array_unique($labels));
    }

    /** @return array<string, mixed> */
    public static function consume_feedback(): array
    {
        $key = 'afa_bulk_feedback_' . get_current_user_id();
        $feedback = get_transient($key);
        delete_transient($key);

        return is_array($feedback) ? $feedback : [];
    }
}
