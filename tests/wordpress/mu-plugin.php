<?php
/** Test-site helpers: keeps mail and adds page extras on request. */
add_filter('pre_wp_mail', static function ($result, array $mail) {
    update_option('afa_test_mail', array_merge((array) get_option('afa_test_mail', []), [[$mail['subject'], $mail['message']]]));
    return true;
}, 10, 2);
add_action('wp_head', static function (): void { echo get_option('afa_test_head', ''); });
add_action('wp_footer', static function (): void { echo get_option('afa_test_footer', ''); }, 5);
// Holds the banner script back the way "delay JavaScript" settings in speed plugins do.
add_filter('script_loader_tag', static function (string $tag, string $handle): string {
    return get_option('afa_test_delay') && 'ask-first-analytics-consent' === $handle ? str_replace('<script ', '<script type="text/delayed" ', $tag) : $tag;
}, 10, 2);
