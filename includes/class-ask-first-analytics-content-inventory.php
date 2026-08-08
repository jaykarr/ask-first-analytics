<?php
/**
 * Public-content inventory and exclusion suggestions.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Provides the administrator content catalog without creating a crawler index.
 */
final class Ask_First_Analytics_Content_Inventory
{
    public const REVIEWED_META_KEY = '_ask_first_analytics_reviewed';
    private const PER_PAGE = 25;

    /**
     * Registers bulk administrator actions.
     */
    public static function register_hooks(): void
    {
        add_action('admin_post_ask_first_analytics_bulk_content', [self::class, 'handle_bulk_action']);
    }

    /**
     * Returns public, editable content types.
     *
     * @return string[]
     */
    public static function public_post_types(): array
    {
        $types = get_post_types(
            [
                'public'  => true,
                'show_ui' => true,
            ],
            'names'
        );

        unset($types['attachment']);

        return array_values($types);
    }

    /**
     * Queries one inventory page.
     *
     * @param array<string, mixed> $request
     * @return array{items: array<int, array<string, mixed>>, total: int, pages: int, page: int}
     */
    public static function query(array $request): array
    {
        $page = max(1, absint($request['paged'] ?? 1));
        $search = sanitize_text_field((string) ($request['s'] ?? ''));
        $view = sanitize_key((string) ($request['inventory_view'] ?? 'suggested'));
        $requested_type = sanitize_key((string) ($request['post_type_filter'] ?? ''));
        $post_types = self::public_post_types();

        if ('' !== $requested_type && in_array($requested_type, $post_types, true)) {
            $post_types = [$requested_type];
        }

        $filtered_view = in_array($view, ['suggested', 'excluded', 'allowed'], true);
        $query = new WP_Query(
            [
                'post_type'           => $post_types,
                'post_status'         => ['publish', 'draft', 'private', 'future'],
                'posts_per_page'      => $filtered_view ? 500 : self::PER_PAGE,
                'paged'               => $filtered_view ? 1 : $page,
                's'                   => $search,
                'orderby'             => 'title',
                'order'               => 'ASC',
                'ignore_sticky_posts' => true,
            ]
        );
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $items = [];

        foreach ($query->posts as $post) {
            if (! $post instanceof WP_Post) {
                continue;
            }

            $item = self::item($post, $settings);

            if ('suggested' === $view && (empty($item['suggested']) || ! empty($item['reviewed']))) {
                continue;
            }

            if ('excluded' === $view && empty($item['excluded'])) {
                continue;
            }

            if ('allowed' === $view && (! empty($item['excluded']) || ! empty($item['suggested']))) {
                continue;
            }

            $items[] = $item;
        }

        $total = $filtered_view ? count($items) : (int) $query->found_posts;
        $capped = $filtered_view && (int) $query->found_posts > 500;
        $pages = $filtered_view
            ? max(1, (int) ceil($total / self::PER_PAGE))
            : max(1, (int) $query->max_num_pages);

        if ($filtered_view) {
            $items = array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        }

        return [
            'items'  => $items,
            'total'  => $total,
            'pages'  => $pages,
            'page'   => $page,
            'capped' => $capped,
        ];
    }

    /**
     * Returns explainable suggestion codes for raw content values.
     *
     * @return string[]
     */
    public static function suggestion_codes(
        string $title,
        string $path,
        string $template,
        string $content
    ): array {
        $codes = [];
        $title_path = strtolower($title . ' ' . $path);
        $sensitive_terms = [
            'apply', 'application', 'assessment', 'booking', 'checkout',
            'confirmation', 'contact', 'intake', 'inquiry', 'portal',
            'register', 'registration', 'schedule', 'thank-you', 'waitlist',
        ];

        foreach ($sensitive_terms as $term) {
            if (str_contains($title_path, $term)) {
                $codes[] = 'sensitive_title_or_path';
                break;
            }
        }

        if (1 === preg_match('/(?:form|intake|inquiry|application|checkout|portal)/i', $template)) {
            $codes[] = 'sensitive_template';
        }

        if (1 === preg_match('#<form\b|\[(?:contact-form-7|gravityform|wpforms|formidable|ninja_form)\b#i', $content)) {
            $codes[] = 'form_content';
        }

        if (1 === preg_match('#docs\.google\.com/forms|forms\.gle|simplepractice|clientsecure\.me|calendly\.com#i', $content)) {
            $codes[] = 'external_form_or_portal';
        }

        if (1 === preg_match('#googletagmanager\.com|google-analytics\.com|\bgtag\s*\(|\bGTM-[A-Z0-9]+\b#i', $content)) {
            $codes[] = 'analytics_code_in_content';
        }

        if (
            1 === preg_match('#<!--\s+wp:(?:gravityforms|wpforms|formidable|contact-form-7)/#i', $content)
            || 1 === preg_match('#<!--\s+wp:acf/[^\s>]*(?:form|intake|inquiry|application|booking|checkout|portal)[^\s>]*#i', $content)
        ) {
            $codes[] = 'form_block';
        }

        return array_values(array_unique($codes));
    }

    /**
     * Maps suggestion codes to administrator-facing explanations.
     *
     * @param string[] $codes
     * @return string[]
     */
    public static function suggestion_labels(array $codes): array
    {
        $labels = [
            'sensitive_title_or_path'   => __('Title or URL suggests an inquiry, account, registration, or confirmation flow.', 'ask-first-analytics'),
            'sensitive_template'        => __('The assigned page template appears form- or portal-related.', 'ask-first-analytics'),
            'form_content'              => __('Stored content contains a form or recognized form shortcode.', 'ask-first-analytics'),
            'external_form_or_portal'   => __('Stored content references an external form, scheduler, or client portal.', 'ask-first-analytics'),
            'analytics_code_in_content' => __('Stored content appears to contain Google Analytics or Tag Manager code.', 'ask-first-analytics'),
            'form_block'                => __('Stored block markup appears to contain a form block.', 'ask-first-analytics'),
        ];
        $result = [];

        foreach ($codes as $code) {
            if (isset($labels[$code])) {
                $result[] = $labels[$code];
            }
        }

        return $result;
    }

    /**
     * Handles content-table bulk decisions.
     */
    public static function handle_bulk_action(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage analytics exclusions.', 'ask-first-analytics'));
        }

        check_admin_referer('ask_first_analytics_bulk_content');
        $operation = isset($_POST['bulk_operation'])
            ? sanitize_key(wp_unslash((string) $_POST['bulk_operation']))
            : '';
        $ids = isset($_POST['content_ids']) && is_array($_POST['content_ids'])
            ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['content_ids'])))))
            : [];

        if ([] !== $ids) {
            $settings = Ask_First_Analytics_Settings::get_stored_settings();

            if ('exclude' === $operation) {
                $settings['excluded_page_ids'] = array_values(
                    array_unique(array_merge($settings['excluded_page_ids'], $ids))
                );
                sort($settings['excluded_page_ids'], SORT_NUMERIC);
                update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
            } elseif ('include' === $operation) {
                $settings['excluded_page_ids'] = array_values(
                    array_diff($settings['excluded_page_ids'], $ids)
                );
                update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
            } elseif ('reviewed' === $operation) {
                foreach ($ids as $post_id) {
                    update_post_meta($post_id, self::REVIEWED_META_KEY, '1');
                }
            } elseif ('reconsider' === $operation) {
                foreach ($ids as $post_id) {
                    delete_post_meta($post_id, self::REVIEWED_META_KEY);
                }
            }
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'       => Ask_First_Analytics_Settings::PAGE_SLUG,
                    'tab'        => 'content',
                    'afa_bulk'   => 'complete',
                    'operation'  => $operation,
                ],
                admin_url('options-general.php')
            )
        );
        exit;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private static function item(WP_Post $post, array $settings): array
    {
        $permalink = get_permalink($post);
        $path = is_string($permalink) ? (string) wp_parse_url($permalink, PHP_URL_PATH) : '';
        $template = 'page' === $post->post_type ? (string) get_page_template_slug($post) : '';
        $suggestion_codes = self::suggestion_codes(
            get_the_title($post),
            $path,
            $template,
            (string) $post->post_content
        );
        $exclusion_reasons = Ask_First_Analytics_Page_Policy::reasons_for_post($post->ID, $settings);
        $reviewed = '1' === (string) get_post_meta($post->ID, self::REVIEWED_META_KEY, true);

        return [
            'id'                => $post->ID,
            'title'             => get_the_title($post) ?: __('(no title)', 'ask-first-analytics'),
            'post_type'         => $post->post_type,
            'post_type_label'   => get_post_type_object($post->post_type)?->labels->singular_name ?? $post->post_type,
            'post_status'       => $post->post_status,
            'url'               => is_string($permalink) ? $permalink : '',
            'edit_url'          => (string) get_edit_post_link($post, 'raw'),
            'preview_url'       => 'publish' === $post->post_status
                ? (is_string($permalink) ? $permalink : '')
                : (string) get_preview_post_link($post),
            'excluded'          => [] !== $exclusion_reasons,
            'directly_excluded' => in_array($post->ID, $settings['excluded_page_ids'], true),
            'exclusion_reasons' => $exclusion_reasons,
            'suggested'         => [] !== $suggestion_codes,
            'suggestion_codes'  => $suggestion_codes,
            'suggestion_labels' => self::suggestion_labels($suggestion_codes),
            'reviewed'          => $reviewed,
        ];
    }
}
