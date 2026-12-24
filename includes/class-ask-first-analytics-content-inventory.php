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

        $filtered_view = in_array($view, ['suggested', 'excluded', 'allowed', 'unreviewed', 'approved', 'stale', 'blocked'], true);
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

            if ('unreviewed' === $view && ('unreviewed' !== $item['healthcare_review']['status'] || [] !== $item['hard_exclusion_reasons'])) {
                continue;
            }

            if ('approved' === $view && (empty($item['healthcare_approved']) || [] !== $item['hard_exclusion_reasons'])) {
                continue;
            }

            if ('stale' === $view && 'stale' !== $item['healthcare_review']['status']) {
                continue;
            }

            if ('blocked' === $view && [] === $item['hard_exclusion_reasons']) {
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
            'confirmation', 'contact', 'intake', 'inquiry', 'portal', 'patient',
            'register', 'registration', 'schedule', 'thank-you', 'waitlist',
            'appointment', 'login', 'log-in', 'account', 'password',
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

        if (1 === preg_match('#\[[a-z][a-z0-9_-]*(?:\s|/?\])#i', $content)) {
            $codes[] = 'dynamic_shortcode';
        }

        if (1 === preg_match('#docs\.google\.com/forms|forms\.gle|simplepractice|clientsecure\.me|calendly\.com#i', $content)) {
            $codes[] = 'external_form_or_portal';
        }

        if (1 === preg_match('#googletagmanager\.com|google-analytics\.com|\bgtag\s*\(|\bGTM-[A-Z0-9]+\b#i', $content)) {
            $codes[] = 'analytics_code_in_content';
        }

        if (
            1 === preg_match('#<!--\s+wp:(?:gravityforms|wpforms|formidable|contact-form-7|ninja-forms|jetpack)/[^\s>]*(?:form|contact)#i', $content)
            || 1 === preg_match('#<!--\s+wp:(?:core/(?:form|search)|[^\s>/]+/[^\s>]*(?:form|intake|booking|portal))\b#i', $content)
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
            'dynamic_shortcode'         => __('Stored content contains a shortcode whose rendered behavior requires site-specific inspection.', 'ask-first-analytics'),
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

        $feedback = self::apply_bulk_action($operation, $ids);
        set_transient('afa_bulk_feedback_' . get_current_user_id(), $feedback, 300);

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

    /** Returns actual outcomes; an attempted approval never counts as a saved approval. */
    public static function apply_bulk_action(string $operation, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $result = ['operation' => $operation, 'selected' => count($ids), 'succeeded' => 0,
            'failed' => 0, 'failed_ids' => [], 'errors' => []];
        if (! current_user_can('manage_options')) {
            $result['failed'] = count($ids);
            $result['errors'][] = __('You do not have permission to manage analytics exclusions.', 'ask-first-analytics');
            return $result;
        }
        if ([] === $ids || count($ids) > 500 || ! in_array($operation, ['exclude', 'include', 'reviewed', 'reconsider', 'approve', 'revoke'], true)) {
            $result['failed'] = count($ids);
            $result['errors'][] = [] === $ids
                ? __('Select at least one page, then choose an action.', 'ask-first-analytics')
                : (count($ids) > 500
                    ? __('Select no more than 500 pages per action. No pages were changed.', 'ask-first-analytics')
                    : __('Choose an available bulk action. No pages were changed.', 'ask-first-analytics'));
            return $result;
        }
        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $types = self::public_post_types();
        $posts = [];
        $eligible_ids = [];
        foreach ($ids as $post_id) {
            $posts[$post_id] = get_post($post_id);
            if ($posts[$post_id] && in_array($posts[$post_id]->post_type, $types, true)) {
                $eligible_ids[] = $post_id;
            }
        }
        if ([] !== $eligible_ids && ('exclude' === $operation || 'include' === $operation)) {
            $settings['excluded_page_ids'] = 'exclude' === $operation
                ? array_values(array_unique(array_merge($settings['excluded_page_ids'], $eligible_ids)))
                : array_values(array_diff($settings['excluded_page_ids'], $eligible_ids));
            sort($settings['excluded_page_ids'], SORT_NUMERIC);
            update_option(Ask_First_Analytics_Settings::OPTION_NAME, $settings, false);
            $settings = Ask_First_Analytics_Settings::get_stored_settings();
        }
        foreach ($ids as $post_id) {
            $post = $posts[$post_id];
            $reasons = [];
            if (! $post || ! in_array($post->post_type, $types, true)) {
                $reasons[] = __('This content no longer exists in the public-content inventory.', 'ask-first-analytics');
            } elseif ('exclude' === $operation || 'include' === $operation) {
                if (('exclude' === $operation) !== in_array($post_id, $settings['excluded_page_ids'], true)) {
                    $reasons[] = __('The page exclusion change could not be saved. Try again.', 'ask-first-analytics');
                }
            } elseif ('reviewed' === $operation || 'reconsider' === $operation) {
                if ('reviewed' === $operation) {
                    update_post_meta($post_id, self::REVIEWED_META_KEY, '1');
                } else {
                    delete_post_meta($post_id, self::REVIEWED_META_KEY);
                }
                if (('reviewed' === $operation) !== ('1' === (string) get_post_meta($post_id, self::REVIEWED_META_KEY, true))) {
                    $reasons[] = __('The suggestion-review change could not be saved. Try again.', 'ask-first-analytics');
                }
            } elseif ('approve' === $operation && ! Ask_First_Analytics_Healthcare::approve_post($post_id)) {
                $reasons = self::approval_failure_reasons($post_id, $settings);
            } elseif ('revoke' === $operation) {
                Ask_First_Analytics_Healthcare::revoke_post($post_id);
                if (! empty(get_post_meta($post_id, Ask_First_Analytics_Healthcare::META_KEY, true))) {
                    $reasons[] = __('The public-page approval could not be revoked. Try again.', 'ask-first-analytics');
                }
            }
            if ([] === $reasons) {
                ++$result['succeeded'];
            } else {
                ++$result['failed'];
                $result['failed_ids'][] = $post_id;
                if (count($result['errors']) < 25) {
                    $result['errors'][] = sprintf(__('Page #%d: %s', 'ask-first-analytics'), $post_id, implode(' ', $reasons));
                }
            }
        }
        if ($result['failed'] > 25) {
            $result['errors'][] = __('Only the first 25 failure details are shown. Review the remaining selected pages in the inventory.', 'ask-first-analytics');
        }
        return $result;
    }

    private static function approval_failure_reasons(int $post_id, array $settings): array
    {
        $settings['healthcare_mode'] = false;
        $codes = array_unique(array_merge(
            Ask_First_Analytics_Healthcare::content_reasons($post_id),
            Ask_First_Analytics_Page_Policy::reasons_for_post($post_id, $settings)
        ));
        $labels = [
            'healthcare_non_public_content' => __('Only published, public content without password protection can be approved.', 'ask-first-analytics'),
            'healthcare_unresolved_content' => __('Embedded content or templates could not be inspected safely. Resolve that before approval.', 'ask-first-analytics'),
            'excluded_page_id' => __('A direct page exclusion blocks approval. Remove it only if this is an eligible public page.', 'ask-first-analytics'),
            'sensitive_post_meta' => __('This page is marked sensitive in the editor and remains excluded.', 'ask-first-analytics'),
            'excluded_post_type' => __('This content type is excluded by the site rules.', 'ask-first-analytics'),
            'excluded_path' => __('The page URL matches an excluded path rule.', 'ask-first-analytics'),
            'sensitive_block' => __('The page contains a block excluded by the site rules.', 'ask-first-analytics'),
        ];
        $reasons = [];
        foreach ($codes as $code) {
            if (isset($labels[$code])) {
                $reasons[] = $labels[$code];
            } elseif (str_starts_with($code, 'healthcare_')) {
                $reasons = array_merge($reasons, self::suggestion_labels([substr($code, strlen('healthcare_'))]));
            }
        }
        return [] !== $reasons ? $reasons : [__('The approval could not be saved. Inspect the page and its templates, then try again.', 'ask-first-analytics')];
    }

    public static function bulk_feedback(): array
    {
        if (! current_user_can('manage_options')) {
            return [];
        }
        $key = 'afa_bulk_feedback_' . get_current_user_id();
        $feedback = get_transient($key);
        delete_transient($key);
        return is_array($feedback) ? $feedback : [];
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
        $healthcare_review = class_exists('Ask_First_Analytics_Healthcare')
            ? Ask_First_Analytics_Healthcare::review_for_post($post->ID)
            : ['status' => 'unreviewed'];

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
            'hard_exclusion_reasons' => array_values(array_diff($exclusion_reasons, ['healthcare_page_review_required'])),
            'suggested'         => [] !== $suggestion_codes,
            'suggestion_codes'  => $suggestion_codes,
            'suggestion_labels' => self::suggestion_labels($suggestion_codes),
            'reviewed'          => $reviewed,
            'healthcare_review' => $healthcare_review,
            'healthcare_approved' => 'approved' === $healthcare_review['status'],
        ];
    }
}
