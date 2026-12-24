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

if ('1' !== getenv('AFA_NO_VERIFICATION_CLASS')) {
    final class Ask_First_Analytics_Verification
    {
        public static function collection_permitted(array $settings): bool
        {
            return $GLOBALS['healthcare']['verified'];
        }
    }
}

function healthcare_reset(): void
{
    $GLOBALS['healthcare'] = [
        'settings' => ['enabled' => true, 'measurement_id' => 'G-TEST123', 'healthcare_mode' => true],
        'posts' => [42 => new WP_Post(42), 99 => new WP_Post(99, post_type: 'wp_block')],
        'meta' => [],
        'template' => '',
        'block_templates' => [],
        'theme_files' => [],
        'verified' => true,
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
    Ask_First_Analytics_Page_Policy::reset_cache();
}

function get_option(string $name, mixed $default = false): mixed
{
    return match ($name) {
        'ask_first_analytics_settings' => $GLOBALS['healthcare']['settings'],
        'page_on_front' => 42,
        default => $default,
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
function get_posts(array $args): array { return array_values(array_filter($GLOBALS['healthcare']['posts'], fn (WP_Post $post): bool => 'publish' === $post->post_status && isset($GLOBALS['healthcare']['meta'][$post->ID][Ask_First_Analytics_Healthcare::META_KEY]))); }
function get_block_templates(array $query, string $type): array { return $GLOBALS['healthcare']['block_templates'][$type] ?? []; }
function wp_get_theme(): object { return new class { public function get_files(string $extension, int $depth, bool $parent): array { return $GLOBALS['healthcare']['theme_files']; } }; }
function get_queried_object_id(): int { return $GLOBALS['healthcare']['queried_id']; }
function is_user_logged_in(): bool { return $GLOBALS['healthcare']['logged_in']; }
function is_search(): bool { return $GLOBALS['healthcare']['search']; }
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

require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-settings.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-page-meta.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-content-inventory.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-healthcare.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-page-policy.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-consent-revision.php';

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

if ('1' === getenv('AFA_NO_VERIFICATION_CLASS')) {
    healthcare_reset();
    Ask_First_Analytics_Healthcare::approve_post(42);
    healthcare_assert(! healthcare_allowed(), 'Missing verification implementation fails closed');
    exit(0);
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
healthcare_assert(healthcare_allowed(), 'Approved public page with current verification may collect');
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
$GLOBALS['healthcare']['verified'] = false;
healthcare_assert(! healthcare_allowed(), 'Page approval does not replace site verification');
$GLOBALS['healthcare']['verified'] = true;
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

foreach (['post_content', 'post_title', 'post_name', 'post_status', 'post_password', 'post_type'] as $field) {
    healthcare_reset();
    Ask_First_Analytics_Healthcare::approve_post(42);
    $GLOBALS['healthcare']['posts'][42]->$field = 'changed';
    healthcare_assert(! healthcare_allowed(), "Changes to {$field} invalidate approval");
}
healthcare_reset();
Ask_First_Analytics_Healthcare::approve_post(42);
$GLOBALS['healthcare']['template'] = 'templates/public.php';
healthcare_assert(! healthcare_allowed(), 'Assigned template changes invalidate approval');
healthcare_reset();
Ask_First_Analytics_Healthcare::approve_post(42);
$GLOBALS['healthcare']['meta'][42]['_elementor_data'] = ['changed builder content'];
healthcare_assert(! healthcare_allowed(), 'Builder and custom field changes invalidate approval');
healthcare_reset();
Ask_First_Analytics_Healthcare::approve_post(42);
$GLOBALS['healthcare']['meta'][42]['_edit_lock'] = ['bookkeeping only'];
healthcare_assert(healthcare_allowed(), 'Editor bookkeeping does not invalidate an unchanged page');
healthcare_reset();
Ask_First_Analytics_Healthcare::approve_post(42);
$GLOBALS['healthcare']['review_context'] = ['portal_integration_version' => '2'];
healthcare_assert(! healthcare_allowed(), 'Integration context changes invalidate approval');
healthcare_reset();
Ask_First_Analytics_Healthcare::approve_post(42);
$GLOBALS['healthcare']['block_templates']['wp_template_part'] = [(object) ['id' => 'theme//header', 'content' => '<!-- wp:paragraph -->Changed header<!-- /wp:paragraph -->']];
healthcare_assert(! healthcare_allowed(), 'Global block template changes invalidate approval');
healthcare_reset();
$GLOBALS['healthcare']['block_templates']['wp_template'] = [(object) ['id' => 'theme//page', 'content' => '<!-- wp:acme/intake-form /-->']];
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Forms in the selected block template cannot be approved');
$GLOBALS['healthcare']['block_templates']['wp_template'] = [(object) ['id' => 'theme//unused-contact', 'content' => '<form></form>']];
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'An unrelated block template does not block a public page');
$GLOBALS['healthcare']['block_templates']['wp_template_part'] = [(object) ['id' => 'theme//header', 'content' => '<form></form>']];
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Forms in shared block template parts cannot be approved');

$template_file = tempnam(sys_get_temp_dir(), 'afa-healthcare-template-');
try {
    healthcare_reset();
    file_put_contents($template_file, '<?php /* public template */ ?>');
    $GLOBALS['healthcare']['theme_files'] = ['page.php' => $template_file];
    healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'An accessible public PHP template can be reviewed');
    file_put_contents($template_file, '<?php /* changed template */ ?>');
    healthcare_assert(! healthcare_allowed(), 'PHP template file changes invalidate approval');
    file_put_contents($template_file, '<form></form>');
    healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Forms in the selected PHP template cannot be approved');
    $GLOBALS['healthcare']['theme_files'] = ['page.php' => $template_file . '.missing'];
    healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Unreadable PHP templates fail closed');
} finally {
    unlink($template_file);
}

healthcare_reset();
$GLOBALS['healthcare']['posts'][42]->post_content = '<!-- wp:block {"ref":99} /-->';
healthcare_assert(Ask_First_Analytics_Healthcare::approve_post(42), 'Resolved public synced content can be reviewed');
$GLOBALS['healthcare']['posts'][99]->post_content = '<form><input name="patient"></form>';
healthcare_assert(! healthcare_allowed(), 'Forms introduced into synced content stay off');
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Synced forms cannot be approved');
$GLOBALS['healthcare']['posts'][99]->post_content = '<!-- wp:block {"ref":42} /-->';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Cyclic synced references fail closed');
$GLOBALS['healthcare']['posts'][42]->post_content = '<!-- wp:block {"ref":12345} /-->';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Missing synced references fail closed');
$GLOBALS['healthcare']['posts'][42]->post_content = 'INVALID_BLOCKS';
healthcare_assert(! Ask_First_Analytics_Healthcare::approve_post(42), 'Content parse failures fail closed');

foreach (['<form></form>', '[unknown_dynamic_form]', '<!-- wp:acme/intake-form /-->', '<!-- wp:core/search /-->', '<iframe src="https://clientsecure.me/example"></iframe>', '<script>gtag("event", "patient")</script>'] as $markup) {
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

$old = ['consent_version' => 3, 'consent_contract_revision' => 1];
$new = Ask_First_Analytics_Consent_Revision::filter_option_update($old, $old);
healthcare_assert(4 === $new['consent_version'] && 2 === $new['consent_contract_revision'], 'Legacy migration renews choices even without a baseline hash');
$old = ['consent_contract_revision' => 2, 'healthcare_mode' => true];
$new = ['consent_contract_revision' => 2, 'healthcare_mode' => false];
healthcare_assert(in_array('Healthcare collection restrictions changed', Ask_First_Analytics_Consent_Revision::change_reasons($old, $new), true), 'Switching collection modes renews choices');

echo "\n{$checks} healthcare checks passed.\n";
