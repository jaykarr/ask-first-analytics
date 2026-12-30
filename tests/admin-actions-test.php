<?php
/** Dependency-free admin recovery, bulk-outcome and inventory-filter contracts. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ASK_FIRST_ANALYTICS_DIR', dirname(__DIR__) . '/');
define('ASK_FIRST_ANALYTICS_VERSION', '1.5.3');
$GLOBALS['options'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['can_manage'] = true;
$GLOBALS['user_id'] = 7;
$GLOBALS['nonce_valid'] = true;
$GLOBALS['redirect'] = '';
$GLOBALS['meta'] = [];
$GLOBALS['write_fails'] = false;
$GLOBALS['meta_fails'] = [];
$GLOBALS['pause'] = [];
$GLOBALS['policy_reasons'] = [20 => ['excluded_path']];
$GLOBALS['findings'] = [40 => [['code' => 'form_content', 'detail' => 'web form']],
    50 => [['code' => 'provider_link', 'detail' => 'Jane']], 60 => [['code' => 'search_form', 'detail' => '']]];
$GLOBALS['site_wide'] = [];
$GLOBALS['rechecks'] = 0;
$GLOBALS['reviews'] = [10 => 'approved', 20 => 'stale', 70 => 'approved'];
$GLOBALS['edited'] = [70];
$GLOBALS['pages'] = [['id' => 10, 'review' => ['current_fingerprint' => 'content-v1']]];
$GLOBALS['settings'] = ['healthcare_mode' => true, 'measurement_id' => 'G-TEST', 'excluded_page_ids' => [],
    'excluded_path_prefixes' => ['/patient'], 'excluded_post_types' => [], 'sensitive_block_names' => [], 'service_pages' => 'allow'];
final class Admin_Stop extends RuntimeException {}
final class WP_Post {
    public string $post_type = 'page';
    public string $post_status = 'publish';
    public string $post_content = '';
    public string $post_title = 'Public information';
    public string $post_password = '';
    public function __construct(public int $ID) {}
}
$GLOBALS['posts'] = [];
foreach ([10, 20, 30, 40, 50, 60, 70] as $id) { $GLOBALS['posts'][$id] = new WP_Post($id); }
$GLOBALS['posts'][40]->post_content = '<form action="/patient"></form>';
final class WP_Query {
    public array $posts;
    public int $found_posts;
    public int $max_num_pages = 1;
    public function __construct(array $args) {
        $GLOBALS['query_args'] = $args;
        $this->posts = array_values($GLOBALS['posts']);
        $this->found_posts = $GLOBALS['found_posts'] ?? count($this->posts);
    }
}
function __(string $text, string $domain = ''): string { return $text; }
function esc_html__(string $text, string $domain = ''): string { return $text; }
function absint(mixed $value): int { return abs((int) $value); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); }
function wp_unslash(mixed $value): mixed { return $value; }
function wp_json_encode(mixed $value, int $flags = 0): string|false { return json_encode($value, $flags); }
function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['options'][$key] ?? $default; }
function update_option(string $key, mixed $value, mixed ...$args): bool {
    ++$GLOBALS['option_writes'];
    if ($GLOBALS['write_fails']) { return false; }
    $GLOBALS['options'][$key] = $value;
    return true;
}
function delete_option(string $key): bool {
    if ($GLOBALS['write_fails']) { return false; }
    unset($GLOBALS['options'][$key]);
    return true;
}
function set_transient(string $key, mixed $value, int $ttl): bool { $GLOBALS['transients'][$key] = ['value' => $value, 'ttl' => $ttl]; return true; }
function get_transient(string $key): mixed { return $GLOBALS['transients'][$key]['value'] ?? false; }
function delete_transient(string $key): void { unset($GLOBALS['transients'][$key]); }
function current_user_can(string $capability): bool { return $GLOBALS['can_manage']; }
function get_current_user_id(): int { return $GLOBALS['user_id']; }
function check_admin_referer(string $action): void { if (! $GLOBALS['nonce_valid']) { throw new Admin_Stop('invalid nonce'); } }
function wp_die(string $message): never { throw new Admin_Stop($message); }
function wp_safe_redirect(string $url): never { $GLOBALS['redirect'] = $url; throw new Admin_Stop('redirect'); }
function add_query_arg(array|string $key, string $value, string $url = ''): string {
    if (is_array($key)) { $url = $value; $args = $key; } else { $args = [$key => $value]; }
    return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($args);
}
function admin_url(string $path = ''): string { return 'https://site.test/wp-admin/' . $path; }
function home_url(string $path = '/'): string { return 'https://site.test' . $path; }
function wp_parse_url(string $url, int $component = -1): mixed { return parse_url($url, $component); }
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }
function get_plugins(): array { return []; }
function get_post_field(string $key, int $id, string $context = 'display'): string { return (string) (get_post($id)?->$key ?? ''); }
function get_posts(array $args): array { return array_keys($GLOBALS['posts']); }
function get_post(int $id): ?WP_Post { return $GLOBALS['posts'][$id] ?? null; }
function get_post_types(array $args, string $output): array { return ['page' => 'page', 'post' => 'post', 'attachment' => 'attachment']; }
function get_permalink(int|WP_Post $post): string { return 'https://site.test/public-' . ($post instanceof WP_Post ? $post->ID : $post) . '/'; }
function get_page_template_slug(int|WP_Post $post): string { return ''; }
function get_the_title(int|WP_Post $post): string { return ($post instanceof WP_Post ? $post : get_post($post))?->post_title ?? ''; }
function get_post_type(int $id): string|false { return get_post($id)?->post_type ?? false; }
function get_post_type_object(string $type): object { return (object) ['labels' => (object) ['singular_name' => 'Page']]; }
function get_edit_post_link(WP_Post $post, string $context): string { return ''; }
function get_preview_post_link(WP_Post $post): string { return ''; }
function get_post_meta(int $id, string $key, bool $single = true): mixed { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta(int $id, string $key, mixed $value): bool {
    if (in_array($id, $GLOBALS['meta_fails'], true)) { return false; }
    $GLOBALS['meta'][$id][$key] = $value;
    return true;
}
function delete_post_meta(int $id, string $key): bool {
    if (in_array($id, $GLOBALS['meta_fails'], true)) { return false; }
    unset($GLOBALS['meta'][$id][$key]);
    return true;
}
final class Ask_First_Analytics_Settings {
    public const OPTION_NAME = 'settings';
    public const PAGE_SLUG = 'ask-first-analytics';
    public static function get_stored_settings(): array { return $GLOBALS['options'][self::OPTION_NAME] ?? $GLOBALS['settings']; }
    public static function get_effective_settings(): array { return self::get_stored_settings(); }
}
final class Ask_First_Analytics_Admin_Page {
    public static function url(string $tab, array $args = []): string {
        return add_query_arg(['page' => 'ask-first-analytics', 'tab' => $tab] + $args, admin_url('options-general.php'));
    }
}
final class Ask_First_Analytics_Site_Check {
    public static function pause_codes(array $settings): array { return $GLOBALS['pause']; }
    public static function site_wide_findings(): array { return $GLOBALS['site_wide']; }
    public static function request_recheck(): void { ++$GLOBALS['rechecks']; }
    public static function purge_page_caches(): void {}
}
final class Ask_First_Analytics_Page_Policy {
    public static function reset_cache(): void {}
    public static function reasons_for_post(int $id, array $settings): array {
        $reasons = $GLOBALS['policy_reasons'][$id] ?? [];
        if (in_array($id, $settings['excluded_page_ids'], true)) { $reasons[] = 'excluded_page_id'; }
        return $reasons;
    }
}
final class Ask_First_Analytics_Healthcare {
    public const META_KEY = 'healthcare_review';
    public const SERVICE_META_KEY = 'service_page';
    public const CONFIRMED_OPTION = 'confirmed_findings';
    public static function approved_posts(): array { return $GLOBALS['pages']; }
    public static function reviewed_ids(): array { return array_keys($GLOBALS['reviews']); }
    public static function is_approved(int $id): bool { return 'approved' === ($GLOBALS['reviews'][$id] ?? ''); }
    public static function payload(int $id): array { return ['page_title' => 'Public page ' . $id]; }
    public static function site_confirmations(): array { return get_option(self::CONFIRMED_OPTION, []); }
    public static function findings(int $id): array {
        return array_values(array_filter($GLOBALS['findings'][$id] ?? [], static fn (array $finding): bool
            => ! isset(self::site_confirmations()[Ask_First_Analytics_Signals::signature($finding)])));
    }
    public static function fingerprint(int $id): string { return 'content-' . $id; }
    public static function rendered_check(int $id): array { return 10 === $id ? ['fingerprint' => 'content-10'] : []; }
    public static function is_service_page(int $id): bool { return '1' === get_post_meta($id, self::SERVICE_META_KEY); }
    public static function review_for_post(int $id): array {
        return ['status' => $GLOBALS['reviews'][$id] ?? 'unreviewed', 'reviewed_at' => '', 'confirmed' => $GLOBALS['confirmed'][$id] ?? [],
            'content_changed' => in_array($id, $GLOBALS['edited'], true), 'new_findings' => []];
    }
    public static function needs_look(array $review): bool { return 'approved' === $review['status'] && ($review['content_changed'] || [] !== $review['new_findings']); }
    public static function approve_post(int $id, ?array $seen = null): bool {
        $signatures = array_map([Ask_First_Analytics_Signals::class, 'signature'], self::findings($id));
        $blocked = array_filter(self::findings($id), static fn (array $finding): bool => 'block' === Ask_First_Analytics_Signals::tier($finding['code']));
        if (! current_user_can('manage_options') || [] !== $blocked || [] !== array_diff($signatures, $seen ?? [])
            || [] !== Ask_First_Analytics_Page_Policy::reasons_for_post($id, Ask_First_Analytics_Settings::get_stored_settings())) { return false; }
        if (! update_post_meta($id, self::META_KEY, ['fingerprint' => 'approved'])) { return false; }
        $GLOBALS['reviews'][$id] = 'approved';
        $GLOBALS['confirmed'][$id] = $signatures;
        return true;
    }
    public static function revoke_post(int $id): void {
        if (delete_post_meta($id, self::META_KEY)) { unset($GLOBALS['reviews'][$id]); }
    }
}
require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-signals.php';
require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-verification.php';
require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-content-inventory.php';
$count = 0;
$GLOBALS['option_writes'] = 0;
function check(bool $value, string $message): void {
    global $count;
    ++$count;
    if (! $value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
function run_handler(callable $handler): string {
    try { $handler(); } catch (Admin_Stop $stop) { return $stop->getMessage(); }
    throw new RuntimeException('Admin handler did not terminate.');
}
function group_ids(array $request = []): array {
    return array_map(static fn (array $items): array => array_column($items, 'id'), Ask_First_Analytics_Content_Inventory::query($request)['groups']);
}
check(['changed' => [70], 'ready' => [30], 'look' => [50, 60], 'included' => [10], 'off' => [20, 40]] === group_ids(), 'Every page appears once, under the decision it needs.');
$edited = Ask_First_Analytics_Content_Inventory::query()['groups']['changed'][0];
check('Public page 70' === $edited['reported_as'] && in_array('The page was edited.', $edited['reasons'], true), 'An edited page says why it is listed and that it still counts.');
$GLOBALS['site_wide'] = [['code' => 'search_form', 'detail' => '']];
$inventory = Ask_First_Analytics_Content_Inventory::query();
check([30, 60] === array_column($inventory['groups']['ready'], 'id'), 'Something on every page is asked once, not on every row.');
check($GLOBALS['site_wide'] === $inventory['site_wide'], 'The site-wide question lists what was found.');
$GLOBALS['found_posts'] = 501;
check(Ask_First_Analytics_Content_Inventory::query()['capped'], 'The page list warns when it is cut off.');
unset($GLOBALS['found_posts']);
$GLOBALS['settings']['healthcare_mode'] = false;
check(['changed' => [], 'ready' => [], 'look' => [], 'included' => [10, 30, 40, 50, 60, 70], 'off' => [20]] === group_ids(), 'General sites include everything except exclusions.');
$GLOBALS['settings']['healthcare_mode'] = true;
$_POST = ['findings' => ['search_form:', 'form_content:web-form']];
$GLOBALS['site_wide'][] = ['code' => 'form_content', 'detail' => 'web form'];
check('redirect' === run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_site_wide']), 'A site-wide confirmation returns to the page list.');
check(['search_form:'] === array_keys(Ask_First_Analytics_Healthcare::site_confirmations()), 'Only findings the owner may accept are confirmed for the site.');
$GLOBALS['site_wide'] = [];
$GLOBALS['options'] = [];
$_POST = [];
$settings = $GLOBALS['settings'];
$receipt = ['schema' => 'afa-site-acceptance-v1', 'status' => 'passed', 'plugin_version' => ASK_FIRST_ANALYTICS_VERSION,
    'measurement_id' => 'G-TEST', 'site_origin' => 'https://site.test', 'captured_at' => gmdate('c'),
    'context_hash' => Ask_First_Analytics_Verification::context_hash($settings),
    'approved_paths' => ['/public-10/'], 'sensitive_paths' => ['/patient/'],
    'checks' => array_fill_keys(['unknown', 'denied', 'approved_payload', 'sensitive', 'withdrawal', 'history'], true)];
$input = ['network_receipt' => json_encode($receipt), 'checks' => array_fill_keys(array_keys(Ask_First_Analytics_Verification::CHECKS), '1'),
    'ga_property_id' => '12345', 'ga_stream_id' => '67890', 'evidence_reference' => 'technical-review.json', 'legal_reference' => 'risk-review'];
$bad = $input; $bad['ga_stream_id'] = ''; $bad['checks']['signals_off'] = '';
$bad_receipt = $receipt; $bad_receipt['raw_requests'] = ['patient' => 'NEVER-RETAIN-REQUEST'];
$bad_receipt['checks']['raw_body'] = 'NEVER-RETAIN-REQUEST'; $bad['network_receipt'] = json_encode($bad_receipt);
$result = Ask_First_Analytics_Verification::process_record($bad, $settings);
check('partial' === $result['status'], 'Invalid review is not saved.');
check(! isset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]), 'Failed review leaves the evidence option untouched.');
$stored = $GLOBALS['transients']['afa_verification_feedback_7'];
check(300 === $stored['ttl'], 'Failed inputs expire after five minutes.');
check(! str_contains(json_encode($stored['value']), 'NEVER-RETAIN-REQUEST'), 'Raw receipt extras never enter recovery storage.');
$GLOBALS['user_id'] = 8;
check([] === Ask_First_Analytics_Verification::consume_feedback(), 'A different administrator cannot consume the failed form.');
$GLOBALS['user_id'] = 7;
$feedback = Ask_First_Analytics_Verification::consume_feedback();
check('technical-review.json' === $feedback['input']['evidence_reference'] && '1' === $feedback['input']['checks']['legal_review_done'], 'Review fields and completed checks survive validation failure.');
check(isset($feedback['field_errors']['ga_stream_id'], $feedback['field_errors']['checks']), 'Validation errors identify the editable field and checklist.');
check([] === Ask_First_Analytics_Verification::consume_feedback(), 'Recovery feedback is consumed once.');
$oversized = $input; $oversized['network_receipt'] = str_repeat('x', 65537);
Ask_First_Analytics_Verification::process_record($oversized, $settings);
$feedback = Ask_First_Analytics_Verification::consume_feedback();
check('' === $feedback['input']['network_receipt'] && str_contains($feedback['errors'][0], '64 KiB'), 'Oversized receipt is rejected with correction guidance and is not retained.');
$malformed = $input; $malformed['network_receipt'] = '{NEVER-RETAIN-REQUEST';
Ask_First_Analytics_Verification::process_record($malformed, $settings);
check('' === Ask_First_Analytics_Verification::consume_feedback()['input']['network_receipt'], 'Malformed receipt text is not retained.');
$GLOBALS['pause'] = ['site_check_overdue'];
$result = Ask_First_Analytics_Verification::process_record($input, $settings);
check(isset($result['field_errors']['scan']), 'An overdue page check is named instead of accepting the review.');
$GLOBALS['pause'] = [];
$GLOBALS['write_fails'] = true;
$result = Ask_First_Analytics_Verification::process_record($input, $settings);
check('partial' === $result['status'] && isset($result['field_errors']['save']), 'A failed database write cannot produce a saved-review confirmation.');
check(! isset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]), 'Database failure does not create an invalid verification record.');
$GLOBALS['write_fails'] = false;
$_POST = $bad;
check('redirect' === run_handler([Ask_First_Analytics_Verification::class, 'handle_record']), 'Invalid submitted review redirects back to the form.');
check(str_contains($GLOBALS['redirect'], 'tab=advanced&afa_review=failed'), 'Failed submission returns to verification with a safe query flag.');
$_POST = $input;
check('redirect' === run_handler([Ask_First_Analytics_Verification::class, 'handle_record']), 'Valid review redirects after save.');
check(str_contains($GLOBALS['redirect'], 'afa_review=saved'), 'Successful save has an explicit confirmation state.');
check([] === Ask_First_Analytics_Verification::consume_feedback(), 'A successful save clears earlier recovery feedback.');
$saved = $GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME];
$GLOBALS['nonce_valid'] = false;
check('invalid nonce' === run_handler([Ask_First_Analytics_Verification::class, 'handle_clear']), 'Evidence removal requires the action nonce.');
check($saved === $GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME], 'Invalid nonce does not remove a review.');
$GLOBALS['nonce_valid'] = true;
$GLOBALS['can_manage'] = false;
check(str_contains(run_handler([Ask_First_Analytics_Verification::class, 'handle_record']), 'permission'), 'Evidence recording denies non-administrators before processing input.');
check('partial' === Ask_First_Analytics_Verification::process_record($input, $settings)['status'], 'The factored review operation keeps its own capability guard.');
check('partial' === Ask_First_Analytics_Verification::process_clear()['status'], 'The factored invalidation operation also denies non-administrators.');
check($saved === $GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME], 'Unauthorized invalidation preserves the existing review.');
$GLOBALS['can_manage'] = true;
$GLOBALS['write_fails'] = true;
run_handler([Ask_First_Analytics_Verification::class, 'handle_clear']);
check(str_contains($GLOBALS['redirect'], 'afa_review=failed'), 'A failed database delete cannot redirect to a successful invalidation notice.');
check($saved === $GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME], 'Failed deletion leaves the saved review present.');
$feedback = Ask_First_Analytics_Verification::consume_feedback();
check('clear' === $feedback['action'] && isset($feedback['field_errors']['clear']), 'Failed invalidation feedback identifies the failed maintenance action.');
check(str_contains($feedback['errors'][0], 'Turn off collection in Setup') && str_contains($feedback['errors'][0], 'purge site caches'), 'Failed invalidation gives an immediate collection-stop and cache recovery task.');
$GLOBALS['write_fails'] = false;
run_handler([Ask_First_Analytics_Verification::class, 'handle_clear']);
check(! isset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]) && str_contains($GLOBALS['redirect'], 'afa_review=cleared'), 'Clear removes the record and confirms the result.');
check([] === Ask_First_Analytics_Verification::consume_feedback(), 'Successful invalidation clears stale maintenance feedback.');
check('cleared' === Ask_First_Analytics_Verification::process_clear()['status'], 'Invalidating an already absent record remains a safe successful operation.');
$result = Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [30, 40, 20, 50]);
check(1 === $result['succeeded'] && 3 === $result['failed'] && [40, 20, 50] === $result['failed_ids'], 'Bulk approval reports saved approvals and each rejected selection accurately.');
$errors = implode(' ', $result['errors']);
check(str_contains($errors, 'has a form') && str_contains($errors, 'kept-off path') && str_contains($errors, 'Something new was found'), 'Approval failures give concrete reasons.');
check(! isset($GLOBALS['meta'][40][Ask_First_Analytics_Healthcare::META_KEY]), 'Bulk approval does not bypass content exclusions.');
check(1 === $GLOBALS['rechecks'], 'A newly included page is checked right away.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [50], [50 => 'provider_link:jane'])['succeeded'], 'The owner can accept a finding that was shown to them.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [40], [40 => 'form_content:web-form'])['failed'], 'A form cannot be accepted, even when it was shown.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('service', [30])['succeeded'] && Ask_First_Analytics_Healthcare::is_service_page(30), 'Pages can be marked as service pages.');
$GLOBALS['settings']['service_pages'] = 'exclude';
check(in_array(30, group_ids()['off'], true), 'The service-page setting moves marked pages to kept off.');
$GLOBALS['settings']['service_pages'] = 'allow';
Ask_First_Analytics_Content_Inventory::apply_bulk_action('not_service', [30]);
check(! Ask_First_Analytics_Healthcare::is_service_page(30), 'The service-page mark can be removed.');
$GLOBALS['options'][Ask_First_Analytics_Settings::OPTION_NAME] = $settings;
$writes = $GLOBALS['option_writes'];
$result = Ask_First_Analytics_Content_Inventory::apply_bulk_action('exclude', [10, 30, 999]);
check(2 === $result['succeeded'] && 1 === $result['failed'], 'Exclusion reports deleted selections as failures.');
check([10, 30] === $GLOBALS['options']['settings']['excluded_page_ids'], 'Only existing inventory content receives direct exclusions.');
check(1 === $GLOBALS['option_writes'] - $writes, 'One bulk exclusion writes settings once, preserving one consent-revision transition.');
$GLOBALS['write_fails'] = true;
$result = Ask_First_Analytics_Content_Inventory::apply_bulk_action('include', [10, 30]);
check(0 === $result['succeeded'] && 2 === $result['failed'], 'Failed settings writes are not described as removed exclusions.');
$GLOBALS['write_fails'] = false;
check(2 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('include', [10, 30])['succeeded'], 'Direct exclusion removal verifies actual stored state.');
$GLOBALS['meta_fails'] = [50];
$GLOBALS['meta'][50][Ask_First_Analytics_Healthcare::META_KEY] = ['fingerprint' => 'prior'];
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('revoke', [50])['failed'], 'A failed approval revocation is not called complete.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('revoke', [30])['succeeded'], 'Successful revocation handles WordPress empty-string metadata.');
check([] !== Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [])['errors'], 'Empty selections receive an actionable message.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('unknown', [30])['failed'], 'Unknown actions cannot silently succeed.');
check(501 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('exclude', range(1, 501))['failed'], 'An oversized bulk action changes no content.');
$GLOBALS['reviews'] = [10 => 'approved', 20 => 'stale'];
$GLOBALS['posts'][30]->post_title = '=HYPERLINK("https://example.com")';
$key = array_column(Ask_First_Analytics_Content_Inventory::page_key(), null, 0);
check(['Public page 10', 'Public information', 'https://site.test/public-10/', 'Yes'] === $key['Public page 10'], 'The lookup joins the neutral name to the title and address.');
check('No' === $key['Public page 20'][3], 'The lookup keeps pages that no longer count.');
check("'=HYPERLINK" === substr($key['Public page 30'][1], 0, 11), 'A title cannot run as a spreadsheet formula.');
$_POST = ['bulk_operation' => 'approve', 'content_ids' => [40], 'return_to' => 'setup'];
run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']);
check(str_contains($GLOBALS['redirect'], 'tab=setup&step=pages'), 'During setup, page decisions return to the same step.');
unset($_POST['return_to']);
run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']);
check(str_contains($GLOBALS['redirect'], 'tab=pages'), 'Bulk actions return to the page list.');
$GLOBALS['user_id'] = 8;
check([] === Ask_First_Analytics_Content_Inventory::consume_feedback(), 'Bulk outcomes are private to the submitting administrator.');
$GLOBALS['user_id'] = 7;
check(1 === Ask_First_Analytics_Content_Inventory::consume_feedback()['failed'], 'Bulk feedback includes the actual failure count.');
check([] === Ask_First_Analytics_Content_Inventory::consume_feedback(), 'Bulk outcome feedback is consumed once.');
$GLOBALS['nonce_valid'] = false;
check('invalid nonce' === run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']), 'Bulk content actions retain nonce protection.');
$GLOBALS['nonce_valid'] = true;
$GLOBALS['can_manage'] = false;
check(str_contains(run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']), 'permission'), 'Bulk handlers retain the administrator capability guard.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('exclude', [10])['failed'], 'The factored bulk operation also denies non-administrators.');
check(str_contains(run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_page_key']), 'permission'), 'The lookup download requires an administrator.');
$GLOBALS['can_manage'] = true;
$GLOBALS['nonce_valid'] = false;
check('invalid nonce' === run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_page_key']), 'The lookup download requires a nonce.');
fwrite(STDOUT, "Ask First Analytics admin actions passed ($count).\n");
