<?php
/**
 * Restricted public-page review and neutral analytics payload.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Decides whether one page is reviewed public content.
 *
 * An included page stays included when it is edited. The edit is flagged for the
 * owner. Only something that may never be measured, such as a form, a portal
 * embed or a password, stops the page. The automatic site check looks for these
 * in the delivered page and stores its result per page.
 */
final class Ask_First_Analytics_Healthcare
{
    public const META_KEY = '_ask_first_analytics_healthcare_review';
    public const RENDERED_META_KEY = '_ask_first_analytics_page_check';
    public const SERVICE_META_KEY = '_ask_first_analytics_service_page';
    public const CONFIRMED_OPTION = 'ask_first_analytics_confirmed_findings';
    public const REVIEW_REMINDER_AGE = 90 * 86400;

    /** Builder data that holds the visible page outside post_content. */
    private const BUILDER_META = ['_elementor_data', '_fl_builder_data', '_bricks_page_content_2', 'ct_builder_shortcodes',
        'ct_builder_json', '_oxygen_data', '_breakdance_data', '_themify_builder_settings_json', 'panels_data'];

    /** Findings that mark a visit as an inquiry or care workflow. */
    private const HOLD_REASONS = ['sensitive_post_meta', 'excluded_page_id', 'excluded_path', 'excluded_post_type',
        'sensitive_block', 'site_filter', 'healthcare_sensitive_context', 'healthcare_private_route',
        'healthcare_sensitive_template', 'healthcare_form_content', 'healthcare_form_block', 'healthcare_login_form',
        'healthcare_external_form_or_portal', 'healthcare_sensitive_title_or_path'];

    public static function register_hooks(): void
    {
        add_action('init', [self::class, 'register_meta']);
    }

    public static function register_meta(): void
    {
        foreach (Ask_First_Analytics_Content_Inventory::public_post_types() as $type) {
            foreach ([self::META_KEY, self::RENDERED_META_KEY] as $key) {
                register_post_meta($type, $key, [
                    'type'          => 'object',
                    'single'        => true,
                    'show_in_rest'  => false,
                    'auth_callback' => static fn (): bool => current_user_can('manage_options'),
                ]);
            }
        }
    }

    /**
     * Records a review.
     *
     * @param string[]|null $seen Signatures of the findings the reviewer was shown,
     *                            or null when nothing needed confirmation.
     */
    public static function approve_post(int $post_id, ?array $seen = null): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $settings['healthcare_mode'] = false;
        $confirmed = [];

        foreach (self::findings($post_id) as $finding) {
            $signature = Ask_First_Analytics_Signals::signature($finding);
            if (Ask_First_Analytics_Signals::BLOCK === Ask_First_Analytics_Signals::tier($finding['code'])
                || ! in_array($signature, $seen ?? [], true)) {
                return false;
            }
            $confirmed[] = $signature;
        }

        if (! self::is_public_content($post_id) || [] !== Ask_First_Analytics_Page_Policy::reasons_for_post($post_id, $settings)) {
            return false;
        }

        $fingerprint = self::fingerprint($post_id);

        if ('' === $fingerprint) {
            return false;
        }

        // A page that was off starts from a check of its present version.
        if (! self::is_approved($post_id) && (self::rendered_check($post_id)['fingerprint'] ?? '') !== $fingerprint) {
            delete_post_meta($post_id, self::RENDERED_META_KEY);
        }

        update_post_meta($post_id, self::META_KEY, [
            'fingerprint' => $fingerprint,
            'reviewer'    => get_current_user_id(),
            'reviewed_at' => gmdate('c'),
            'confirmed'   => $confirmed,
        ]);
        Ask_First_Analytics_Page_Policy::reset_cache();

        return self::is_approved($post_id);
    }

    public static function revoke_post(int $post_id): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        delete_post_meta($post_id, self::META_KEY);
        Ask_First_Analytics_Page_Policy::reset_cache();
    }

    /**
     * The review on file and what it means now: "unreviewed", "approved" (counts
     * visits) or "stale" (included before, stopped now). An approved page can
     * still need a look: see "content_changed" and "new_findings".
     *
     * @return array<string, mixed>
     */
    public static function review_for_post(int $post_id): array
    {
        $stored = get_post_meta($post_id, self::META_KEY, true);
        $stored = is_array($stored) ? $stored : [];
        $fingerprint = is_string($stored['fingerprint'] ?? null) ? $stored['fingerprint'] : '';
        $reviewer_value = $stored['reviewer'] ?? null;
        $reviewer = is_int($reviewer_value) || is_string($reviewer_value)
            ? filter_var($reviewer_value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $reviewed_at = is_string($stored['reviewed_at'] ?? null) ? $stored['reviewed_at'] : '';
        $date = 1 === preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $reviewed_at)
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $reviewed_at) : false;
        $valid_date = $date instanceof DateTimeImmutable && $date->format(DATE_ATOM) === $reviewed_at && $date->getTimestamp() <= time();
        // An unreviewed page needs no content hash.
        $current = '' === $fingerprint ? '' : self::fingerprint($post_id);
        $valid = false !== $reviewer && $valid_date && '' !== $fingerprint && '' !== $current;
        $confirmed = $valid ? array_values(array_filter((array) ($stored['confirmed'] ?? []), 'is_string')) : [];
        $new_findings = $valid ? self::unconfirmed($post_id, $confirmed) : [];
        $status = '' === $fingerprint ? 'unreviewed' : 'stale';

        if ($valid && self::is_public_content($post_id) && [] === array_filter($new_findings, [self::class, 'is_blocking'])) {
            $status = 'approved';
        }

        return [
            'status'              => $status,
            'content_changed'     => '' !== $fingerprint && ! hash_equals($fingerprint, $current),
            'new_findings'        => $new_findings,
            'fingerprint'         => $fingerprint,
            'current_fingerprint' => $current,
            'reviewer'            => false === $reviewer ? 0 : $reviewer,
            'reviewed_at'         => $reviewed_at,
            'confirmed'           => $confirmed,
        ];
    }

    /** Whether an included page keeps counting but has something new for the owner to look at. */
    public static function needs_look(array $review): bool
    {
        return 'approved' === $review['status'] && ($review['content_changed'] || [] !== $review['new_findings']);
    }

    /** @param array{code: string, detail: string} $finding */
    private static function is_blocking(array $finding): bool
    {
        return Ask_First_Analytics_Signals::BLOCK === Ask_First_Analytics_Signals::tier($finding['code']);
    }

    public static function is_approved(int $post_id): bool
    {
        return 'approved' === self::review_for_post($post_id)['status'];
    }

    /** IDs of every page with a review on file, current or not. @return int[] */
    public static function reviewed_ids(): array
    {
        return array_map('absint', get_posts([
            'post_type'      => Ask_First_Analytics_Content_Inventory::public_post_types(),
            'post_status'    => 'publish',
            'numberposts'    => -1,
            'fields'         => 'ids',
            'meta_key'       => self::META_KEY,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]));
    }

    /** Full evaluation for administration screens; never called for visitors. @return array<int, array<string, mixed>> */
    public static function approved_posts(): array
    {
        $approved = [];

        foreach (self::reviewed_ids() as $post_id) {
            $review = self::review_for_post($post_id);

            if ('approved' === $review['status']) {
                $approved[] = ['id' => $post_id, 'review' => $review, 'payload' => self::payload($post_id),
                    'service_page' => self::is_service_page($post_id)];
            }
        }

        return $approved;
    }

    /** @return array{page_title: string, page_location: string, page_referrer: string} */
    public static function payload(int $post_id): array
    {
        $post_id = absint($post_id);

        return [
            'page_title'    => 'Public page ' . $post_id,
            'page_location' => home_url('/analytics/page-' . $post_id . '/'),
            'page_referrer' => '',
        ];
    }

    /**
     * Whether a page describes care the practice provides. The owner's mark wins;
     * without one, the title and address decide. Blog posts and the home page
     * count as general information.
     */
    public static function is_service_page(int $post_id): bool
    {
        $mark = (string) get_post_meta($post_id, self::SERVICE_META_KEY, true);

        if ('' !== $mark) {
            return '1' === $mark;
        }

        $post = get_post($post_id);

        return $post && 'post' !== $post->post_type && $post_id !== absint(get_option('page_on_front'))
            && Ask_First_Analytics_Signals::names_a_service((string) $post->post_title, (string) wp_parse_url((string) get_permalink($post_id), PHP_URL_PATH));
    }

    /** @return string[] */
    public static function request_reasons(int $post_id, string $path): array
    {
        $review = self::review_for_post($post_id);
        $reasons = self::content_reasons($post_id, $review);

        if (is_user_logged_in()) {
            $reasons[] = 'healthcare_authenticated_context';
        }

        if (is_search()) {
            $reasons[] = 'healthcare_search_request';
        }

        if (! is_singular() && ! (is_front_page() && $post_id > 0 && $post_id === absint(get_option('page_on_front')))) {
            $reasons[] = 'healthcare_unreviewed_route';
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');

        if (str_contains($uri, '?') || str_contains($uri, '#') || 'GET' !== strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'))) {
            $reasons[] = 'healthcare_request_data';
        }

        $permalink = get_permalink($post_id);
        $approved_path = is_string($permalink) ? (string) wp_parse_url($permalink, PHP_URL_PATH) : '';

        if ('' === $approved_path || untrailingslashit(rawurldecode($approved_path)) !== untrailingslashit($path)) {
            $reasons[] = 'healthcare_unreviewed_route';
        }

        if ((bool) apply_filters('ask_first_analytics_sensitive_context', false, ['post_id' => $post_id])) {
            $reasons[] = 'healthcare_sensitive_context';
        }

        if ('approved' !== $review['status']) {
            $reasons[] = 'healthcare_page_review_required';
        } elseif ('checked' !== (self::rendered_check($post_id)['status'] ?? '')) {
            // After an edit the last check stands until the next one, which every edit requests.
            $reasons[] = 'healthcare_page_check_required';
        }

        return array_values(array_unique($reasons));
    }

    /** Whether these reasons describe a visit that should pause analytics for the browser session. */
    public static function should_hold(array $reasons): bool
    {
        return [] !== array_intersect($reasons, self::HOLD_REASONS);
    }

    /**
     * Outstanding content restrictions for one page.
     *
     * @param array<string, mixed>|null $review
     * @return string[]
     */
    public static function content_reasons(int $post_id, ?array $review = null): array
    {
        if (! self::is_public_content($post_id)) {
            return ['healthcare_non_public_content'];
        }

        $review ??= self::review_for_post($post_id);
        $reasons = [];

        foreach (self::unconfirmed($post_id, $review['confirmed']) as $finding) {
            // What the owner could accept is flagged on an included page, not enforced.
            if ('approved' === $review['status'] && ! self::is_blocking($finding)) {
                continue;
            }
            $reasons[] = 'healthcare_' . $finding['code'];
        }

        if ('exclude' === Ask_First_Analytics_Settings::get_stored_settings()['service_pages'] && self::is_service_page($post_id)) {
            $reasons[] = 'healthcare_service_page';
        }

        return array_values(array_unique($reasons));
    }

    private static function is_public_content(int $post_id): bool
    {
        $post = get_post($post_id);

        return $post && 'publish' === $post->post_status && empty($post->post_password)
            && in_array($post->post_type, Ask_First_Analytics_Content_Inventory::public_post_types(), true);
    }

    /** @param string[] $confirmed @return array<int, array{code: string, detail: string}> */
    private static function unconfirmed(int $post_id, array $confirmed): array
    {
        return array_values(array_filter(
            self::findings($post_id),
            static fn (array $finding): bool => self::is_blocking($finding)
                || ! in_array(Ask_First_Analytics_Signals::signature($finding), $confirmed, true)
        ));
    }

    /**
     * Everything found on a page, except what the owner confirmed for the whole site.
     *
     * @return array<int, array{code: string, detail: string}>
     */
    public static function findings(int $post_id): array
    {
        static $request = [];
        $post = get_post($post_id);

        if (! $post) {
            return [['code' => 'unresolved_content', 'detail' => '']];
        }

        $permalink = get_permalink($post_id);

        try {
            $content = self::page_content($post_id);
            $key = md5($post->post_title . '|' . $permalink . '|' . get_page_template_slug($post_id) . '|' . serialize($content));
            $request[$key] ??= Ask_First_Analytics_Signals::stored_findings(
                (string) $post->post_title,
                is_string($permalink) ? (string) wp_parse_url($permalink, PHP_URL_PATH) : '',
                (string) get_page_template_slug($post_id),
                implode("\n", $content)
            );
            $findings = $request[$key];
        } catch (Throwable) {
            $findings = [['code' => 'unresolved_content', 'detail' => '']];
        }

        // A reviewed page keeps the findings of its last check until the next one, so an edit cannot hide
        // a form. Other pages are not checked again right after an edit, so an old result is dropped.
        $rendered = self::rendered_check($post_id);
        if (($rendered['fingerprint'] ?? '') !== self::fingerprint($post_id) && '' === get_post_meta($post_id, self::META_KEY, true)) {
            $rendered = [];
        }
        $result = [];

        foreach (array_merge($findings, (array) ($rendered['findings'] ?? [])) as $finding) {
            if (! is_array($finding) || ! is_string($finding['code'] ?? null)) {
                continue;
            }
            $signature = Ask_First_Analytics_Signals::signature($finding);
            if (Ask_First_Analytics_Signals::CONFIRM === Ask_First_Analytics_Signals::tier($finding['code'])
                && isset(self::site_confirmations()[$signature])) {
                continue;
            }
            $result[$signature] = ['code' => $finding['code'], 'detail' => (string) ($finding['detail'] ?? '')];
        }

        return array_values($result);
    }

    /** Findings the owner confirmed once for every page, keyed by signature. @return array<string, array<string, mixed>> */
    public static function site_confirmations(): array
    {
        $stored = get_option(self::CONFIRMED_OPTION, []);

        return is_array($stored) ? $stored : [];
    }

    /** @return array<string, mixed> */
    public static function rendered_check(int $post_id): array
    {
        $stored = get_post_meta($post_id, self::RENDERED_META_KEY, true);

        return is_array($stored) ? $stored : [];
    }

    public static function fingerprint(int $post_id): string
    {
        $post = get_post($post_id);

        if (! $post) {
            return '';
        }

        try {
            $encoded = wp_json_encode([
                'content' => self::page_content($post_id),
                'post'    => [
                    'id'        => $post_id,
                    'title'     => (string) $post->post_title,
                    'slug'      => (string) $post->post_name,
                    'status'    => (string) $post->post_status,
                    'password'  => (string) $post->post_password,
                    'type'      => (string) $post->post_type,
                    'permalink' => get_permalink($post_id),
                    'template'  => (string) get_page_template_slug($post_id),
                ],
                // Integrations supply versions or hashes, never patient or visitor identifiers.
                'integration' => apply_filters('ask_first_analytics_review_context', [], $post_id),
            ]);

            return is_string($encoded) ? hash('sha256', $encoded) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** The page's own stored content, with synced blocks and builder data resolved. @return string[] */
    private static function page_content(int $post_id): array
    {
        $content = [];
        self::collect_content((string) get_post_field('post_content', $post_id), $content, [$post_id], 0);

        $meta = get_post_meta($post_id);
        $meta = is_array($meta) ? $meta : [];
        /**
         * Adds post-meta keys that hold visible page content for a page builder.
         *
         * @since 1.4.0
         */
        $keys = array_merge(self::BUILDER_META, array_filter((array) apply_filters('ask_first_analytics_builder_meta_keys', []), 'is_string'));

        foreach (array_keys($meta) as $key) {
            // Advanced Custom Fields pairs each value with a "_name" => "field_..." reference.
            if (str_starts_with((string) ($meta['_' . $key][0] ?? ''), 'field_')) {
                $keys[] = (string) $key;
            }
        }

        $keys = array_unique($keys);
        sort($keys);

        foreach ($keys as $key) {
            foreach ((array) ($meta[$key] ?? []) as $value) {
                $value = is_scalar($value) ? (string) $value : serialize($value);
                if ('' !== $value) {
                    $content[] = $value;
                }
            }
        }

        return $content;
    }

    /** @param string[] $content @param int[] $ancestors */
    private static function collect_content(string $markup, array &$content, array $ancestors, int $depth): void
    {
        if ($depth > 12) {
            throw new RuntimeException('Content reference depth exceeded.');
        }

        $content[] = $markup;
        self::collect_references(parse_blocks($markup), $content, $ancestors, $depth);
    }

    /** @param array<int, array<string, mixed>> $blocks @param string[] $content @param int[] $ancestors */
    private static function collect_references(array $blocks, array &$content, array $ancestors, int $depth): void
    {
        if ($depth > 24) {
            throw new RuntimeException('Content block depth exceeded.');
        }

        foreach ($blocks as $block) {
            if ('core/block' === ($block['blockName'] ?? '')) {
                $ref = absint($block['attrs']['ref'] ?? 0);

                if ($ref < 1 || in_array($ref, $ancestors, true) || ! get_post($ref)) {
                    throw new RuntimeException('Unresolved or cyclic synced block.');
                }

                self::collect_content((string) get_post_field('post_content', $ref), $content, array_merge($ancestors, [$ref]), $depth + 1);
            }

            self::collect_references((array) ($block['innerBlocks'] ?? []), $content, $ancestors, $depth + 1);
        }
    }
}
