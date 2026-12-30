<?php
/**
 * Owner-facing reminders and pause messages.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Says something only when the owner has something to do.
 */
final class Ask_First_Analytics_Notices
{
    private const ACTIVATED = 'ask_first_analytics_activated';
    private const SENT_OPTION = 'ask_first_analytics_notified';

    public static function register_hooks(): void
    {
        register_activation_hook(ASK_FIRST_ANALYTICS_FILE, [self::class, 'handle_activation']);
        register_deactivation_hook(ASK_FIRST_ANALYTICS_FILE, [self::class, 'handle_deactivation']);
        add_action('admin_init', [self::class, 'maybe_open_setup'], 20);
        add_action('admin_init', [self::class, 'add_privacy_policy_text']);
        add_action('admin_notices', [self::class, 'render']);
    }

    public static function handle_activation(bool $network_wide = false): void
    {
        if (! $network_wide) {
            set_transient(self::ACTIVATED, '1', 60);
        }
    }

    public static function handle_deactivation(): void
    {
        wp_clear_scheduled_hook(Ask_First_Analytics_Site_Check::CRON_DAILY);
        wp_clear_scheduled_hook(Ask_First_Analytics_Site_Check::CRON_STEP);
        Ask_First_Analytics_Site_Check::purge_page_caches();
    }

    /** Opens setup once after a single activation of a site that was never set up. */
    public static function maybe_open_setup(): void
    {
        if (! get_transient(self::ACTIVATED)) {
            return;
        }
        delete_transient(self::ACTIVATED);
        if (wp_doing_ajax() || is_network_admin() || isset($_GET['activate-multi']) || ! current_user_can('manage_options')
            || Ask_First_Analytics_Settings::get_stored_settings()['setup_finished']) {
            return;
        }
        wp_safe_redirect(Ask_First_Analytics_Admin_Page::url('setup'));
        exit;
    }

    /**
     * What needs the owner's attention while analytics is switched on.
     *
     * @return array{paused: string[], due: string[], next: array{text: string, url: string}}
     */
    public static function attention(): array
    {
        $settings = Ask_First_Analytics_Settings::get_effective_settings();
        $due = [];

        if (empty($settings['enabled']) || empty($settings['healthcare_mode'])) {
            return ['paused' => [], 'due' => [], 'next' => ['text' => '', 'url' => '']];
        }

        $report = Ask_First_Analytics_Diagnostics::configuration_report();
        $paused = array_values($report['blockers']);

        $changed = [];
        $stopped = [];
        $old = 0;
        foreach (Ask_First_Analytics_Healthcare::reviewed_ids() as $post_id) {
            $review = Ask_First_Analytics_Healthcare::review_for_post($post_id);
            $title = (string) get_post_field('post_title', $post_id, 'raw');
            if ('stale' === $review['status']) {
                $stopped[] = $title;
            } elseif (Ask_First_Analytics_Healthcare::needs_look($review)) {
                $changed[] = $title;
            } elseif (strtotime((string) $review['reviewed_at']) < time() - Ask_First_Analytics_Healthcare::REVIEW_REMINDER_AGE) {
                ++$old;
            }
        }
        if ([] !== $stopped) {
            $due[] = sprintf(
                /* translators: 1: Number of pages, 2: Page titles. */
                _n('%1$d page stopped counting visits because of something found on it, such as a form: %2$s.', '%1$d pages stopped counting visits because of something found on them, such as a form: %2$s.', count($stopped), 'ask-first-analytics'),
                count($stopped), self::titles($stopped)
            );
        }
        if ([] !== $changed) {
            $due[] = sprintf(
                /* translators: 1: Number of pages, 2: Page titles. */
                _n('%1$d page changed since you included it: %2$s. It still counts visits; look it over when you can.', '%1$d pages changed since you included them: %2$s. They still count visits; look them over when you can.', count($changed), 'ask-first-analytics'),
                count($changed), self::titles($changed)
            );
        }
        if ($old > 0) {
            /* translators: %d: Number of pages. */
            $due[] = sprintf(_n('%d page was last reviewed more than 90 days ago. It keeps counting visits; look it over when you can.', '%d pages were last reviewed more than 90 days ago. They keep counting visits; look them over when you can.', $old, 'ask-first-analytics'), $old);
        }

        return ['paused' => $paused, 'due' => $due, 'next' => Ask_First_Analytics_Admin_Page::next_action($settings, $report)];
    }

    /** @param string[] $titles */
    private static function titles(array $titles): string
    {
        return implode(', ', array_slice($titles, 0, 5)) . (count($titles) > 5 ? '…' : '');
    }

    public static function render(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if (! current_user_can('manage_options') || ! $screen || ! in_array($screen->id, ['dashboard', 'plugins', 'edit-page'], true)) {
            return;
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        if (! $settings['setup_finished']) {
            if ('plugins' === $screen->id) {
                self::notice('info', [__('Ask First Analytics is installed. Nothing is collected until you finish setup.', 'ask-first-analytics')],
                    Ask_First_Analytics_Admin_Page::url('setup'), __('Set up', 'ask-first-analytics'));
            }
            return;
        }

        $attention = self::attention();
        if ([] !== $attention['paused']) {
            self::notice('warning', [__('Analytics is paused.', 'ask-first-analytics'), $attention['next']['text'] . '.'],
                $attention['next']['url'], __('Do this now', 'ask-first-analytics'));
        }
        if ([] !== $attention['due']) {
            self::notice('info', $attention['due'], Ask_First_Analytics_Admin_Page::url('pages'), __('Review pages', 'ask-first-analytics'));
        }
    }

    /** @param string[] $messages */
    private static function notice(string $type, array $messages, string $url, string $action): void
    {
        printf(
            '<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a></p></div>',
            esc_attr($type),
            esc_html__('Ask First Analytics:', 'ask-first-analytics'),
            esc_html(implode(' ', $messages)),
            esc_url($url),
            esc_html($action)
        );
    }

    /** Emails the site administrator once per distinct situation, and again after 30 days. */
    public static function review_status(): void
    {
        $attention = self::attention();
        $lines = array_merge($attention['paused'], $attention['due']);
        $sent = get_option(self::SENT_OPTION, []);
        $sent = is_array($sent) ? $sent : [];

        if ([] === $lines) {
            if ([] !== $sent) {
                delete_option(self::SENT_OPTION);
            }
            return;
        }

        $key = md5(implode('|', $lines));
        $age = time() - (int) ($sent['at'] ?? 0);
        // Page edits often come in batches, so review reminders wait a day; a pause is sent at once.
        if ((($sent['key'] ?? '') === $key && $age < 30 * 86400) || ([] === $attention['paused'] && $age < 86400)) {
            return;
        }

        update_option(self::SENT_OPTION, ['key' => $key, 'at' => time()], false);
        wp_mail(
            (string) get_option('admin_email'),
            sprintf(
                /* translators: %s: Site name. */
                [] === $attention['paused'] ? __('[%s] Analytics pages to review', 'ask-first-analytics') : __('[%s] Analytics is paused', 'ask-first-analytics'),
                wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES)
            ),
            implode("\n\n", $lines) . "\n\n" . ([] === $attention['paused'] ? Ask_First_Analytics_Admin_Page::url('pages') : $attention['next']['text'] . "\n" . $attention['next']['url'])
        );
    }

    /** Suggested wording in Tools → Privacy → Policy guide. WordPress never adds it by itself. */
    public static function add_privacy_policy_text(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $settings = Ask_First_Analytics_Settings::get_stored_settings();
        $text = '<p>' . esc_html__('With your permission, this website uses Google Analytics to count visits to some of its public pages. If you choose Allow, your browser contacts Google. Google receives your network (IP) address, basic information about your browser and device, and which of those pages you viewed. Google Analytics uses first-party cookies to recognize repeat page views; they are set to expire when you close your browser.', 'ask-first-analytics') . '</p>';
        if ($settings['healthcare_mode']) {
            $text .= '<p>' . esc_html__('Pages are reported to Google under neutral names such as “Public page 12” instead of their real titles and addresses. Google Analytics does not load on contact, intake, booking or client portal pages, and it stays off for the rest of your browser session after you visit one.', 'ask-first-analytics') . '</p>';
        }
        $text .= '<p>' . esc_html__('Analytics is optional. You can change your choice at any time with the “Privacy choices” control. If your browser sends a Global Privacy Control signal, analytics stays off unless you turn it on yourself. We ask again after 12 months.', 'ask-first-analytics') . '</p>';

        wp_add_privacy_policy_content(__('Ask First Analytics', 'ask-first-analytics'), wp_kses_post($text));
    }
}
