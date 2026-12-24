<?php
/**
 * Ask First Analytics page policy.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Makes the server-side, consent-independent page classification decision.
 */
final class Ask_First_Analytics_Page_Policy
{
    /** @var array{allowed: bool, reasons: string[]}|null */
    private static ?array $cached_decision = null;

    /**
     * Returns the current request decision and internal reason codes.
     *
     * @return array{allowed: bool, reasons: string[]}
     */
    public static function current_decision(): array
    {
        if (null !== self::$cached_decision) {
            return self::$cached_decision;
        }

        // Before the main query runs nothing is known about the page. Answer "no" without remembering it.
        if (! did_action('wp')) {
            return ['allowed' => false, 'reasons' => ['too_early']];
        }

        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $reasons = [];
        $path = self::current_path();
        // Archives also have a queried object ID, but it belongs to a term or author.
        $post_id = is_singular() || is_front_page() || is_home() ? absint(get_queried_object_id()) : 0;
        $post_type = $post_id > 0 ? (string) get_post_type($post_id) : '';

        if (self::is_non_public_request()) {
            $reasons[] = 'non_public_request';
        }

        // Search words would travel in the page title, in every mode.
        if (is_search()) {
            $reasons[] = 'search_request';
        }

        if (empty($settings['enabled'])) {
            $reasons[] = 'master_switch_off';
        }

        if (! Ask_First_Analytics_Settings::is_valid_measurement_id((string) $settings['measurement_id'])) {
            $reasons[] = 'invalid_measurement_id';
        }

        if (! empty($settings['exclude_logged_in']) && is_user_logged_in()) {
            $reasons[] = 'logged_in_user';
        }

        if (! empty($settings['healthcare_mode'])) {
            $reasons = array_merge($reasons, Ask_First_Analytics_Healthcare::request_reasons($post_id, $path));

            foreach (Ask_First_Analytics_Site_Check::pause_codes($settings, Ask_First_Analytics_Owner_Check::is_check_request()) as $code) {
                $reasons[] = 'healthcare_' . $code;
            }
        }

        if ($post_id > 0 && in_array($post_id, $settings['excluded_page_ids'], true)) {
            $reasons[] = 'excluded_page_id';
        }

        if ($post_id > 0 && '1' === (string) get_post_meta($post_id, Ask_First_Analytics_Page_Meta::META_KEY, true)) {
            $reasons[] = 'sensitive_post_meta';
        }

        if ('' !== $post_type && in_array($post_type, $settings['excluded_post_types'], true)) {
            $reasons[] = 'excluded_post_type';
        }

        if (self::matches_excluded_path(array_merge([$path], self::post_paths($post_id)), $settings['excluded_path_prefixes'])) {
            $reasons[] = 'excluded_path';
        }

        if (
            $post_id > 0
            && [] !== $settings['sensitive_block_names']
            && self::post_contains_sensitive_block($post_id, $settings['sensitive_block_names'])
        ) {
            $reasons[] = 'sensitive_block';
        }

        $base_allowed = [] === $reasons;

        if ($base_allowed) {
            $context = [
                'path'      => $path,
                'post_id'   => $post_id,
                'post_type' => $post_type,
            ];

            /**
             * Adds site-specific denials. Returning true cannot override a
             * built-in denial because this filter runs only after all base
             * policy gates pass.
             *
             * @param bool                 $allowed True before extension rules.
             * @param array<string, mixed> $context Non-sensitive request context.
             */
            $extension_allowed = (bool) apply_filters(
                'ask_first_analytics_allowed',
                true,
                $context
            );

            if (! $extension_allowed) {
                $reasons[] = 'site_filter';
            }
        }

        self::$cached_decision = [
            'allowed' => $base_allowed && [] === $reasons,
            'reasons' => array_values(array_unique($reasons)),
        ];

        return self::$cached_decision;
    }

    /**
     * Clears request-local memoization for tests and controlled integrations.
     */
    public static function reset_cache(): void
    {
        self::$cached_decision = null;
    }

    /**
     * Returns content-level exclusion reasons for an arbitrary post.
     *
     * This intentionally omits request-only gates such as the master switch,
     * logged-in state, and error responses so the admin inventory can explain
     * durable content rules without mutating the main query.
     *
     * @param array<string, mixed>|null $settings Optional canonical settings.
     * @return string[]
     */
    public static function reasons_for_post(int $post_id, ?array $settings = null): array
    {
        $post_id = absint($post_id);

        if ($post_id < 1 || null === get_post($post_id)) {
            return [];
        }

        $settings ??= Ask_First_Analytics_Settings::get_stored_settings();
        $reasons = [];
        $post_type = (string) get_post_type($post_id);
        if (in_array($post_id, (array) $settings['excluded_page_ids'], true)) {
            $reasons[] = 'excluded_page_id';
        }

        if ('1' === (string) get_post_meta($post_id, Ask_First_Analytics_Page_Meta::META_KEY, true)) {
            $reasons[] = 'sensitive_post_meta';
        }

        if ('' !== $post_type && in_array($post_type, (array) $settings['excluded_post_types'], true)) {
            $reasons[] = 'excluded_post_type';
        }

        if (self::matches_excluded_path(self::post_paths($post_id), (array) $settings['excluded_path_prefixes'])) {
            $reasons[] = 'excluded_path';
        }

        if (
            [] !== (array) $settings['sensitive_block_names']
            && self::post_contains_sensitive_block($post_id, (array) $settings['sensitive_block_names'])
        ) {
            $reasons[] = 'sensitive_block';
        }

        if (! empty($settings['healthcare_mode'])) {
            $reasons = array_merge($reasons, Ask_First_Analytics_Healthcare::content_reasons($post_id));

            if (! Ask_First_Analytics_Healthcare::is_approved($post_id)) {
                $reasons[] = 'healthcare_page_review_required';
            }
        }

        return array_values(array_unique($reasons));
    }

    /**
     * Identifies request types that must never receive analytics.
     */
    private static function is_non_public_request(): bool
    {
        if (
            is_admin()
            || wp_doing_ajax()
            || is_feed()
            || is_preview()
            || is_404()
            || is_trackback()
            || is_robots()
            || is_favicon()
        ) {
            return true;
        }

        if (
            (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            || (function_exists('wp_is_json_request') && wp_is_json_request())
        ) {
            return true;
        }

        return false;
    }

    /**
     * Returns a normalized request path without query or fragment.
     */
    private static function current_path(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI'])
            ? wp_unslash((string) $_SERVER['REQUEST_URI'])
            : '/';

        // parse_url() reads "//contact" as a host, so collapse leading slashes first.
        return self::normalize_path((string) wp_parse_url('/' . ltrim($request_uri, '/'), PHP_URL_PATH));
    }

    private static function normalize_path(string $path): string
    {
        $path = (string) preg_replace('#/+#', '/', '/' . ltrim(rawurldecode($path), '/'));

        if (str_contains($path, "\0")) {
            return '/';
        }

        return '/' === $path ? '/' : untrailingslashit($path);
    }

    /** The queried page's own address, so an alternate URL cannot avoid a path rule. @return string[] */
    private static function post_paths(int $post_id): array
    {
        $permalink = $post_id > 0 ? get_permalink($post_id) : '';

        return is_string($permalink) && '' !== $permalink
            ? [self::normalize_path((string) wp_parse_url($permalink, PHP_URL_PATH))]
            : [];
    }

    /**
     * Matches whole path segments without regard to letter case. Rules work
     * with or without the folder WordPress is installed in.
     *
     * @param string[] $paths    Normalized paths.
     * @param string[] $prefixes Configured normalized paths.
     */
    private static function matches_excluded_path(array $paths, array $prefixes): bool
    {
        $lower = static fn (string $value): string => function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $base = $lower(rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/'));

        foreach ($paths as $path) {
            $path = $lower($path);
            $candidates = [$path];

            if ('' !== $base && str_starts_with($path . '/', $base . '/')) {
                $candidates[] = '/' . ltrim(substr($path, strlen($base)), '/');
            }

            foreach ($prefixes as $prefix) {
                $prefix = $lower($prefix);
                foreach ($candidates as $candidate) {
                    if ('/' === $prefix || $candidate === $prefix || str_starts_with($candidate, $prefix . '/')) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Detects configured block names through nested and synced blocks.
     *
     * @param string[] $sensitive_names
     */
    private static function post_contains_sensitive_block(int $post_id, array $sensitive_names): bool
    {
        $content = (string) get_post_field('post_content', $post_id);

        if ('' === $content) {
            return false;
        }

        try {
            $blocks = parse_blocks($content);

            return self::blocks_contain_sensitive_name(
                $blocks,
                array_fill_keys($sensitive_names, true),
                [$post_id => true],
                0
            );
        } catch (Throwable) {
            // A configured sensitive-block policy fails closed on parse errors.
            return true;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @param array<string, bool>              $sensitive_names
     * @param array<int, bool>                 $visited_posts
     */
    private static function blocks_contain_sensitive_name(
        array $blocks,
        array $sensitive_names,
        array $visited_posts,
        int $depth
    ): bool {
        if ($depth > 12) {
            return true;
        }

        foreach ($blocks as $block) {
            $name = isset($block['blockName']) ? (string) $block['blockName'] : '';

            if ('' !== $name && isset($sensitive_names[$name])) {
                return true;
            }

            $inner_blocks = isset($block['innerBlocks']) && is_array($block['innerBlocks'])
                ? $block['innerBlocks']
                : [];

            if (
                [] !== $inner_blocks
                && self::blocks_contain_sensitive_name(
                    $inner_blocks,
                    $sensitive_names,
                    $visited_posts,
                    $depth + 1
                )
            ) {
                return true;
            }

            if ('core/block' !== $name) {
                continue;
            }

            $reference_id = isset($block['attrs']['ref']) ? absint($block['attrs']['ref']) : 0;

            if ($reference_id < 1 || isset($visited_posts[$reference_id])) {
                continue;
            }

            $reference_content = (string) get_post_field('post_content', $reference_id);

            if ('' === $reference_content) {
                // A configured policy cannot verify an unresolved synced block.
                return true;
            }

            $visited_posts[$reference_id] = true;
            $reference_blocks = parse_blocks($reference_content);

            if (
                self::blocks_contain_sensitive_name(
                    $reference_blocks,
                    $sensitive_names,
                    $visited_posts,
                    $depth + 1
                )
            ) {
                return true;
            }
        }

        return false;
    }
}
