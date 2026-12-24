<?php
/** Creates a small practice website. Usage: php seed.php <WordPress directory> */
define('WP_INSTALLING', true);
$_SERVER['HTTP_HOST'] = 'localhost';
require rtrim($argv[1], '/') . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

wp_install('River Oak Therapy', 'admin', 'owner@example.test', true, '', 'admin');
// WordPress strips forms and frames from content saved by nobody.
kses_remove_filters();
wp_delete_post(1, true);
wp_delete_post(2, true);
wp_delete_post(3, true);

$text = static fn (string $value): string => "<!-- wp:paragraph --><p>{$value}</p><!-- /wp:paragraph -->";
$html = static fn (string $value): string => "<!-- wp:html -->{$value}<!-- /wp:html -->";
$pages = [
    'home'         => ['Home', $text('We offer trauma-informed therapy for adults and couples.')],
    'about'        => ['About', $text('Our approach is relational, paced, and collaborative.') . '<!-- wp:heading --><h2 id="team">Team</h2><!-- /wp:heading -->'],
    'couples'      => ['Couples Therapy', $text('Couples counseling.')],
    'approach'     => ['Our Approach to Accountability', $text('He said [sic] something.')],
    'assessment'   => ['ADHD Assessment', $text('What an assessment involves.')],
    'fees'         => ['Fees and Insurance', $text('Fees. <a href="https://example.clientsecure.me">Book here</a>')],
    'contact'      => ['Contact', $html('<form><input name="n"><input type="email" name="e"><textarea name="m"></textarea><button>Send</button></form>')],
    'consultation' => ['Free Consultation', $html('<iframe src="https://calendly.com/x/y"></iframe>')],
    'privacy'      => ['Privacy Policy', $text('Policy.')],
];
foreach ($pages as $slug => [$title, $content]) {
    $ids[$slug] = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content]);
}
$ids['post'] = wp_insert_post(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'living-with-anxiety', 'post_title' => 'Living with anxiety', 'post_content' => $text('A note.')]);

update_option('show_on_front', 'page');
update_option('page_on_front', $ids['home']);
update_option('wp_page_for_privacy_policy', $ids['privacy']);
update_option('permalink_structure', '/%postname%/');
update_option('active_plugins', ['ask-first-analytics/ask-first-analytics.php']);
update_option('afa_test_ids', $ids);
delete_option('rewrite_rules');
