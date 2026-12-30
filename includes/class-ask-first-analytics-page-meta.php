<?php
/**
 * Ask First Analytics sensitive-page editor control.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Adds and saves the per-content sensitive-page override.
 */
final class Ask_First_Analytics_Page_Meta
{
    public const META_KEY = '_ask_first_analytics_sensitive';
    private const NONCE_ACTION = 'ask_first_analytics_save_sensitive';
    private const NONCE_NAME = 'ask_first_analytics_sensitive_nonce';
    private const FIELD_NAME = 'ask_first_analytics_sensitive';

    /**
     * Registers editor hooks.
     */
    public static function register_hooks(): void
    {
        add_action('init', [self::class, 'register_meta']);
        add_action('add_meta_boxes', [self::class, 'add_meta_boxes']);
        add_action('save_post', [self::class, 'save'], 10, 2);
    }

    /**
     * Registers the private Boolean meta without a REST write path.
     */
    public static function register_meta(): void
    {
        foreach (self::editable_post_types() as $post_type) {
            register_post_meta(
                $post_type,
                self::META_KEY,
                [
                    'type'              => 'boolean',
                    'single'            => true,
                    'default'           => false,
                    'show_in_rest'      => false,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                    'auth_callback'     => static fn (): bool => current_user_can('edit_posts'),
                ]
            );
        }
    }

    /**
     * Adds the checkbox to every public editable content type.
     */
    public static function add_meta_boxes(): void
    {
        foreach (self::editable_post_types() as $post_type) {
            add_meta_box(
                'ask-first-analytics-sensitive',
                __('Analytics privacy', 'ask-first-analytics'),
                [self::class, 'render_meta_box'],
                $post_type,
                'side',
                'high'
            );
        }
    }

    /**
     * Renders the editor control.
     */
    public static function render_meta_box(WP_Post $post): void
    {
        $checked = '1' === (string) get_post_meta($post->ID, self::META_KEY, true);
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);

        ?>
        <label>
            <input
                type="checkbox"
                name="<?php echo esc_attr(self::FIELD_NAME); ?>"
                value="1"
                <?php checked($checked); ?>
            >
            <strong><?php esc_html_e('Sensitive page: disable analytics', 'ask-first-analytics'); ?></strong>
        </label>
        <p>
            <?php esc_html_e('Analytics stays off on this content even when a visitor previously allowed it.', 'ask-first-analytics'); ?>
        </p>
        <?php if (! empty(Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode'])) : ?>
            <p>
                <?php
                echo esc_html(match (Ask_First_Analytics_Healthcare::review_for_post($post->ID)['status']) {
                    'approved' => __('This page counts visits when a visitor allows it. It keeps counting after an edit, unless you add a form, booking tool or portal.', 'ask-first-analytics'),
                    'stale'    => __('You included this page, but something on it, such as a form or password, keeps it from counting visits.', 'ask-first-analytics'),
                    default    => __('This page does not count visits.', 'ask-first-analytics'),
                });
                ?>
                <a href="<?php echo esc_url(Ask_First_Analytics_Admin_Page::url('pages')); ?>"><?php esc_html_e('Manage pages', 'ask-first-analytics'); ?></a>
            </p>
        <?php endif; ?>
        <?php
    }

    /**
     * Saves or removes the Boolean override.
     */
    public static function save(int $post_id, WP_Post $post): void
    {
        if (
            (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || wp_is_post_autosave($post_id)
            || wp_is_post_revision($post_id)
            || ! in_array($post->post_type, self::editable_post_types(), true)
            || ! current_user_can('edit_post', $post_id)
        ) {
            return;
        }

        $nonce = isset($_POST[self::NONCE_NAME])
            ? sanitize_text_field(wp_unslash((string) $_POST[self::NONCE_NAME]))
            : '';

        if ('' === $nonce || ! wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            return;
        }

        if (isset($_POST[self::FIELD_NAME]) && '1' === (string) wp_unslash($_POST[self::FIELD_NAME])) {
            update_post_meta($post_id, self::META_KEY, '1');
        } else {
            delete_post_meta($post_id, self::META_KEY);
        }

        Ask_First_Analytics_Page_Policy::reset_cache();
    }

    /**
     * @return string[]
     */
    private static function editable_post_types(): array
    {
        $post_types = get_post_types(
            [
                'public'  => true,
                'show_ui' => true,
            ],
            'names'
        );

        unset($post_types['attachment']);

        return array_values($post_types);
    }
}

