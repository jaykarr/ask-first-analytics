<?php
/**
 * Dependency-free contracts for diagnostics, suggestions, and revisions.
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

function absint(mixed $value): int
{
    return abs((int) $value);
}

function wp_json_encode(mixed $value): string|false
{
    return json_encode($value);
}

function sanitize_text_field(string $value): string
{
    return trim(strip_tags($value));
}

function get_option(string $name, mixed $default = false): mixed
{
    return $default;
}

function get_post_field(string $field, int $post_id): string
{
    return '';
}

require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-consent-revision.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-diagnostics.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-content-inventory.php';

/** @param mixed $actual */
function afa_assert(bool $condition, string $message, mixed $actual = null): void
{
    if ($condition) {
        return;
    }

    fwrite(STDERR, "FAIL: {$message}\n");

    if (null !== $actual) {
        fwrite(STDERR, var_export($actual, true) . "\n");
    }

    exit(1);
}

$contract = [
    'consent_contract_revision' => 2,
    'measurement_id' => 'G-ORIGINAL',
    'banner_description' => '',
    'grant_button_label' => '',
    'deny_button_label'  => '',
    'privacy_policy_url' => 'https://site.test/privacy/',
    'exclude_logged_in' => true,
    'excluded_page_ids' => [10],
    'excluded_path_prefixes' => ['/apply'],
    'excluded_post_types' => [],
    'sensitive_block_names' => [],
];

$more_protective = $contract;
$more_protective['excluded_page_ids'][] = 20;
afa_assert(
    [] === Ask_First_Analytics_Consent_Revision::change_reasons($contract, $more_protective),
    'Adding a protective exclusion must not renew existing choices.'
);

$less_protective = $contract;
$less_protective['excluded_page_ids'] = [];
$reasons = Ask_First_Analytics_Consent_Revision::change_reasons($contract, $less_protective);
afa_assert(in_array('A page exclusion was removed', $reasons, true), 'Removing an exclusion must renew choices.', $reasons);

$different_destination = $contract;
$different_destination['measurement_id'] = 'G-NEWPROPERTY';
$reasons = Ask_First_Analytics_Consent_Revision::change_reasons($contract, $different_destination);
afa_assert(in_array('Analytics destination changed', $reasons, true), 'Changing the GA destination must renew choices.', $reasons);

$stored_contract = array_merge(
    $contract,
    [
        'consent_version' => 4,
        'consent_contract_hash' => 'existing-baseline',
        'privacy_policy_content_hash' => 'policy-baseline',
        'consent_revision_history' => [],
    ]
);
$renewed = Ask_First_Analytics_Consent_Revision::filter_option_update(
    array_merge($stored_contract, ['measurement_id' => 'G-NEWPROPERTY']),
    $stored_contract
);
afa_assert(5 === $renewed['consent_version'], 'A material change must increment the stored generation.', $renewed);
afa_assert('Analytics destination changed' === $renewed['consent_revision_reason'], 'The renewal reason must be recorded.', $renewed);

$protected = Ask_First_Analytics_Consent_Revision::filter_option_update(
    array_merge($stored_contract, ['excluded_page_ids' => [10, 20]]),
    $stored_contract
);
afa_assert(4 === $protected['consent_version'], 'A more-protective exclusion must preserve the stored generation.', $protected);

$afa_config_only = '<script id="ask-first-analytics-config" type="application/json">{"measurementId":"G-TEST","url":"https://googletagmanager.com/gtag/js"}</script>';
$inspection = Ask_First_Analytics_Diagnostics::inspect_html($afa_config_only);
afa_assert(false === $inspection['competing_tag_observed'], 'The local configuration payload must not be reported as a competing active tag.', $inspection);
afa_assert(true === $inspection['afa_present'], 'The local configuration payload must be recognized as AFA present.', $inspection);
afa_assert('ask_first_analytics' === $inspection['source'], 'AFA source must be identified when AFA loader is present.', $inspection);
afa_assert(in_array('G-TEST', $inspection['ids'], true), 'The measurement ID inside AFA config must be extracted.', $inspection);

$site_kit_html = '<!-- snippet added by Site Kit --><script src="https://www.googletagmanager.com/gtag/js?id=G-SITEKIT"></script><script>gtag("config", "G-SITEKIT")</script>';
$inspection = Ask_First_Analytics_Diagnostics::inspect_html($site_kit_html);
afa_assert('site_kit' === $inspection['source'], 'A Site Kit marker must identify the tag source.', $inspection);
afa_assert(in_array('G-SITEKIT', $inspection['ids'], true), 'The rendered measurement ID must be extracted.', $inspection);

$content_html = '<script>gtag("config", "G-INPAGE")</script>';
$inspection = Ask_First_Analytics_Diagnostics::inspect_html($content_html, $content_html);
afa_assert('page_content' === $inspection['source'], 'Stored page-level code must be identified.', $inspection);

$suggestions = Ask_First_Analytics_Content_Inventory::suggestion_codes(
    'New client intake',
    '/apply/intake/',
    'templates/form.php',
    '<!-- wp:gravityforms/form --> <iframe src="https://calendly.com/example"></iframe>'
);

foreach (['sensitive_title_or_path', 'sensitive_template', 'external_form_or_portal', 'form_block'] as $expected) {
    afa_assert(in_array($expected, $suggestions, true), "Expected suggestion signal {$expected}.", $suggestions);
}

$ordinary_acf = Ask_First_Analytics_Content_Inventory::suggestion_codes(
    'About us',
    '/about/',
    '',
    '<!-- wp:acf/hero {"name":"acf/hero"} /-->'
);
afa_assert(! in_array('form_block', $ordinary_acf, true), 'Ordinary ACF blocks must not be treated as forms.', $ordinary_acf);

fwrite(STDOUT, "Ask First Analytics admin contracts passed.\n");
