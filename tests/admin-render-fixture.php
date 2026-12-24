<?php
/**
 * Render the real admin page against deterministic WordPress collaborator state.
 * This fixture verifies presentation; the policy suites verify eligibility rules.
 * Usage: php tests/admin-render-fixture.php 'state=first&tab=overview'
 */
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('ASK_FIRST_ANALYTICS_VERSION', '1.3.0');
define('ASK_FIRST_ANALYTICS_URL', 'https://admin.test/plugin/');
parse_str($argv[1] ?? '', $_GET);
$state = (string) ($_GET['state'] ?? 'first');
$configured = ! in_array($state, ['first', 'blocked'], true);
$has_pages = in_array($state, ['pages', 'checks', 'ready', 'active', 'stale', 'qualification', 'review_error', 'checks_error', 'review_expired', 'clear_error', 'excluded_approved'], true);
$checked = in_array($state, ['checks', 'ready', 'active', 'stale', 'qualification', 'review_error', 'checks_error', 'review_expired', 'clear_error', 'excluded_approved'], true);
$verified = in_array($state, ['ready', 'active', 'review_expired', 'clear_error', 'excluded_approved'], true);
$enabled = in_array($state, ['active', 'stale', 'blocked', 'qualification'], true);
$general = 'general' === $state;

$GLOBALS['afa_fixture_settings'] = [
    'enabled' => $enabled, 'healthcare_mode' => ! $general,
    'measurement_id' => $configured ? 'G-UXTEST123' : '',
    'site_name' => 'Example Practice',
    'privacy_policy_url' => $configured ? 'https://admin.test/privacy/' : '',
    'excluded_page_ids' => [10], 'excluded_path_prefixes' => ['/patient'],
    'excluded_post_types' => [], 'sensitive_block_names' => [], 'exclude_logged_in' => true,
    'banner_description' => '', 'grant_button_label' => '', 'deny_button_label' => '',
    'prompt_variant' => 'banner', 'fallback_position' => 'bottom-right',
    'consent_version' => 1, 'consent_revision_updated_at' => '2026-10-13T14:00:00Z',
    'consent_revision_reason' => '', 'consent_revision_history' => [],
];
$record = $verified ? [
    'ga_property_id' => '123456789', 'ga_stream_id' => '987654321',
    'evidence_reference' => 'Restricted evidence folder 2026-10-13',
    'legal_reference' => 'Site risk review 2026-10-13',
    'reviewed_at' => '2026-10-13T14:00:00Z', 'reviewed_by' => 1,
    'network_receipt' => ['schema' => 'afa-site-acceptance-v1', 'status' => 'passed'],
] : [];
$verification_status = $verified ? 'verified' : ('stale' === $state ? 'stale' : 'not_assessed');
$blockers = [];
if (! $configured) { $blockers[] = 'A GA4 measurement ID and Privacy Policy URL are required.'; }
if (! $general && ! $checked) { $blockers[] = 'A current complete initial HTML scan is required in healthcare mode.'; }
if (! $general && ! $verified && 'qualification' !== $state) { $blockers[] = 'A current site verification record is required.'; }
$GLOBALS['afa_fixture_report'] = [
    'enabled' => $enabled, 'ready' => [] === $blockers, 'blockers' => $blockers,
    'source_blockers' => [], 'environment' => 'qualification' === $state ? 'staging' : 'production',
    'qualification_mode' => 'qualification' === $state,
    'measurement_id' => $GLOBALS['afa_fixture_settings']['measurement_id'],
    'site_kit' => ['installed' => false, 'active' => false, 'use_snippet' => false, 'measurement_id' => '', 'measurement_matches' => null],
    'last_scan' => $checked ? [
        'scanned_at' => '2026-10-13T14:00:00Z', 'complete' => true,
        'pages' => [['url' => 'https://admin.test/about/', 'status' => 'checked', 'source' => 'ask_first_analytics', 'afa_present' => true, 'ids' => ['G-UXTEST123']]],
    ] : [],
    'scan_status' => $checked ? 'checked' : 'not_assessed', 'candidate_plugins' => [],
    'verification' => ['status' => $verification_status, 'record' => $record],
];
$GLOBALS['afa_fixture_approved_count'] = $has_pages ? 2 : 0;
$GLOBALS['afa_fixture_state'] = $state;

function __(string $value, string $domain = ''): string { return $value; }
function _n(string $single, string $plural, int $count, string $domain = ''): string { return 1 === $count ? $single : $plural; }
function esc_html(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_attr(mixed $value): string { return esc_html($value); }
function esc_url(mixed $value): string { return esc_html($value); }
function esc_textarea(mixed $value): string { return esc_html($value); }
function esc_html__(string $value, string $domain = ''): string { return esc_html($value); }
function esc_attr__(string $value, string $domain = ''): string { return esc_attr($value); }
function esc_html_e(string $value, string $domain = ''): void { echo esc_html($value); }
function esc_attr_e(string $value, string $domain = ''): void { echo esc_attr($value); }
function checked(mixed $value, mixed $other = true, bool $echo = true): string { $text = $value == $other ? ' checked="checked"' : ''; if ($echo) { echo $text; } return $text; }
function selected(mixed $value, mixed $other = true, bool $echo = true): string { $text = $value == $other ? ' selected="selected"' : ''; if ($echo) { echo $text; } return $text; }
function disabled(mixed $value, mixed $other = true, bool $echo = true): string { $text = $value == $other ? ' disabled="disabled"' : ''; if ($echo) { echo $text; } return $text; }
function absint(mixed $value): int { return abs((int) $value); }
function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)) ?? ''; }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function wp_unslash(mixed $value): mixed { return is_string($value) ? stripslashes($value) : $value; }
function wp_kses_post(string $value): string { return $value; }
function wp_json_encode(mixed $value, int $flags = 0): string|false { return json_encode($value, $flags); }
function wp_parse_url(string $value, int $component = -1): mixed { return parse_url($value, $component); }
function wp_date(string $format, int $timestamp): string { return gmdate($format, $timestamp); }
function current_user_can(string $capability): bool { return true; }
function wp_die(string $message): never { throw new RuntimeException($message); }
function get_bloginfo(string $field): string { return 'Example Practice'; }
function get_privacy_policy_url(): string { return ''; }
function get_current_user_id(): int { return 1; }
function get_option(string $key, mixed $default = false): mixed { return ['date_format' => 'M j, Y', 'time_format' => 'g:i a'][$key] ?? $default; }
function admin_url(string $path = ''): string { return 'https://admin.test/wp-admin/' . $path; }
function home_url(string $path = ''): string { return 'https://admin.test' . $path; }
function add_query_arg(array $values, string $url): string { return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($values); }
function settings_errors(string $key): void {}
function settings_fields(string $group): void { echo '<input type="hidden" name="option_page" value="' . esc_attr($group) . '"><input type="hidden" name="_wpnonce" value="fixture">'; }
function wp_nonce_field(string $action): void { echo '<input type="hidden" name="_wpnonce" value="fixture">'; }
function submit_button(string $label): void { echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html($label) . '</button></p>'; }
function get_post_types(array $args, string $output): array {
    $types = ['page' => (object) ['name' => 'page', 'labels' => (object) ['name' => 'Pages']], 'post' => (object) ['name' => 'post', 'labels' => (object) ['name' => 'Posts']]];
    return 'objects' === $output ? $types : array_combine(array_keys($types), array_keys($types));
}
function paginate_links(array $args): string { return ''; }

final class Ask_First_Analytics_Settings {
    public const OPTION_NAME = 'ask_first_analytics_settings';
    public const OPTION_GROUP = 'ask_first_analytics';
    public const PAGE_SLUG = 'ask-first-analytics';
    public static function get_stored_settings(): array { return $GLOBALS['afa_fixture_settings']; }
    public static function get_effective_settings(): array { return self::get_stored_settings(); }
    public static function is_valid_measurement_id(string $value): bool { return 1 === preg_match('/^G-[A-Z0-9]+$/', $value); }
}
final class Ask_First_Analytics_Diagnostics {
    public static function configuration_report(array $settings): array { return $GLOBALS['afa_fixture_report']; }
}
final class Ask_First_Analytics_Healthcare {
    public static function approved_posts(): array { return array_slice([['id' => 8], ['id' => 11]], 0, $GLOBALS['afa_fixture_approved_count']); }
}
final class Ask_First_Analytics_Page_Policy {
    public static function reasons_for_post(int $post_id, array $settings): array {
        return 'excluded_approved' === $GLOBALS['afa_fixture_state'] ? ['excluded_post_type'] : [];
    }
}
final class Ask_First_Analytics_Verification {
    public const CHECKS = [
        'enhanced_measurement_off' => 'Enhanced measurement, including history, forms, searches, links, downloads, videos and scrolls, is off.',
        'signals_off' => 'Google Signals and granular location/device collection are disabled.',
        'advertising_off' => 'Advertising links, audiences, personalization and advertising data sharing are disabled.',
        'user_data_off' => 'User-ID, user-provided data, patient identifiers and cross-domain patient-system links are absent.',
        'sole_tag_source' => 'All other analytics/tag sources have been removed and runtime requests reviewed.',
        'patient_integrations_reviewed' => 'Patient sessions, forms, confirmations, dynamic content and return navigation have been tested.',
        'site_tests_reviewed' => 'Real-tag evidence and additional site tests (authentication, caches, cross-tab, back/forward and storage failure) were reviewed.',
        'legal_review_done' => 'The eligible pages, actual disclosures, Google terms, privacy notice and applicable privacy obligations were reviewed.',
    ];
    public static function report(array $settings): array { return $GLOBALS['afa_fixture_report']['verification']; }
    public static function qualification_mode(): bool { return 'qualification' === $GLOBALS['afa_fixture_state']; }
    public static function consume_feedback(): array {
        if ('clear_error' === $GLOBALS['afa_fixture_state']) {
            return ['action' => 'clear', 'errors' => ['The stored review could not be removed.'], 'field_errors' => []];
        }
        if (! in_array($GLOBALS['afa_fixture_state'], ['review_error', 'checks_error'], true)) { return []; }
        $check_error = 'checks_error' === $GLOBALS['afa_fixture_state'];
        return [
            'input' => ['ga_property_id' => '123456789', 'ga_stream_id' => '987654321',
                'evidence_reference' => 'Evidence entered before validation', 'legal_reference' => 'Risk review retained',
                'network_receipt' => '{"status":"draft"}', 'checks' => ['signals_off' => '1']],
            'errors' => $check_error ? ['Confirm each review statement before saving.'] : ['The acceptance receipt does not match this site.'],
            'field_errors' => $check_error ? ['checks' => ['Enhanced measurement review is missing.']] : ['network_receipt' => ['The acceptance receipt does not match this site.']],
        ];
    }
}
final class Ask_First_Analytics_Content_Inventory {
    public static function bulk_feedback(): array {
        return 'bulk_error' === $GLOBALS['afa_fixture_state'] ? [
            'operation' => 'approve', 'selected' => 3, 'succeeded' => 2, 'failed' => 1,
            'failed_ids' => [10], 'errors' => ['Patient intake (#10): Form content must stay excluded.'],
        ] : [];
    }
    public static function query(array $request): array {
        $rows = [
            [7, 'About us', 'unreviewed', false],
            [8, 'Accessibility', 'approved', false],
            [9, 'Practice news', 'stale', false],
            [10, 'Patient intake', 'unreviewed', true],
        ];
        $items = [];
        foreach ($rows as [$id, $title, $review, $blocked]) {
            $approved = 'approved' === $review && $GLOBALS['afa_fixture_approved_count'] > 0;
            $status = $approved ? 'approved' : ('approved' === $review ? 'unreviewed' : $review);
            $item = [
                'id' => $id, 'title' => $title, 'post_status' => 'publish', 'post_type' => 'page', 'post_type_label' => 'Page',
                'edit_url' => admin_url('post.php?post=' . $id . '&action=edit'),
                'preview_url' => home_url('/page-' . $id . '/'), 'url' => home_url('/page-' . $id . '/'),
                'excluded' => $blocked, 'suggested' => $blocked, 'reviewed' => false,
                'healthcare_approved' => $approved, 'healthcare_review' => ['status' => $status, 'reviewed_at' => 'stale' === $status ? '2026-09-01T14:00:00Z' : ''],
                'exclusion_reasons' => $blocked ? ['healthcare_form_content'] : [], 'suggestion_labels' => $blocked ? ['Patient form'] : [],
            ];
            $view = $request['inventory_view'] ?? 'all';
            if ('unreviewed' === $view && ('unreviewed' !== $status || $blocked)) { continue; }
            if ('approved' === $view && ! $approved) { continue; }
            if ('stale' === $view && 'stale' !== $status) { continue; }
            if (in_array($view, ['blocked', 'excluded', 'suggested'], true) && ! $blocked) { continue; }
            if ('allowed' === $view && $blocked) { continue; }
            $search = strtolower($request['s'] ?? '');
            if ('' !== $search && ! str_contains(strtolower($title), $search)) { continue; }
            $items[] = $item;
        }
        return ['items' => $items, 'total' => count($items), 'pages' => 1, 'page' => 1, 'capped' => false];
    }
}

require dirname(__DIR__) . '/includes/class-ask-first-analytics-admin-page.php';
$shell_css = file_get_contents(__DIR__ . '/fixtures/admin-wordpress-shell.css');
$admin_css = file_get_contents(dirname(__DIR__) . '/assets/admin.css');
$admin_js = file_get_contents(dirname(__DIR__) . '/assets/admin.js');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ask First Analytics — WordPress</title>
<style><?php echo $shell_css . "\n" . $admin_css; ?></style></head>
<body class="wp-admin"><header id="wpadminbar"><span>WordPress</span><span>Example Practice</span></header>
<aside id="adminmenu" aria-label="WordPress administration"><span>Dashboard</span><span>Posts</span><span>Pages</span><span>Plugins</span><strong>Settings</strong></aside>
<main id="wpbody-content"><?php Ask_First_Analytics_Admin_Page::render(); ?></main>
<script><?php echo $admin_js; ?></script></body></html>
