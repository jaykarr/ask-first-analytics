<?php
/** Dependency-free admin recovery, bulk-outcome and inventory-filter contracts. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ASK_FIRST_ANALYTICS_DIR', dirname(__DIR__) . '/');
define('ASK_FIRST_ANALYTICS_VERSION', '1.3.0');
$GLOBALS['options'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['can_manage'] = true;
$GLOBALS['user_id'] = 7;
$GLOBALS['nonce_valid'] = true;
$GLOBALS['redirect'] = '';
$GLOBALS['meta'] = [];
$GLOBALS['write_fails'] = false;
$GLOBALS['meta_fails'] = [];
$GLOBALS['scan'] = ['scan_status' => 'checked', 'source_blockers' => []];
$GLOBALS['policy_reasons'] = [20 => ['excluded_path']];
$GLOBALS['content_reasons'] = [40 => ['healthcare_form_content']];
$GLOBALS['reviews'] = [10 => 'approved', 20 => 'stale'];
$GLOBALS['pages'] = [['id' => 10, 'review' => ['current_fingerprint' => 'content-v1']]];
$GLOBALS['settings'] = ['healthcare_mode' => true, 'measurement_id' => 'G-TEST', 'excluded_page_ids' => [],
    'excluded_path_prefixes' => ['/patient'], 'excluded_post_types' => [], 'sensitive_block_names' => []];
final class Admin_Stop extends RuntimeException {}
final class WP_Post {
    public string $post_type = 'page';
    public string $post_status = 'publish';
    public string $post_content = '';
    public string $post_title = 'Public information';
    public function __construct(public int $ID) {}
}
$GLOBALS['posts'] = [];
foreach ([10, 20, 30, 40, 50] as $id) { $GLOBALS['posts'][$id] = new WP_Post($id); }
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
function get_post_field(string $key, int $id): string { return ''; }
function get_post(int $id): ?WP_Post { return $GLOBALS['posts'][$id] ?? null; }
function get_post_types(array $args, string $output): array { return ['page' => 'page', 'post' => 'post', 'attachment' => 'attachment']; }
function get_permalink(int|WP_Post $post): string { return 'https://site.test/public-' . ($post instanceof WP_Post ? $post->ID : $post) . '/'; }
function get_page_template_slug(int|WP_Post $post): string { return ''; }
function get_the_title(WP_Post $post): string { return $post->post_title; }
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
final class Ask_First_Analytics_Diagnostics {
    public static function configuration_report(array $settings): array { return $GLOBALS['scan']; }
}
final class Ask_First_Analytics_Page_Policy {
    public static function reasons_for_post(int $id, array $settings): array {
        $reasons = $GLOBALS['policy_reasons'][$id] ?? [];
        if (in_array($id, $settings['excluded_page_ids'], true)) { $reasons[] = 'excluded_page_id'; }
        if ($settings['healthcare_mode']) {
            $reasons = array_merge($reasons, Ask_First_Analytics_Healthcare::content_reasons($id));
            if (! Ask_First_Analytics_Healthcare::is_approved($id)) { $reasons[] = 'healthcare_page_review_required'; }
        }
        return $reasons;
    }
}
final class Ask_First_Analytics_Healthcare {
    public const META_KEY = 'healthcare_review';
    public static function approved_posts(): array { return $GLOBALS['pages']; }
    public static function content_reasons(int $id): array { return $GLOBALS['content_reasons'][$id] ?? []; }
    public static function review_for_post(int $id): array { return ['status' => $GLOBALS['reviews'][$id] ?? 'unreviewed']; }
    public static function is_approved(int $id): bool { return 'approved' === self::review_for_post($id)['status']; }
    public static function approve_post(int $id): bool {
        $settings = Ask_First_Analytics_Settings::get_stored_settings(); $settings['healthcare_mode'] = false;
        if (! current_user_can('manage_options') || [] !== self::content_reasons($id) || [] !== Ask_First_Analytics_Page_Policy::reasons_for_post($id, $settings)) { return false; }
        if (! update_post_meta($id, self::META_KEY, ['fingerprint' => 'approved'])) { return false; }
        $GLOBALS['reviews'][$id] = 'approved';
        return true;
    }
    public static function revoke_post(int $id): void {
        if (delete_post_meta($id, self::META_KEY)) { unset($GLOBALS['reviews'][$id]); }
    }
}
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
function inventory_ids(string $view): array { return array_column(Ask_First_Analytics_Content_Inventory::query(['inventory_view' => $view])['items'], 'id'); }
check([30, 50] === inventory_ids('unreviewed'), 'Needs review contains only unreviewed pages without hard exclusions.');
check([10] === inventory_ids('approved'), 'Approved view excludes unapproved and hard-blocked pages.');
check([20] === inventory_ids('stale'), 'Review again contains stale content reviews.');
check([20, 40] === inventory_ids('blocked'), 'Blocked view excludes pages whose only gate is an unfinished review.');
check([10, 20, 30, 40, 50] === inventory_ids('all'), 'All-pages inventory preserves each content state.');
check([20, 30, 40, 50] === inventory_ids('excluded'), 'Legacy exclusion view remains usable.');
check([10] === inventory_ids('allowed'), 'Legacy allowed view remains usable.');
check([40] === inventory_ids('suggested'), 'Suggestions remain explainable and filterable.');
$GLOBALS['found_posts'] = 501;
check(Ask_First_Analytics_Content_Inventory::query(['inventory_view' => 'unreviewed'])['capped'], 'New filtered views retain the 500-page cap warning.');
unset($GLOBALS['found_posts']);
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
$GLOBALS['scan'] = ['scan_status' => 'stale', 'source_blockers' => []];
$result = Ask_First_Analytics_Verification::process_record($input, $settings);
check(isset($result['field_errors']['scan']), 'Stale scan error leads to the scan task instead of accepting the review.');
$GLOBALS['scan'] = ['scan_status' => 'checked', 'source_blockers' => []];
$GLOBALS['write_fails'] = true;
$result = Ask_First_Analytics_Verification::process_record($input, $settings);
check('partial' === $result['status'] && isset($result['field_errors']['save']), 'A failed database write cannot produce a saved-review confirmation.');
check(! isset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]), 'Database failure does not create an invalid verification record.');
$GLOBALS['write_fails'] = false;
$_POST = $bad;
check('redirect' === run_handler([Ask_First_Analytics_Verification::class, 'handle_record']), 'Invalid submitted review redirects back to the form.');
check(str_contains($GLOBALS['redirect'], 'tab=verification&afa_review=failed'), 'Failed submission returns to verification with a safe query flag.');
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
$result = Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [30, 40, 20]);
check(1 === $result['succeeded'] && 2 === $result['failed'] && [40, 20] === $result['failed_ids'], 'Bulk approval reports saved approvals and each rejected selection accurately.');
check(str_contains(implode(' ', $result['errors']), 'form') && str_contains(implode(' ', $result['errors']), 'excluded path'), 'Approval failures give concrete content and rule reasons.');
check(! isset($GLOBALS['meta'][40][Ask_First_Analytics_Healthcare::META_KEY]), 'Bulk approval does not bypass content exclusions.');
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
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('reviewed', [30, 50])['failed'], 'Suggestion-review metadata write failures are reported.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('reconsider', [30])['succeeded'], 'Reconsider removes the suggestion-review marker.');
$GLOBALS['meta'][50][Ask_First_Analytics_Healthcare::META_KEY] = ['fingerprint' => 'prior'];
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('revoke', [50])['failed'], 'A failed approval revocation is not called complete.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('revoke', [30])['succeeded'], 'Successful revocation handles WordPress empty-string metadata.');
check([] !== Ask_First_Analytics_Content_Inventory::apply_bulk_action('approve', [])['errors'], 'Empty selections receive an actionable message.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('unknown', [30])['failed'], 'Unknown actions cannot silently succeed.');
check(501 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('exclude', range(1, 501))['failed'], 'An oversized bulk action changes no content.');
$_POST = ['bulk_operation' => 'approve', 'content_ids' => [40]];
run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']);
check(str_contains($GLOBALS['redirect'], 'tab=content'), 'Bulk actions return to the content task.');
$GLOBALS['user_id'] = 8;
check([] === Ask_First_Analytics_Content_Inventory::bulk_feedback(), 'Bulk outcomes are private to the submitting administrator.');
$GLOBALS['user_id'] = 7;
check(1 === Ask_First_Analytics_Content_Inventory::bulk_feedback()['failed'], 'Bulk feedback includes the actual failure count.');
check([] === Ask_First_Analytics_Content_Inventory::bulk_feedback(), 'Bulk outcome feedback is consumed once.');
$GLOBALS['nonce_valid'] = false;
check('invalid nonce' === run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']), 'Bulk content actions retain nonce protection.');
$GLOBALS['nonce_valid'] = true;
$GLOBALS['can_manage'] = false;
check(str_contains(run_handler([Ask_First_Analytics_Content_Inventory::class, 'handle_bulk_action']), 'permission'), 'Bulk handlers retain the administrator capability guard.');
check(1 === Ask_First_Analytics_Content_Inventory::apply_bulk_action('exclude', [10])['failed'], 'The factored bulk operation also denies non-administrators.');
fwrite(STDOUT, "Ask First Analytics admin actions passed ($count).\n");
