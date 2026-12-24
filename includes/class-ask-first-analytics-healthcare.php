<?php
/**
 * Restricted public-page review and neutral analytics payload.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

final class Ask_First_Analytics_Healthcare
{
    public const META_KEY = '_ask_first_analytics_healthcare_review';

    public static function register_hooks(): void
    {
        add_action('init', [self::class, 'register_meta']);
    }

    public static function register_meta(): void
    {
        foreach (Ask_First_Analytics_Content_Inventory::public_post_types() as $type) {
            register_post_meta($type, self::META_KEY, [
                'type'          => 'object',
                'single'        => true,
                'show_in_rest'  => false,
                'auth_callback'=> static fn (): bool => current_user_can('manage_options'),
            ]);
        }
    }

    public static function approve_post(int $post_id): bool
    {
        if (! current_user_can('manage_options') || [] !== self::content_reasons($post_id)) {
            return false;
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $settings['healthcare_mode'] = false;

        if ([] !== Ask_First_Analytics_Page_Policy::reasons_for_post($post_id, $settings)) {
            return false;
        }

        $fingerprint = self::fingerprint($post_id);

        if ('' === $fingerprint) {
            return false;
        }

        update_post_meta($post_id, self::META_KEY, [
            'fingerprint' => $fingerprint,
            'reviewer'    => get_current_user_id(),
            'reviewed_at' => gmdate('c'),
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

    /** @return array<string, mixed> */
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
        $current = self::fingerprint($post_id);
        $status = '' === $fingerprint ? 'unreviewed' : 'stale';

        if (false !== $reviewer && $valid_date && '' !== $fingerprint && '' !== $current
            && hash_equals($fingerprint, $current) && [] === self::content_reasons($post_id)) {
            $status = 'approved';
        }

        return [
            'status'              => $status,
            'fingerprint'         => $fingerprint,
            'current_fingerprint' => $current,
            'reviewer'            => false === $reviewer ? 0 : $reviewer,
            'reviewed_at'         => $reviewed_at,
        ];
    }

    public static function is_approved(int $post_id): bool
    {
        return 'approved' === self::review_for_post($post_id)['status'];
    }

    /** @return array<int, array<string, mixed>> */
    public static function approved_posts(): array
    {
        $posts = get_posts([
            'post_type'      => Ask_First_Analytics_Content_Inventory::public_post_types(),
            'post_status'    => 'publish',
            'numberposts'    => -1,
            'meta_key'       => self::META_KEY,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]);
        $approved = [];

        foreach ($posts as $post) {
            $review = self::review_for_post((int) $post->ID);

            if ('approved' === $review['status']) {
                $approved[] = ['id' => (int) $post->ID, 'review' => $review, 'payload' => self::payload((int) $post->ID)];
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

    /** @return string[] */
    public static function request_reasons(int $post_id, string $path): array
    {
        $reasons = self::content_reasons($post_id);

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

        if (! self::is_approved($post_id)) {
            $reasons[] = 'healthcare_page_review_required';
        }

        return array_values(array_unique($reasons));
    }

    /** @return string[] */
    public static function content_reasons(int $post_id): array
    {
        $post = get_post($post_id);

        if (! $post || 'publish' !== $post->post_status || ! empty($post->post_password) || ! in_array($post->post_type, Ask_First_Analytics_Content_Inventory::public_post_types(), true)) {
            return ['healthcare_non_public_content'];
        }

        $permalink = get_permalink($post_id);
        $path = is_string($permalink) ? (string) wp_parse_url($permalink, PHP_URL_PATH) : '';
        $reasons = [];

        try {
            $context = self::content_context($post_id);
            $codes = Ask_First_Analytics_Content_Inventory::suggestion_codes(
                (string) $post->post_title,
                $path,
                (string) get_page_template_slug($post_id),
                implode("\n", $context['content'])
            );

            foreach ($codes as $code) {
                $reasons[] = 'healthcare_' . $code;
            }
        } catch (Throwable) {
            $reasons[] = 'healthcare_unresolved_content';
        }

        return array_values(array_unique($reasons));
    }

    public static function fingerprint(int $post_id): string
    {
        $post = get_post($post_id);

        if (! $post) {
            return '';
        }

        try {
            $context = self::content_context($post_id);
            $context['post'] = [
                'id'        => $post_id,
                'title'     => (string) $post->post_title,
                'slug'      => (string) $post->post_name,
                'status'    => (string) $post->post_status,
                'password'  => (string) $post->post_password,
                'type'      => (string) $post->post_type,
                'permalink' => get_permalink($post_id),
                'template'  => get_page_template_slug($post_id),
            ];
            // Integrations supply versions or hashes, never patient or visitor identifiers.
            $context['integration'] = apply_filters('ask_first_analytics_review_context', [], $post_id);

            $encoded = wp_json_encode($context);

            return is_string($encoded) ? hash('sha256', $encoded) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array<string, mixed> */
    private static function content_context(int $post_id): array
    {
        $content = [];
        self::collect_content((string) get_post_field('post_content', $post_id), $content, [$post_id], 0);
        $templates = [];

        if (function_exists('get_block_templates')) {
            foreach (['wp_template', 'wp_template_part'] as $type) {
                foreach (get_block_templates([], $type) as $template) {
                    $templates[(string) $template->id] = (string) $template->content;
                }
            }
        }

        ksort($templates);
        $files = [];
        $selected_file_names = ['header.php', 'footer.php', 'sidebar.php'];
        $post = get_post($post_id);
        $template_slug = (string) get_page_template_slug($post_id);
        $template_names = [];

        if ('' !== $template_slug && 'default' !== $template_slug) {
            $selected_file_names[] = $template_slug;
            $template_names[] = preg_replace('/\.(?:php|html)$/', '', $template_slug);
        }

        if ($post_id === absint(get_option('page_on_front'))) {
            $template_names[] = 'front-page';
        }

        $hierarchy = 'page' === $post->post_type
            ? ['page-' . $post->post_name, 'page-' . $post_id, 'page', 'singular', 'index']
            : ['single-' . $post->post_type . '-' . $post->post_name, 'single-' . $post->post_type, 'single', 'singular', 'index'];
        $template_names = array_merge($template_names, $hierarchy);

        if (function_exists('wp_get_theme')) {
            $theme = wp_get_theme();

            foreach ($theme->get_files('php', 2, true) as $name => $file) {
                if (! is_readable($file)) {
                    throw new RuntimeException('Unreadable theme template.');
                }

                $hash = hash_file('sha256', $file);

                if (false === $hash) {
                    throw new RuntimeException('Unreadable theme template.');
                }

                $files[(string) $name] = $hash;
            }
        }

        ksort($files);

        // The likely native hierarchy is inspectable; dynamic template selection still needs live verification.
        foreach ($template_names as $name) {
            $matching = array_filter($templates, static fn (string $id): bool => str_ends_with($id, '//' . $name), ARRAY_FILTER_USE_KEY);

            if ([] !== $matching) {
                self::collect_content((string) reset($matching), $content, [$post_id], 0);
                break;
            }

            if (isset($files[$name . '.php'])) {
                $selected_file_names[] = $name . '.php';
                break;
            }
        }

        if (isset($theme)) {
            $theme_files = $theme->get_files('php', 2, true);

            foreach (array_unique($selected_file_names) as $name) {
                if (isset($theme_files[$name])) {
                    $markup = file_get_contents($theme_files[$name]);

                    if (false === $markup) {
                        throw new RuntimeException('Unreadable theme template.');
                    }

                    self::collect_content($markup, $content, [$post_id], 0);
                }
            }
        }

        if (function_exists('get_block_templates')) {
            foreach (get_block_templates([], 'wp_template_part') as $part) {
                self::collect_content((string) $part->content, $content, [$post_id], 0);
            }
        }

        $meta = get_post_meta($post_id);
        $meta = is_array($meta) ? $meta : [];
        unset($meta[self::META_KEY], $meta['_edit_lock'], $meta['_edit_last'], $meta[Ask_First_Analytics_Content_Inventory::REVIEWED_META_KEY]);
        ksort($meta);

        return ['content' => $content, 'templates' => $templates, 'theme_files' => $files, 'post_meta' => $meta];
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
        if ($depth > 12) {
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
