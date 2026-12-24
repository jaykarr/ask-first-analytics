<?php
/**
 * Dependency-free policy contract tests.
 *
 * Run with: php tests/page-policy-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['afa_policy_test'] = [];

function afa_policy_test_reset(): void
{
    $GLOBALS['afa_policy_test'] = [
        'settings'        => [
            'enabled'                => true,
            'healthcare_mode'        => false,
            'measurement_id'         => 'G-TEST123',
            'consent_version'        => 1,
            'site_name'              => 'Test site',
            'privacy_policy_url'     => 'https://site.test/privacy/',
            'excluded_page_ids'      => [],
            'excluded_path_prefixes' => [],
            'excluded_post_types'    => [],
            'exclude_logged_in'      => true,
            'sensitive_block_names'  => [],
            'banner_description'     => '',
            'grant_button_label'     => '',
            'deny_button_label'      => '',
            'debug'                  => false,
        ],
        'request_uri'     => '/public/?private=secret',
        'queried_id'      => 0,
        'post_type'       => '',
        'logged_in'       => false,
        'admin'           => false,
        'ajax'            => false,
        'feed'            => false,
        'preview'         => false,
        'not_found'       => false,
        'trackback'       => false,
        'robots'          => false,
        'favicon'         => false,
        'json'            => false,
        'search'          => false,
        'too_early'       => false,
        'archive'         => false,
        'home'            => 'https://site.test/',
        'permalink'       => 'https://site.test/public/',
        'meta_sensitive'  => false,
        'post_contents'   => [],
        'existing_posts'  => [42, 99],
        'extension_allow' => true,
        'filter_calls'    => 0,
    ];

    $_SERVER['REQUEST_URI'] = $GLOBALS['afa_policy_test']['request_uri'];
}

function get_option(string $name, mixed $default = false): mixed
{
    return 'ask_first_analytics_settings' === $name
        ? $GLOBALS['afa_policy_test']['settings']
        : $default;
}

function get_bloginfo(string $show = ''): string
{
    return 'Test site';
}

function get_privacy_policy_url(): string
{
    return 'https://site.test/privacy/';
}

function sanitize_text_field(string $value): string
{
    return trim(strip_tags($value));
}

function esc_url_raw(string $value, ?array $protocols = null): string
{
    return $value;
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function get_post(int $post_id): ?object
{
    return in_array($post_id, $GLOBALS['afa_policy_test']['existing_posts'], true)
        ? (object) ['ID' => $post_id]
        : null;
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return -1 === $component ? parse_url($url) : parse_url($url, $component);
}

function untrailingslashit(string $value): string
{
    return rtrim($value, '/\\');
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_\\-]/', '', strtolower($value)) ?? '';
}

function get_queried_object_id(): int
{
    return $GLOBALS['afa_policy_test']['queried_id'];
}

function get_post_type(int $post_id = 0): string
{
    return $GLOBALS['afa_policy_test']['post_type'];
}

function is_admin(): bool
{
    return $GLOBALS['afa_policy_test']['admin'];
}

function wp_doing_ajax(): bool
{
    return $GLOBALS['afa_policy_test']['ajax'];
}

function is_feed(): bool
{
    return $GLOBALS['afa_policy_test']['feed'];
}

function is_preview(): bool
{
    return $GLOBALS['afa_policy_test']['preview'];
}

function is_404(): bool
{
    return $GLOBALS['afa_policy_test']['not_found'];
}

function is_trackback(): bool
{
    return $GLOBALS['afa_policy_test']['trackback'];
}

function is_robots(): bool
{
    return $GLOBALS['afa_policy_test']['robots'];
}

function is_favicon(): bool
{
    return $GLOBALS['afa_policy_test']['favicon'];
}

function is_search(): bool
{
    return $GLOBALS['afa_policy_test']['search'];
}

function is_singular(): bool
{
    return ! $GLOBALS['afa_policy_test']['archive'];
}

function is_front_page(): bool
{
    return false;
}

function is_home(): bool
{
    return false;
}

function did_action(string $hook): int
{
    return 'wp' === $hook && ! $GLOBALS['afa_policy_test']['too_early'] ? 1 : 0;
}

function home_url(string $path = ''): string
{
    return rtrim($GLOBALS['afa_policy_test']['home'], '/') . $path;
}

function get_permalink(int $post_id): string
{
    return $GLOBALS['afa_policy_test']['permalink'];
}

function wp_is_json_request(): bool
{
    return $GLOBALS['afa_policy_test']['json'];
}

function is_user_logged_in(): bool
{
    return $GLOBALS['afa_policy_test']['logged_in'];
}

function wp_unslash(string $value): string
{
    return $value;
}

function get_post_meta(int $post_id, string $key, bool $single = false): mixed
{
    return $GLOBALS['afa_policy_test']['meta_sensitive'] ? '1' : '';
}

function get_post_field(string $field, int $post_id): string
{
    return $GLOBALS['afa_policy_test']['post_contents'][$post_id] ?? '';
}

/**
 * The fixtures store already-parsed block trees as JSON.
 *
 * @return array<int, array<string, mixed>>
 */
function parse_blocks(string $content): array
{
    $blocks = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

    return is_array($blocks) ? $blocks : [];
}

function apply_filters(string $hook_name, mixed $value, mixed ...$args): mixed
{
    $GLOBALS['afa_policy_test']['filter_calls']++;

    return $GLOBALS['afa_policy_test']['extension_allow'];
}

foreach (['appearance', 'settings', 'owner-check'] as $file) {
    require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-' . $file . '.php';
}
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-page-meta.php';
require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-page-policy.php';

/**
 * @param callable(array<string, mixed>&): void $arrange
 */
function afa_policy_test_case(string $name, callable $arrange, bool $expected): void
{
    afa_policy_test_reset();
    $arrange($GLOBALS['afa_policy_test']);
    $_SERVER['REQUEST_URI'] = $GLOBALS['afa_policy_test']['request_uri'];
    Ask_First_Analytics_Page_Policy::reset_cache();

    $actual = Ask_First_Analytics_Page_Policy::current_decision()['allowed'];

    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf('%s: expected %s, received %s', $name, $expected ? 'allow' : 'deny', $actual ? 'allow' : 'deny')
        );
    }

    $GLOBALS['afa_policy_checks'] = ($GLOBALS['afa_policy_checks'] ?? 0) + 1;
    echo "PASS  {$name}\n";
}

afa_policy_test_case('valid public request', static function (array &$state): void {
}, true);

afa_policy_test_case('query data does not affect the normalized path', static function (array &$state): void {
    $state['request_uri'] = '/public/?email=private@example.test#ignored';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, true);

afa_policy_test_case('logged-in visitor', static function (array &$state): void {
    $state['logged_in'] = true;
}, false);

afa_policy_test_case('excluded page ID', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['settings']['excluded_page_ids'] = [42];
}, false);

afa_policy_test_case('sensitive post meta', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['meta_sensitive'] = true;
}, false);

afa_policy_test_case('excluded post type', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'client_note';
    $state['settings']['excluded_post_types'] = ['client_note'];
}, false);

afa_policy_test_case('excluded path boundary', static function (array &$state): void {
    $state['request_uri'] = '/apply/step-two/?email=private@example.test';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, false);

afa_policy_test_case('path prefix does not overmatch', static function (array &$state): void {
    $state['request_uri'] = '/application/';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, true);

afa_policy_test_case('nested sensitive block', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['settings']['sensitive_block_names'] = ['acme/private-form'];
    $state['post_contents'][42] = json_encode([
        [
            'blockName'   => 'core/group',
            'innerBlocks' => [
                [
                    'blockName'   => 'acme/private-form',
                    'innerBlocks' => [],
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);
}, false);

afa_policy_test_case('sensitive block inside a synced pattern', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['settings']['sensitive_block_names'] = ['acme/private-form'];
    $state['post_contents'][42] = json_encode([
        [
            'blockName'   => 'core/block',
            'attrs'       => ['ref' => 99],
            'innerBlocks' => [],
        ],
    ], JSON_THROW_ON_ERROR);
    $state['post_contents'][99] = json_encode([
        [
            'blockName'   => 'acme/private-form',
            'innerBlocks' => [],
        ],
    ], JSON_THROW_ON_ERROR);
}, false);

afa_policy_test_case('site filter can add a denial', static function (array &$state): void {
    $state['extension_allow'] = false;
}, false);

afa_policy_test_case('site filter cannot override a built-in denial', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['settings']['excluded_page_ids'] = [42];
    $state['extension_allow'] = true;
}, false);

afa_policy_test_case('invalid measurement ID', static function (array &$state): void {
    $state['settings']['measurement_id'] = 'UA-OLD';
}, false);

afa_policy_test_case('non-public error request', static function (array &$state): void {
    $state['not_found'] = true;
}, false);

afa_policy_test_case('path rules ignore letter case', static function (array &$state): void {
    $state['request_uri'] = '/Apply/Step-Two/';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, false);

afa_policy_test_case('mixed-case path rules match lower-case requests', static function (array &$state): void {
    $state['request_uri'] = '/apply/';
    $state['settings']['excluded_path_prefixes'] = ['/Apply'];
}, false);

afa_policy_test_case('encoded and doubled slashes cannot avoid a path rule', static function (array &$state): void {
    $state['request_uri'] = '//%61pply//form/';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, false);

afa_policy_test_case('path rules work without the installation folder', static function (array &$state): void {
    $state['home'] = 'https://site.test/practice/';
    $state['request_uri'] = '/practice/apply/';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, false);

afa_policy_test_case('a page address rule holds on an alternate URL', static function (array &$state): void {
    $state['queried_id'] = 42;
    $state['post_type'] = 'page';
    $state['permalink'] = 'https://site.test/apply/';
    $state['request_uri'] = '/?p=42';
    $state['settings']['excluded_path_prefixes'] = ['/apply'];
}, false);

afa_policy_test_case('search results in general mode', static function (array &$state): void {
    $state['search'] = true;
}, false);

afa_policy_test_case('a term archive cannot match a page rule with the same number', static function (array &$state): void {
    $state['archive'] = true;
    $state['queried_id'] = 42;
    $state['settings']['excluded_page_ids'] = [42];
}, true);

// An early caller must not decide for the rest of the request.
afa_policy_test_reset();
Ask_First_Analytics_Page_Policy::reset_cache();
$GLOBALS['afa_policy_test']['too_early'] = true;
$early = Ask_First_Analytics_Page_Policy::current_decision();
$GLOBALS['afa_policy_test']['too_early'] = false;
$GLOBALS['afa_policy_test']['queried_id'] = 42;
$GLOBALS['afa_policy_test']['settings']['excluded_page_ids'] = [42];
$later = Ask_First_Analytics_Page_Policy::current_decision();
if ($early !== ['allowed' => false, 'reasons' => ['too_early']] || ! in_array('excluded_page_id', $later['reasons'], true)) {
    throw new RuntimeException('An early call must answer no and must not be remembered.');
}
echo "PASS  an early call answers no and is not remembered\n";

echo "\n" . ($GLOBALS['afa_policy_checks'] + 1) . " policy checks passed.\n";
