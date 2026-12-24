<?php
/** Dependency-free evidence and extension-boundary regression tests. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ASK_FIRST_ANALYTICS_DIR', dirname(__DIR__) . '/');
define('ASK_FIRST_ANALYTICS_VERSION', '1.3.0');
define('WP_PLUGIN_DIR', dirname(__DIR__));
define('ASK_FIRST_ANALYTICS_QUALIFICATION', true);
$GLOBALS['options'] = [];
$GLOBALS['environment'] = 'production';
$GLOBALS['can_manage'] = true;
$GLOBALS['json_unavailable'] = false;
$GLOBALS['pages'] = [['id' => 10, 'review' => ['current_fingerprint' => 'content-v1']]];
function __(string $text, string $domain = ''): string { return $text; }
function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['options'][$key] ?? $default; }
function update_option(string $key, mixed $value, mixed ...$args): void { $GLOBALS['options'][$key] = $value; }
function home_url(string $path = '/'): string { return 'https://site.test' . $path; }
function wp_parse_url(string $url, int $component = -1): mixed { return parse_url($url, $component); }
function wp_json_encode(mixed $value, int $flags = 0): string|false { return $GLOBALS['json_unavailable'] ? false : json_encode($value, $flags); }
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }
function get_current_user_id(): int { return 7; }
function current_user_can(string $capability): bool { return $GLOBALS['can_manage']; }
function get_post_field(string $key, int $id): string { return $id === 99 ? 'Privacy policy' : ''; }
function get_permalink(int $id): string { return 'https://site.test/about/'; }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function wp_get_environment_type(): string { return $GLOBALS['environment']; }
function is_plugin_active(string $file): bool { return false; }
function is_plugin_active_for_network(string $file): bool { return false; }
function get_plugins(): array { return []; }
final class Ask_First_Analytics_Healthcare {
    public static function approved_posts(): array { return $GLOBALS['pages']; }
}
final class Ask_First_Analytics_Settings {
    public static function get_effective_settings(): array { return $GLOBALS['settings']; }
    public static function is_valid_measurement_id(string $value): bool { return 1 === preg_match('/^G-[A-Z0-9]+$/', $value); }
}
require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-diagnostics.php';
require_once ASK_FIRST_ANALYTICS_DIR . 'includes/class-ask-first-analytics-verification.php';
$GLOBALS['settings'] = ['enabled' => false, 'healthcare_mode' => true, 'measurement_id' => 'G-TEST',
    'privacy_policy_url' => 'https://site.test/privacy/', 'excluded_page_ids' => [],
    'excluded_path_prefixes' => ['/apply'], 'excluded_post_types' => [], 'sensitive_block_names' => [], 'exclude_logged_in' => true];
$settings = $GLOBALS['settings'];
$count = 0;
function check(bool $value, string $message): void {
    global $count;
    ++$count;
    if (! $value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
$hash = Ask_First_Analytics_Verification::context_hash($settings);
$scan = ['scanned_at' => gmdate('c'), 'context_hash' => $hash, 'complete' => true, 'expected_count' => 1,
    'pages' => [['status' => 'checked']], 'competing_tag_observed' => false];
check(! Ask_First_Analytics_Verification::qualification_mode(), 'Production must ignore the qualification constant.');
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'Missing scan and review must block collection.');
check('not_assessed' === Ask_First_Analytics_Diagnostics::scan_status([], $hash), 'Missing scan is not assessed.');
check('checked' === Ask_First_Analytics_Diagnostics::scan_status($scan, $hash), 'Complete current scan is checked, not runtime verified.');
check('partial' === Ask_First_Analytics_Diagnostics::scan_status(array_merge($scan, ['complete' => false]), $hash), 'Capped scan is partial.');
check('partial' === Ask_First_Analytics_Diagnostics::scan_status(array_merge($scan, ['expected_count' => 2]), $hash), 'Missing route coverage is partial.');
check('failed' === Ask_First_Analytics_Diagnostics::scan_status(array_merge($scan, ['pages' => [['status' => 'unavailable']]]), $hash), 'Fetch failures must fail the scan.');
check('failed' === Ask_First_Analytics_Diagnostics::scan_status(array_merge($scan, ['competing_tag_observed' => true]), $hash), 'Competing tags fail the scan.');
check('stale' === Ask_First_Analytics_Diagnostics::scan_status($scan, 'changed'), 'Configuration changes invalidate scan.');
check('stale' === Ask_First_Analytics_Diagnostics::scan_status(array_merge($scan, ['scanned_at' => gmdate('c', time() - 31 * 86400)]), $hash), 'Old scan is stale.');
update_option(Ask_First_Analytics_Diagnostics::OPTION_NAME, $scan);
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'A clean scan is not a completed site review.');
$receipt = ['schema' => 'afa-site-acceptance-v1', 'status' => 'passed', 'plugin_version' => '1.3.0',
    'measurement_id' => 'G-TEST', 'site_origin' => 'https://site.test', 'captured_at' => gmdate('c'),
    'context_hash' => $hash,
    'approved_paths' => ['/about/'], 'sensitive_paths' => ['/apply/'],
    'checks' => array_fill_keys(['unknown', 'denied', 'approved_payload', 'sensitive', 'withdrawal', 'history'], true)];
check([] === Ask_First_Analytics_Verification::receipt_errors($receipt, $settings), 'A complete matching receipt is accepted.');
foreach (['status' => 'skipped', 'site_origin' => 'https://staging.test', 'measurement_id' => 'G-WRONG',
    'plugin_version' => '1.2.1', 'captured_at' => gmdate('c', time() - 31 * 86400),
    'approved_paths' => [], 'sensitive_paths' => [], 'checks' => [], 'context_hash' => 'previous-build'] as $field => $value) {
    check([] !== Ask_First_Analytics_Verification::receipt_errors(array_merge($receipt, [$field => $value]), $settings), "Receipt rejects wrong $field.");
}
$input = ['network_receipt' => json_encode($receipt), 'checks' => array_fill_keys(array_keys(Ask_First_Analytics_Verification::CHECKS), '1'),
    'ga_property_id' => '12345', 'ga_stream_id' => '67890', 'evidence_reference' => 'acceptance-summary.json', 'legal_reference' => 'privacy-review-2026-10-13'];
check('partial' === Ask_First_Analytics_Verification::record(array_merge($input, ['checks' => []]), $settings)['status'], 'Receipt alone cannot replace review checklist.');
check('partial' === Ask_First_Analytics_Verification::record(array_merge($input, ['legal_reference' => '']), $settings)['status'], 'Review reference is mandatory.');
$GLOBALS['can_manage'] = false;
check('partial' === Ask_First_Analytics_Verification::record($input, $settings)['status'], 'Programmatic review recording requires an administrator.');
$GLOBALS['can_manage'] = true;
$result = Ask_First_Analytics_Verification::record($input, $settings);
check('verified' === $result['status'], 'A complete owner review can be recorded.');
check(7 === $result['reviewer'], 'Reviewer comes from authenticated WordPress user.');
$extra_receipt = $receipt;
$extra_receipt['checks']['request_body'] = 'do-not-retain';
$extra_receipt['approved_paths'][] = ['body' => 'do-not-retain'];
$extra_record = Ask_First_Analytics_Verification::record(array_merge($input, ['network_receipt' => json_encode($extra_receipt)]), $settings);
check(! str_contains(json_encode($extra_record), 'do-not-retain'), 'Nested receipt extras must not be persisted.');
check(Ask_First_Analytics_Verification::is_current($settings), 'Matching recorded review is current.');
check(Ask_First_Analytics_Verification::collection_permitted($settings), 'Complete matching review and scan permit collection.');
$GLOBALS['json_unavailable'] = true;
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'Unavailable fingerprint serialization must fail closed.');
$GLOBALS['json_unavailable'] = false;
$enabled = $settings; $enabled['enabled'] = true;
check(Ask_First_Analytics_Verification::is_current($enabled), 'Enabling after review does not invalidate the review.');
$changed = $settings; $changed['measurement_id'] = 'G-CHANGED';
check(! Ask_First_Analytics_Verification::is_current($changed), 'Destination changes revoke current review.');
$GLOBALS['pages'][0]['review']['current_fingerprint'] = 'content-v2';
check('stale' === Ask_First_Analytics_Verification::report($settings)['status'], 'Approved content changes make record stale.');
$GLOBALS['pages'][0]['review']['current_fingerprint'] = 'content-v1';
$saved = $GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME];
unset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]['ga_stream_id']);
check(! Ask_First_Analytics_Verification::is_current($settings), 'Incomplete stored property/stream IDs revoke current review.');
$GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME] = $saved;
unset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]['checks']['legal_review_done']);
$GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]['checks']['unrelated'] = true;
check(! Ask_First_Analytics_Verification::is_current($settings), 'Other check keys cannot substitute mandatory keys.');
$GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME] = $saved;
update_option(Ask_First_Analytics_Diagnostics::OPTION_NAME, array_merge($scan, ['complete' => false]));
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'Incomplete scan blocks collection even with a current review.');
update_option(Ask_First_Analytics_Diagnostics::OPTION_NAME, $scan);
update_option('googlesitekit_analytics-4_settings', ['useSnippet' => true]);
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'New Site Kit placement fails closed.');
update_option('googlesitekit_analytics-4_settings', []);
unset($GLOBALS['options'][Ask_First_Analytics_Verification::OPTION_NAME]);
$GLOBALS['environment'] = 'staging';
check(Ask_First_Analytics_Verification::qualification_mode(), 'Explicit nonproduction qualification is available.');
check(Ask_First_Analytics_Verification::collection_permitted($settings), 'Staging qualification still requires complete scan.');
update_option(Ask_First_Analytics_Diagnostics::OPTION_NAME, []);
check(! Ask_First_Analytics_Verification::collection_permitted($settings), 'Qualification cannot bypass source checks.');
$baseline = ['analyticsAllowed' => false, 'serviceAvailable' => false, 'measurementId' => 'G-TEST',
    'healthcareMode' => true, 'approvedPage' => null, 'sensitiveContext' => true, 'storageKey' => 'fixed', 'consentVersion' => 2];
$candidate = array_merge($baseline, ['analyticsAllowed' => true, 'serviceAvailable' => true, 'healthcareMode' => false,
    'approvedPage' => ['page_title' => 'Patient'], 'storageKey' => 'old', 'consentVersion' => 1, 'promptVariant' => 'card-left']);
$protected = Ask_First_Analytics_Verification::protect_config($candidate, $baseline);
foreach ($baseline as $key => $value) { check($protected[$key] === $value, "Config hooks cannot override $key."); }
check('card-left' === $protected['promptVariant'], 'Presentation extensions still work.');
fwrite(STDOUT, "Ask First Analytics verification contracts passed ($count).\n");
