<?php
/**
 * Dependency-free launcher rendering API contracts.
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
defined('WP_PLUGIN_DIR') || define('WP_PLUGIN_DIR', dirname(__DIR__));
defined('WPMU_PLUGIN_DIR') || define('WPMU_PLUGIN_DIR', dirname(__DIR__));
defined('WP_DEBUG') || define('WP_DEBUG', false);

$GLOBALS['afa_launcher_filter'] = null;
$GLOBALS['afa_registered_block'] = null;
$GLOBALS['afa_header_settings'] = [];

function get_option(string $name, mixed $default = false): mixed
{
    return 'ask_first_analytics_settings' === $name ? $GLOBALS['afa_header_settings'] : $default;
}
function absint(mixed $value): int { return abs((int) $value); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_key(string $value): string { return strtolower((string) preg_replace('/[^a-zA-Z0-9_-]/', '', $value)); }
function esc_url_raw(string $value): string { return $value; }

function plugin_dir_path(string $file): string
{
    return dirname($file) . '/';
}

function plugin_basename(string $file): string
{
    return 'ask-first-analytics/' . basename($file);
}

function plugin_dir_url(string $file): string
{
    return 'https://site.test/wp-content/plugins/ask-first-analytics/';
}

function add_action(mixed ...$args): void
{
}

function add_filter(mixed ...$args): void
{
}

function wp_register_script(mixed ...$args): void
{
}

function register_block_type(string $name, array $args): object
{
    $GLOBALS['afa_registered_block'] = ['name' => $name, 'args' => $args];

    return (object) $GLOBALS['afa_registered_block'];
}

function __(string $text, string $domain = ''): string
{
    return $text;
}

/** @param array<string, mixed> $defaults @return array<string, mixed> */
function wp_parse_args(array $args, array $defaults = []): array
{
    return array_merge($defaults, $args);
}

function sanitize_html_class(string $class): string
{
    return (string) preg_replace('/[^A-Za-z0-9_-]/', '', $class);
}

function esc_attr(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function esc_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function esc_url(string $value): string
{
    return $value;
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return parse_url($url, $component);
}

function is_admin(): bool
{
    return false;
}

function did_action(string $tag): int
{
    return 0;
}

function wp_next_scheduled(string $hook, array $args = []): bool
{
    return false;
}

function wp_schedule_event(mixed ...$args): void
{
}

function register_deactivation_hook(mixed ...$args): void
{
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    if ('ask_first_analytics_launcher_html' === $hook && is_callable($GLOBALS['afa_launcher_filter'])) {
        return ($GLOBALS['afa_launcher_filter'])($value, ...$args);
    }

    return $value;
}

require_once dirname(__DIR__) . '/ask-first-analytics.php';

/** @param mixed $actual */
function afa_launcher_assert(bool $condition, string $message, mixed $actual = null): void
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

$default = Ask_First_Analytics_Plugin::get_privacy_choices_control();
$privacy_headers = Ask_First_Analytics_Plugin::privacy_headers(['Vary' => 'Accept-Encoding']);
afa_launcher_assert('no-referrer' === $privacy_headers['Referrer-Policy'], 'Upgraded sites default to no document referrers.');
afa_launcher_assert(str_contains($privacy_headers['Cache-Control'], 'no-store'), 'Healthcare policy must not be publicly cached.');
afa_launcher_assert(str_contains($privacy_headers['Vary'], 'Cookie'), 'Existing Vary values preserve cookie distinction.');
$GLOBALS['afa_header_settings'] = ['healthcare_mode' => false];
afa_launcher_assert(['Vary' => 'Accept-Encoding'] === Ask_First_Analytics_Plugin::privacy_headers(['Vary' => 'Accept-Encoding']), 'Explicit general mode preserves site headers.');
afa_launcher_assert(str_starts_with($default, '<button '), 'The compatible default must remain a button.', $default);
afa_launcher_assert(str_contains($default, 'data-afa-part="launcher"'), 'The stable launcher part must be present.', $default);
afa_launcher_assert(str_contains($default, '>Privacy choices</button>'), 'The default label must remain unchanged.', $default);

$link = ask_first_analytics_render_privacy_choices_button(
    [
        'label'   => 'Cookie preferences',
        'class'   => ['footer-link', 'footer-link--quiet'],
        'element' => 'a',
        'echo'    => false,
    ]
);
afa_launcher_assert(str_starts_with($link, '<a '), 'The API must support footer links.', $link);
afa_launcher_assert(str_contains($link, 'footer-link footer-link--quiet'), 'Extra classes must be retained safely.', $link);
afa_launcher_assert(str_contains($link, '>Cookie preferences</a>'), 'The API must support a label override.', $link);

$GLOBALS['afa_launcher_filter'] = static fn (string $html): string => str_replace('Cookie preferences', 'Privacy center', $html);
$filtered = Ask_First_Analytics_Plugin::get_privacy_choices_control(['label' => 'Cookie preferences']);
afa_launcher_assert(str_contains($filtered, 'Privacy center'), 'The final HTML filter must be applied.', $filtered);

Ask_First_Analytics_Plugin::register_block();
afa_launcher_assert(
    'ask-first-analytics/privacy-choices' === ($GLOBALS['afa_registered_block']['name'] ?? ''),
    'The dynamic Privacy Choices block must be registered.',
    $GLOBALS['afa_registered_block']
);
afa_launcher_assert(
    is_callable($GLOBALS['afa_registered_block']['args']['render_callback'] ?? null),
    'The block must use the shared server-side render callback.',
    $GLOBALS['afa_registered_block']
);

fwrite(STDOUT, "Ask First Analytics launcher API contracts passed.\n");
