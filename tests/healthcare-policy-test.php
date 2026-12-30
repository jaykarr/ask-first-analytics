<?php
/** Restricted healthcare policy contracts. Run: php tests/healthcare-policy-test.php */
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

final class WP_Post
{
    public function __construct(
        public int $ID,
        public string $post_title = 'About our practice',
        public string $post_name = 'about',
        public string $post_content = '<!-- wp:paragraph --><p>Public information.</p><!-- /wp:paragraph -->',
        public string $post_status = 'publish',
        public string $post_password = '',
        public string $post_type = 'page'
    ) {
    }
}

function healthcare_reset(): void
{
    $GLOBALS['healthcare'] = [
        'settings' => ['enabled' => true, 'measurement_id' => 'G-TEST123', 'healthcare_mode' => true],
        'posts' => [42 => new WP_Post(42), 99 => new WP_Post(99, post_type: 'wp_block')],
        'meta' => [],
        'template' => '',
        'options' => [],
        'logged_in' => false,
        'search' => false,
        'singular' => true,
        'front_page' => false,
        'queried_id' => 42,
        'sensitive_context' => false,
        'allow_filter' => true,
        'defaults_filter' => null,
        'review_context' => [],
        'can_manage' => true,
    ];
    $_SERVER['REQUEST_URI'] = '/about/';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    healthcare_site_ready();
    Ask_First_Analytics_Page_Policy::reset_cache();
}

/** Stores a passed page check and browser check for the current settings. */
function healthcare_site_ready(array $changes = []): void
{
    $context = Ask_First_Analytics_Site_Check::context(Ask_First_Analytics_Settings::get_effective_settings());
    $GLOBALS['healthcare']['options'][Ask_First_Analytics_Site_Check::STATUS_OPTION] = array_merge([
        'context' => $context, 'result' => 'clear', 'checked_at' => time(), 'pending_since' => 0, 'generation' => 1, 'problems' => [],
        'owner_check' => ['passed' => true, 'generation' => 1, 'context' => $context],
    ], $changes);
}

/** Records what the automatic page check found in the delivered page. */
function healthcare_page_checked(int $id = 42, array $findings = [], string $status = 'checked'): void
{
    $GLOBALS['healthcare']['meta'][$id][Ask_First_Analytics_Healthcare::RENDERED_META_KEY] = [
        'fingerprint' => Ask_First_Analytics_Healthcare::fingerprint($id), 'status' => $status, 'checked_at' => time(), 'findings' => $findings,
    ];
}

function healthcare_approve(int $id = 42, ?array $seen = null): bool
{
    healthcare_page_checked($id);
    return Ask_First_Analytics_Healthcare::approve_post($id, $seen);
}

function get_option(string $name, mixed $default = false): mixed
{
    return match ($name) {
        'ask_first_analytics_settings' => $GLOBALS['healthcare']['settings'],
        'page_on_front' => 42,
        default => $GLOBALS['healthcare']['options'][$name] ?? $default,
    };
}
function absint(mixed $value): int { return abs((int) $value); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? ''; }
function esc_url_raw(string $value, ?array $protocols = null): string { return $value; }
function get_bloginfo(string $show = ''): string { return 'Test practice'; }
function get_privacy_policy_url(): string { return home_url('/privacy/'); }
function home_url(string $path = '/'): string { return 'https://site.test' . $path; }
function wp_parse_url(string $url, int $component = -1): mixed { return -1 === $component ? parse_url($url) : parse_url($url, $component); }
function wp_unslash(string $value): string { return $value; }
function untrailingslashit(string $value): string { return rtrim($value, '/\\'); }
function wp_json_encode(mixed $value): string|false { return json_encode($value); }
function __(string $text, string $domain = ''): string { return $text; }
function current_user_can(string $capability, mixed ...$args): bool { return $GLOBALS['healthcare']['can_manage']; }
function get_current_user_id(): int { return 7; }
function get_post(int $id): ?WP_Post { return $GLOBALS['healthcare']['posts'][$id] ?? null; }
function get_post_type(int $id): string { return get_post($id)?->post_type ?? ''; }
function get_post_field(string $field, int $id): string { return (string) (get_post($id)?->$field ?? ''); }
function get_permalink(int|WP_Post $post): string|false { $post = $post instanceof WP_Post ? $post : get_post($post); return $post ? home_url('/' . $post->post_name . '/') : false; }
function get_page_template_slug(int|WP_Post $post): string { return $GLOBALS['healthcare']['template']; }
function get_post_types(array $args = [], string $output = 'names'): array { return ['page' => 'page', 'post' => 'post']; }
function get_post_meta(int $id, string $key = '', bool $single = false): mixed { return '' === $key ? ($GLOBALS['healthcare']['meta'][$id] ?? []) : ($GLOBALS['healthcare']['meta'][$id][$key] ?? ''); }
function update_post_meta(int $id, string $key, mixed $value): bool { $GLOBALS['healthcare']['meta'][$id][$key] = $value; return true; }
function delete_post_meta(int $id, string $key): bool { unset($GLOBALS['healthcare']['meta'][$id][$key]); return true; }
function get_posts(array $args): array { return array_column(array_filter($GLOBALS['healthcare']['posts'], fn (WP_Post $post): bool => 'publish' === $post->post_status && isset($GLOBALS['healthcare']['meta'][$post->ID][Ask_First_Analytics_Healthcare::META_KEY])), 'ID'); }
function get_queried_object_id(): int { return $GLOBALS['healthcare']['queried_id']; }
function is_user_logged_in(): bool { return $GLOBALS['healthcare']['logged_in']; }
function is_search(): bool { return $GLOBALS['healthcare']['search']; }
function is_home(): bool { return false; }
function is_multisite(): bool { return false; }
function did_action(string $hook): int { return 1; }
function get_the_title(int $id): string { return get_post_field('post_title', $id); }
function is_singular(): bool { return $GLOBALS['healthcare']['singular']; }
function is_front_page(): bool { return $GLOBALS['healthcare']['front_page']; }
function is_admin(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function is_feed(): bool { return false; }
function is_preview(): bool { return false; }
function is_404(): bool { return false; }
function is_trackback(): bool { return false; }
function is_robots(): bool { return false; }
function is_favicon(): bool { return false; }
function wp_is_json_request(): bool { return false; }
function apply_filters(string $name, mixed $value, mixed ...$args): mixed
{
    return match ($name) {
        'ask_first_analytics_settings_defaults' => $GLOBALS['healthcare']['defaults_filter'] ?? $value,
        'ask_first_analytics_sensitive_context' => $GLOBALS['healthcare']['sensitive_context'],
        'ask_first_analytics_allowed' => $GLOBALS['healthcare']['allow_filter'],
        'ask_first_analytics_review_context' => $GLOBALS['healthcare']['review_context'],
        default => $value,
    };
}
function parse_blocks(string $content): array
{
    if ('INVALID_BLOCKS' === $content) { throw new RuntimeException('Malformed fixture.'); }
    preg_match_all('/<!--\s*wp:([^\s>]+)(?:\s+(\{.*?\}))?\s*(?:\/)?-->/', $content, $matches, PREG_SET_ORDER);
    return array_map(static fn (array $match): array => ['blockName' => str_contains($match[1], '/') ? $match[1] : 'core/' . $match[1], 'attrs' => json_decode($match[2] ?? '{}', true), 'innerBlocks' => []], $matches);
}

foreach (['appearance', 'settings', 'signals', 'page-meta', 'content-inventory', 'healthcare', 'site-check', 'owner-check',
    'diagnostics', 'verification', 'page-policy', 'consent-revision'] as $file) {
    require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-' . $file . '.php';
}

$checks = 0;
function healthcare_assert(bool $condition, string $message): void
{
    if (! $condition) { throw new RuntimeException($message); }
    $GLOBALS['checks']++;
    echo "PASS  {$message}\n";
}
function healthcare_allowed(): bool
{
    Ask_First_Analytics_Page_Policy::reset_cache();
    return Ask_First_Analytics_Page_Policy::current_decision()['allowed'];
}

healthcare_reset();
unset($GLOBALS['healthcare']['settings']['healthcare_mode']);
healthcare_assert(Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode'], 'Old settings migrate to restricted mode');
$GLOBALS['healthcare']['defaults_filter'] = ['healthcare_mode' => false];
healthcare_assert(Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode'], 'A defaults extension cannot bypass migration');
$GLOBALS['healthcare']['settings']['healthcare_mode'] = false;
healthcare_assert(! Ask_First_Analytics_Settings::get_stored_settings()['healthcare_mode'], 'Explicit general mode is preserved');
healthcare_reset();
healthcare_assert(Ask_First_Analytics_Settings::sanitize(['site_name' => 'Changed practice'])['healthcare_mode'], 'Other settings tabs preserve healthcare mode');
healthcare_assert(! Ask_First_Analytics_Settings::sanitize(['healthcare_mode' => '0'])['healthcare_mode'], 'Explicit general mode can be saved');

healthcare_reset();
healthcare_assert(! healthcare_allowed(), 'Unreviewed public pages stay off');
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'A published public page can receive a review');
healthcare_assert(! healthcare_allowed(), 'A review waits for the automatic check of the delivered page');
healthcare_page_checked();
healthcare_assert(healthcare_allowed(), 'Approved and checked public page may collect');
healthcare_assert(7 === Ask_First_Analytics_Healthcare::review_for_post(42)['reviewer'], 'Review records retain the reviewer');
healthcare_assert(1 === count(Ask_First_Analytics_Healthcare::approved_posts()), 'Export contains only current approvals');
healthcare_assert(['page_title' => 'Public page 42', 'page_location' => 'https://site.test/analytics/page-42/', 'page_referrer' => ''] === Ask_First_Analytics_Healthcare::payload(42), 'Payload contains only fixed neutral metadata');
$valid_review = $GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Healthcare::META_KEY];
foreach (['reviewer', 'reviewed_at'] as $field) {
    $GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Healthcare::META_KEY] = $valid_review;
    unset($GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Healthcare::META_KEY][$field]);
    healthcare_assert(! healthcare_allowed(), "Review missing {$field} cannot permit collection");
    healthcare_assert([] === Ask_First_Analytics_Healthcare::approved_posts(), "Review missing {$field} is absent from current approvals");
}
foreach ([
    ['reviewer', 0], ['reviewer', -7], ['reviewer', '7invalid'], ['reviewer', true],
    ['reviewed_at', 'yesterday'], ['reviewed_at', '2026-02-31T00:00:00+00:00'],
    ['reviewed_at', gmdate('c', time() + 3600)],
] as [$field, $value]) {
    $GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Healthcare::META_KEY] = array_merge($valid_review, [$field => $value]);
    healthcare_assert(! healthcare_allowed(), "Invalid review {$field} fails closed: {$value}");
}
$GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Healthcare::META_KEY] = $valid_review;
healthcare_assert(healthcare_allowed(), 'Restoring a complete valid approval record restores eligibility');
foreach ([
    'Page approval does not replace the site check' => ['result' => ''],
    'A check of different settings does not count' => ['context' => 'other'],
    'A tracker found on the site pauses collection' => ['result' => 'problem'],
    'An incomplete site check does not count' => ['result' => 'incomplete'],
    'A recheck that cannot finish for a day pauses collection' => ['pending_since' => time() - 2 * 86400],
    'A site check older than a week pauses collection' => ['checked_at' => time() - 8 * 86400],
    'The browser check is required' => ['owner_check' => []],
    'A failed browser check is not enough' => ['owner_check' => ['passed' => false, 'generation' => 1]],
] as $message => $changes) {
    healthcare_site_ready($changes);
    healthcare_assert(! healthcare_allowed(), $message);
}
healthcare_site_ready();
$GLOBALS['healthcare']['options']['active_plugins'] = ['google-site-kit/google-site-kit.php'];
healthcare_assert(healthcare_allowed(), 'Site Kit without its Analytics module does not pause collection');
$GLOBALS['healthcare']['options']['googlesitekit_analytics-4_settings'] = ['measurementID' => 'G-TEST123', 'useSnippet' => true];
healthcare_assert(! healthcare_allowed(), 'A second tag placed by Site Kit pauses collection at once');
$GLOBALS['healthcare']['options']['googlesitekit_analytics-4_settings']['useSnippet'] = false;
healthcare_assert(healthcare_allowed(), 'Site Kit with its snippet off may stay active for reports');
healthcare_site_ready(['pending_since' => time() - 3600]);
healthcare_assert(healthcare_allowed(), 'A recent plugin or theme change is rechecked without pausing');
healthcare_site_ready();
$GLOBALS['healthcare']['logged_in'] = true;
$GLOBALS['healthcare']['settings']['exclude_logged_in'] = false;
healthcare_assert(! healthcare_allowed(), 'Healthcare mode always denies authenticated WordPress visitors');
$GLOBALS['healthcare']['logged_in'] = false;
$GLOBALS['healthcare']['sensitive_context'] = true;
healthcare_assert(! healthcare_allowed(), 'Portal integrations can deny a sensitive anonymous session');
$GLOBALS['healthcare']['sensitive_context'] = false;
$GLOBALS['healthcare']['allow_filter'] = false;
healthcare_assert(! healthcare_allowed(), 'Existing allow filter can add a denial');
$GLOBALS['healthcare']['allow_filter'] = true;
$_SERVER['REQUEST_URI'] = '/about/?email=synthetic@example.test';
healthcare_assert(! healthcare_allowed(), 'Requests containing query data stay off');
$_SERVER['REQUEST_URI'] = '/about/#synthetic-patient';
healthcare_assert(! healthcare_allowed(), 'Fragment-bearing request fixtures stay off');
$_SERVER['REQUEST_URI'] = '/other-route/';
healthcare_assert(! healthcare_allowed(), 'Aliases and unsupported routes require their own review');
$_SERVER['REQUEST_URI'] = '/about/';
$_SERVER['REQUEST_METHOD'] = 'POST';
healthcare_assert(! healthcare_allowed(), 'Form submission requests stay off');
$_SERVER['REQUEST_METHOD'] = 'GET';
$GLOBALS['healthcare']['search'] = true;
healthcare_assert(! healthcare_allowed(), 'Search requests stay off');
$GLOBALS['healthcare']['search'] = false;
$GLOBALS['healthcare']['singular'] = false;
healthcare_assert(! healthcare_allowed(), 'Archives cannot borrow a post approval');
$GLOBALS['healthcare']['front_page'] = true;
healthcare_assert(healthcare_allowed(), 'Reviewed static front-page post is supported');

function healthcare_flagged(): bool
{
    return Ask_First_Analytics_Healthcare::needs_look(Ask_First_Analytics_Healthcare::review_for_post(42));
}
foreach (['post_status', 'post_password', 'post_type'] as $field) {
    healthcare_reset();
    healthcare_approve();
    $GLOBALS['healthcare']['posts'][42]->$field = 'changed';
    healthcare_assert(! healthcare_allowed(), "Changing {$field} so the page is no longer public stops collection");
}
foreach (['post_content', 'post_title', 'post_name'] as $field) {
    healthcare_reset();
    healthcare_approve();
    healthcare_assert(! healthcare_flagged(), 'An unchanged page is not flagged');
    $GLOBALS['healthcare']['posts'][42]->$field = 'changed';
    $_SERVER['REQUEST_URI'] = 'post_name' === $field ? '/changed/' : '/about/';
    healthcare_assert(healthcare_allowed() && healthcare_flagged(), "Changes to {$field} are flagged and keep counting before the next page check");
    healthcare_page_checked();
    healthcare_assert(healthcare_allowed() && healthcare_flagged(), "Changes to {$field} stay flagged and keep counting after it");
    healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42) && healthcare_allowed() && ! healthcare_flagged(), "Looking at a change to {$field} clears the flag");
}
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['posts'][42]->post_content = 'edited';
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42) && healthcare_allowed(), 'Clearing the flag before the next page check does not interrupt counting');
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['posts'][42]->post_content = '<form><textarea name="message"></textarea></form>';
healthcare_assert(! healthcare_allowed(), 'A form added in an edit stops collection at once');
healthcare_reset();
healthcare_approve();
healthcare_page_checked(42, [['code' => 'form_content', 'detail' => 'web form']]);
$GLOBALS['healthcare']['posts'][42]->post_content = 'edited';
healthcare_assert(! healthcare_allowed(), 'An edit cannot hide a form found by the last page check');
healthcare_page_checked();
healthcare_assert(healthcare_allowed() && healthcare_flagged(), 'Counting resumes by itself once the form is gone');
healthcare_reset();
healthcare_page_checked(42, [['code' => 'form_content', 'detail' => 'web form']]);
$GLOBALS['healthcare']['posts'][42]->post_content = 'form removed';
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'A page can be included right after its form is removed');
healthcare_assert(! healthcare_allowed(), 'It waits for a check of the new version');
healthcare_page_checked();
healthcare_assert(healthcare_allowed(), 'It counts once that check is clear');
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['template'] = 'templates/public.php';
healthcare_assert(healthcare_allowed() && healthcare_flagged(), 'Assigned template changes are flagged');
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['meta'][42]['_elementor_data'] = ['changed builder content'];
healthcare_assert(healthcare_allowed() && healthcare_flagged(), 'Builder and custom field changes are flagged');
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['meta'][42]['_edit_lock'] = ['bookkeeping only'];
healthcare_assert(healthcare_allowed() && ! healthcare_flagged(), 'Editor bookkeeping does not flag an unchanged page');
healthcare_reset();
healthcare_approve();
$GLOBALS['healthcare']['review_context'] = ['portal_integration_version' => '2'];
healthcare_assert(healthcare_allowed() && healthcare_flagged(), 'Integration context changes are flagged');
healthcare_reset();
healthcare_approve();
healthcare_page_checked(42, [['code' => 'form_content', 'detail' => 'web form']]);
healthcare_assert(! healthcare_allowed(), 'A form added by the theme, a widget or a plugin stops collection');
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42, ['form_content:web-form']), 'A form cannot be confirmed away');
$link = ['code' => 'provider_link', 'detail' => 'SimplePractice'];
healthcare_page_checked(42, [$link]);
healthcare_assert(healthcare_allowed() && healthcare_flagged(), 'A newly found portal link is flagged and keeps counting');
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'A portal link cannot be approved unseen');
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42, ['provider_link:simplepractice']), 'The owner can confirm a portal link they were shown');
healthcare_assert(healthcare_allowed() && ! healthcare_flagged(), 'A confirmed portal link is no longer flagged');
healthcare_reset();
healthcare_approve();
healthcare_page_checked(42, [$link]);
$GLOBALS['healthcare']['options'][Ask_First_Analytics_Healthcare::CONFIRMED_OPTION] = ['provider_link:simplepractice' => $link];
healthcare_assert(healthcare_allowed(), 'Something confirmed for the whole site needs no page-by-page review');
$GLOBALS['healthcare']['options'][Ask_First_Analytics_Healthcare::CONFIRMED_OPTION] = ['form_content:web-form' => $link];
healthcare_page_checked(42, [['code' => 'form_content', 'detail' => 'web form']]);
healthcare_assert(! healthcare_allowed(), 'A site-wide confirmation cannot cover a form');
healthcare_reset();
healthcare_approve();
healthcare_page_checked(42, [], 'missing');
healthcare_assert(! healthcare_allowed(), 'A page visitors cannot open is not eligible');
healthcare_reset();
healthcare_approve();
Ask_First_Analytics_Healthcare::content_reasons(42);
update_post_meta(42, Ask_First_Analytics_Healthcare::SERVICE_META_KEY, '1');
healthcare_assert(healthcare_allowed(), 'Service pages are eligible by default');
$GLOBALS['healthcare']['settings']['service_pages'] = 'exclude';
healthcare_assert(! healthcare_allowed(), 'The conservative setting keeps marked pages off');
delete_post_meta(42, Ask_First_Analytics_Healthcare::SERVICE_META_KEY);
healthcare_assert(healthcare_allowed(), 'The conservative setting keeps general pages eligible');
foreach (['Trauma Therapy', 'Couples', 'Ketamine-assisted psychotherapy', 'EMDR', 'Our Services'] as $title) {
    healthcare_assert(Ask_First_Analytics_Signals::names_a_service($title, '/x/'), "Recognized as a service page: {$title}");
}
foreach (['About', 'Our approach', 'Fees and insurance', 'Meet the therapists', 'FAQ'] as $title) {
    healthcare_assert(! Ask_First_Analytics_Signals::names_a_service($title, '/x/'), "Treated as a general page: {$title}");
}
$GLOBALS['healthcare']['posts'][42]->post_title = 'Anxiety treatment';
healthcare_assert(! Ask_First_Analytics_Healthcare::is_service_page(42), 'The home page counts as general information');
$GLOBALS['healthcare']['posts'][99] = new WP_Post(99, 'Anxiety treatment', 'anxiety');
healthcare_assert(Ask_First_Analytics_Healthcare::is_service_page(99), 'A condition page is recognized without marking it');
update_post_meta(99, Ask_First_Analytics_Healthcare::SERVICE_META_KEY, '0');
healthcare_assert(! Ask_First_Analytics_Healthcare::is_service_page(99), 'The owner can correct a wrong guess');
$GLOBALS['healthcare']['posts'][99] = new WP_Post(99, 'Living with anxiety', 'living-with-anxiety', post_type: 'post');
delete_post_meta(99, Ask_First_Analytics_Healthcare::SERVICE_META_KEY);
healthcare_assert(! Ask_First_Analytics_Healthcare::is_service_page(99), 'Blog posts count as general information');
healthcare_assert(! Ask_First_Analytics_Healthcare::should_hold(['healthcare_service_page']), 'A service page does not pause the rest of the visit');
healthcare_assert(! Ask_First_Analytics_Healthcare::should_hold(['healthcare_page_review_required', 'healthcare_request_data', 'healthcare_unreviewed_route']), 'Unreviewed pages, campaign links and archives do not pause the visit');
healthcare_assert(Ask_First_Analytics_Healthcare::should_hold(['healthcare_form_content']), 'A page with a form pauses the visit');

healthcare_reset();
$GLOBALS['healthcare']['posts'][42]->post_content = '<!-- wp:block {"ref":99} /-->';
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'Resolved public synced content can be reviewed');
$GLOBALS['healthcare']['posts'][99]->post_content = '<form><input name="patient" type="tel"></form>';
healthcare_assert(! healthcare_allowed(), 'Forms introduced into synced content stay off');
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Synced forms cannot be approved');
$GLOBALS['healthcare']['posts'][99]->post_content = '<!-- wp:block {"ref":42} /-->';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Cyclic synced references fail closed');
$GLOBALS['healthcare']['posts'][42]->post_content = '<!-- wp:block {"ref":12345} /-->';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Missing synced references fail closed');
$GLOBALS['healthcare']['posts'][42]->post_content = 'INVALID_BLOCKS';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Content parse failures fail closed');

foreach (['<form><textarea name="message"></textarea></form>', '<form><input type="radio" name="phq1"></form>', '[unknown_dynamic_form]', '<!-- wp:acme/intake-form /-->', '<!-- wp:core/search /-->', '<iframe src="https://clientsecure.me/example"></iframe>', '<script>gtag("event", "patient")</script>'] as $markup) {
    healthcare_reset();
    $GLOBALS['healthcare']['posts'][42]->post_content = $markup;
    healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Sensitive or dynamically rendered fixture cannot be approved: ' . $markup);
}
foreach (['appointment-confirmation', 'patient-portal', 'login', 'account', 'password-reset', 'thank-you'] as $route) {
    healthcare_reset();
    $GLOBALS['healthcare']['posts'][42]->post_name = $route;
    healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), "Sensitive route {$route} cannot be approved");
}
healthcare_reset();
$GLOBALS['healthcare']['posts'][42]->post_title = 'Public information about anxiety';
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'A general health topic is not classified as patient information');
$GLOBALS['healthcare']['settings']['excluded_page_ids'] = [42];
healthcare_assert(! healthcare_allowed(), 'Existing exclusions override a healthcare approval');
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'An explicit excluded page cannot be approved');
$GLOBALS['healthcare']['settings']['excluded_page_ids'] = [];
$GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Page_Meta::META_KEY] = '1';
healthcare_assert(! healthcare_allowed(), 'Sensitive editor flag overrides a healthcare approval');
unset($GLOBALS['healthcare']['meta'][42][Ask_First_Analytics_Page_Meta::META_KEY]);
$GLOBALS['healthcare']['can_manage'] = false;
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Approval requires administrator capability');
Ask_First_Analytics_Healthcare::revoke_post(42);
healthcare_assert(Ask_First_Analytics_Healthcare::is_approved(42), 'Unauthorized revocation cannot alter reviews');
$GLOBALS['healthcare']['can_manage'] = true;
Ask_First_Analytics_Healthcare::revoke_post(42);
healthcare_assert(! healthcare_allowed(), 'Revocation immediately blocks collection');

$old = ['consent_version' => 3, 'consent_contract_revision' => 2];
$new = Ask_First_Analytics_Consent_Revision::filter_option_update($old, $old);
healthcare_assert(4 === $new['consent_version'] && 3 === $new['consent_contract_revision'], 'Legacy migration renews choices even without a baseline hash');
$old = ['consent_contract_revision' => 3, 'healthcare_mode' => true];
$new = ['consent_contract_revision' => 3, 'healthcare_mode' => false];
healthcare_assert(in_array('Healthcare collection restrictions changed', Ask_First_Analytics_Consent_Revision::change_reasons($old, $new), true), 'Switching collection modes renews choices');

echo "\n{$checks} healthcare checks passed.\n";
