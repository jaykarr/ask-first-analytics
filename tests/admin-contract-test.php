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

function __(string $text, string $domain = ''): string
{
    return $text;
}

function home_url(string $path = ''): string
{
    return 'https://site.test' . $path;
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '';
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    return 'ask_first_analytics_sensitive_providers' === $hook
        ? ['portal.practice.test' => 'Practice portal', 'not a host' => 'Ignored', 'calendly.com' => 'Renamed']
        : $value;
}

function get_post_field(string $field, int $post_id): string
{
    return '';
}

require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-consent-revision.php';
foreach (['signals', 'appearance', 'owner-check', 'healthcare', 'site-check', 'updates'] as $file) {
    require_once dirname(__DIR__) . '/includes/class-ask-first-analytics-' . $file . '.php';
}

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
    'consent_contract_revision' => 3,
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

$reasons = Ask_First_Analytics_Consent_Revision::change_reasons(['service_pages' => 'exclude'] + $contract, ['service_pages' => 'allow'] + $contract);
afa_assert(['Service pages became eligible for analytics'] === $reasons, 'Letting service pages count must renew choices.', $reasons);
afa_assert([] === Ask_First_Analytics_Consent_Revision::change_reasons($contract, ['service_pages' => 'exclude'] + $contract), 'Leaving service pages out must not renew choices.');

$different_destination = $contract;
$different_destination['measurement_id'] = 'G-NEWPROPERTY';
$reasons = Ask_First_Analytics_Consent_Revision::change_reasons($contract, $different_destination);
afa_assert(in_array('Analytics destination changed', $reasons, true), 'Changing the GA destination must renew choices.', $reasons);

$stored_contract = array_merge(
    $contract,
    [
        'consent_version' => 4,
        'consent_contract_hash' => 'existing-baseline',
        'privacy_policy_content_hash' => '',
        'consent_revision_history' => [],
    ]
);
$renewed = Ask_First_Analytics_Consent_Revision::filter_option_update(
    array_merge($stored_contract, ['measurement_id' => 'G-NEWPROPERTY']),
    $stored_contract
);
afa_assert(5 === $renewed['consent_version'], 'A material change must increment the stored generation.', $renewed);
afa_assert('Analytics destination changed' === $renewed['consent_revision_reason'], 'The renewal reason must be recorded.', $renewed);

$edited = Ask_First_Analytics_Consent_Revision::filter_option_update($stored_contract, ['privacy_policy_content_hash' => 'earlier-text'] + $stored_contract);
afa_assert('Privacy Policy content changed' === $edited['consent_revision_reason'], 'An edited privacy policy must renew choices.', $edited);

$protected = Ask_First_Analytics_Consent_Revision::filter_option_update(
    array_merge($stored_contract, ['excluded_page_ids' => [10, 20]]),
    $stored_contract
);
afa_assert(4 === $protected['consent_version'], 'A more-protective exclusion must preserve the stored generation.', $protected);

foreach (['banner_title', 'banner_description', 'privacy_link_label', 'grant_button_label', 'deny_button_label'] as $field) {
    $reasons = Ask_First_Analytics_Consent_Revision::change_reasons($contract, [$field => 'New wording'] + $contract);
    afa_assert(['Visitor-facing analytics wording changed'] === $reasons, "Changing {$field} must renew choices.", $reasons);
}
afa_assert(
    [] === Ask_First_Analytics_Consent_Revision::change_reasons($contract, ['appearance' => 'custom', 'prompt_variant' => 'corner'] + $contract),
    'Restyling the banner must not renew choices.'
);

/* Delivered pages. */
$signals = Ask_First_Analytics_Signals::class;
$inspection = $signals::inspect_html('<script id="ask-first-analytics-config" type="application/json">{"measurementId":"G-TEST","url":"https://googletagmanager.com/gtag/js"}</script>');
afa_assert([] === $inspection['trackers'], 'The local configuration payload must not be reported as a competing tag.', $inspection);
afa_assert(true === $inspection['afa_present'], 'The local configuration payload must be recognized.', $inspection);
afa_assert(['G-TEST'] === $inspection['ids'], 'The measurement ID inside the configuration must be extracted.', $inspection);

$inspection = $signals::inspect_html('<!-- snippet added by Site Kit --><script src="https://www.googletagmanager.com/gtag/js?id=G-SITEKIT"></script><script>gtag("config", "G-SITEKIT")</script>');
afa_assert(in_array('Site Kit marker', $inspection['signals'], true), 'A Site Kit marker must be named.', $inspection);
afa_assert(['google'] === $inspection['trackers'], 'Site Kit code is a Google tag.', $inspection);
afa_assert(in_array('G-SITEKIT', $inspection['ids'], true), 'The rendered measurement ID must be extracted.', $inspection);

$consent_mode = "window.dataLayer = window.dataLayer || [];function gtag(){dataLayer.push(arguments);}\ngtag('consent', 'default', {\"ad_storage\":\"denied\",\"analytics_storage\":\"denied\",\"region\":[\"AT\",\"GB\"],\"wait_for_update\":500});\nwindow._googlesitekitConsents = {\"analytics_storage\":\"denied\"};";
$inspection = $signals::inspect_html('<!-- Google tag (gtag.js) consent mode dataLayer added by Site Kit --><script id="google_gtagjs-js-consent-mode-data-layer">' . $consent_mode . '</script>');
afa_assert([] === $inspection['trackers'] && [] === $inspection['signals'], 'Consent defaults on their own are not a tag.', $inspection);
foreach (['gtag("config", "G-OTHER");', 'gtag("event", "x");', 'gtag("consent", "default", window.x);', 'var u="https://www.googletagmanager.com/gtag/js?id=G-OTHER";'] as $extra) {
    $inspection = $signals::inspect_html('<script>' . $consent_mode . $extra . '</script>');
    afa_assert(['google'] === $inspection['trackers'], 'Consent defaults must not hide anything else.', [$extra, $inspection]);
}
$inspection = $signals::inspect_html('<script>' . $consent_mode . '</script><!-- Google Analytics snippet added by Site Kit --><script src="https://www.googletagmanager.com/gtag/js?id=G-SITEKIT"></script>');
afa_assert(['google'] === $inspection['trackers'] && ['site_kit_analytics'] === $inspection['added_by'], 'A real Site Kit tag is still found and named.', $inspection);
afa_assert('https://www.googletagmanager.com/gtag/js?id=G-SITEKIT' === $inspection['evidence']['google'], 'The code that was found is kept for the owner.', $inspection);
afa_assert(['google'] === $signals::inspect_html('<script>function gtag(){dataLayer.push(arguments);}</script>')['trackers'], 'A gtag function without consent defaults is still reported.');

foreach ([
    'google'     => '<script>gtag("config", "G-INPAGE")</script>',
    'meta'       => '<script>!function(f){}(window);fbq("init","1");</script>',
    'clarity'    => '<script>(function(c){t.src="https://www.clarity.ms/tag/"+i})()</script>',
    'hotjar'     => '<script src="https://static.hotjar.com/c/hotjar-1.js"></script>',
    'tiktok'     => '<script src="//analytics.tiktok.com/i18n/pixel/events.js"></script>',
    'linkedin'   => '<script>_linkedin_partner_id = "1";</script>',
    'google_ads' => '<img src="https://googleads.g.doubleclick.net/pagead/x">',
    'hubspot'    => '<script data-rocket-src="https://js.hs-scripts.com/1.js"></script>',
] as $tracker => $html) {
    $inspection = $signals::inspect_html($html);
    afa_assert(in_array($tracker, $inspection['trackers'], true), "Expected tracker {$tracker}.", $inspection);
}
afa_assert(
    [] === $signals::inspect_html('<script type="text/plain">fbq("init","1");</script><p class="gtm-6">We do not use gtag()</p>')['trackers'],
    'Held-back scripts and ordinary text must not be reported.'
);

$codes = static fn (string $html): array => array_column($signals::inspect_html($html)['findings'], 'code');
foreach ([
    'login_form'              => '<form><input name="u"><input type="password"></form>',
    'form_content'            => '<form><input name="n"><input type="email"><textarea></textarea></form>',
    'newsletter_form'         => '<form><input type="email"><input type="submit"></form>',
    'search_form'             => '<form role="search"><input type="search" name="s"></form>',
    'external_form_or_portal' => '<iframe src="https://calendly.com/example"></iframe>',
    'provider_link'           => '<a href="https://example.clientsecure.me/">Request a visit</a>',
    'chat_widget'             => '<script src="//code.tidio.co/abc.js"></script>',
] as $code => $html) {
    afa_assert([$code] === $codes($html), "Expected finding {$code}.", $codes($html));
}
afa_assert(['form_content'] === $codes('<form><input type="radio" name="q1" value="0"><input type="radio" name="q1" value="1"><button>Score</button></form>'), 'A screening questionnaire is a form.');
afa_assert([] === $codes('<form action="/wp-comments-post.php"><textarea></textarea></form>'), 'The WordPress comment form is not an inquiry form.');
afa_assert(['external_form_or_portal'] === $codes('<iframe src="https://portal.practice.test/book"></iframe>'), 'Sites can add their own services.');
afa_assert([] === $codes('<iframe src="https://notcalendly.com/x"></iframe>'), 'Hosts match on whole labels.');
afa_assert('The page links to Calendly.' === $signals::label($signals::inspect_html('<a href="https://calendly.com/x">x</a>')['findings'][0]), 'Built-in services cannot be replaced.');

/* Stored content. */
$stored = static fn (string $title, string $path = '/page/', string $template = '', string $content = ''): array
    => array_column($signals::stored_findings($title, $path, $template, $content), 'code');
$found = $stored('New client intake', '/apply/intake/', 'templates/form.php', '<!-- wp:gravityforms/form --> <iframe src="https://calendly.com/example"></iframe>');
foreach (['private_route', 'sensitive_title_or_path', 'sensitive_template', 'external_form_or_portal', 'form_block'] as $expected) {
    afa_assert(in_array($expected, $found, true), "Expected signal {$expected}.", $found);
}
foreach (['Accountability in couples therapy', 'Applying compassion', 'Self-assessment of values? No, a story', 'Understanding ADHD'] as $title) {
    $found = array_diff($stored($title), str_contains($title, 'assessment') ? ['sensitive_title_or_path'] : []);
    afa_assert([] === $found, "Ordinary title must not be flagged: {$title}", $found);
}
afa_assert([] === $stored('About us', '/about/', '', '<!-- wp:acf/hero {"name":"acf/hero"} /-->[gallery ids="1"][sic]'), 'Ordinary blocks and shortcodes must not be treated as forms.');
afa_assert(['form_content'] === $stored('About', '/about/', '', '[{"elType":"widget","widgetType":"form"}]'), 'Builder forms must be recognized.');
afa_assert(in_array('external_form_or_portal', $stored('About', '/about/', '', '{"html":"<iframe src=\"https:\/\/janeapp.com\/x\"><\/iframe>"}'), true), 'Embeds inside builder JSON must be recognized.');
afa_assert('block' === $signals::tier('something_new'), 'Unknown findings must block.');

/* Banner colors. */
$tokens = Ask_First_Analytics_Appearance::sanitize_tokens(['surface' => 'red;}body{display:none', 'unknown' => '#fff', 'font-body' => 'x</style>']);
afa_assert(! str_contains((string) json_encode($tokens), '}') && ! str_contains((string) json_encode($tokens), '<') && ! isset($tokens['unknown']), 'Style values must not leave their declaration.', $tokens);

$tokens = Ask_First_Analytics_Appearance::sanitize_tokens(['surface' => '#777777', 'text' => '#888888', 'link' => '#999999', 'primary-bg' => '#ffee00', 'primary-text' => '#ffffff']);
foreach ([['text', 'surface'], ['link', 'surface'], ['primary-text', 'primary-bg']] as [$front, $back]) {
    afa_assert(Ask_First_Analytics_Appearance::contrast($tokens[$front], $tokens[$back]) >= 4.5, "Theme colors must be corrected until {$front} is readable.", $tokens);
}

$look = Ask_First_Analytics_Appearance::class;
$adjusted = $look::sanitize_adjustments(['radius' => '900', 'button-radius' => '-4', 'text-size' => '2', 'shadow' => 'none;}', 'font' => 'url(x)', 'size' => 'huge']);
afa_assert(['text-size' => '14', 'radius' => '24', 'button-radius' => '0'] === $adjusted, 'Adjustments must stay inside their ranges and known names.', $adjusted);
afa_assert([] === $look::sanitize_adjustments(['radius' => '', 'shadow' => '', 'font' => '']), 'A blank adjustment must keep following the site.');

$site = ['surface' => '#ffffff', 'text' => '#142f38', 'link' => '#a94d18', 'primary-bg' => '#2b6470', 'primary-text' => '#ffffff', 'font-body' => 'Lato', 'font-heading' => 'Lora', 'text-size' => '18', 'radius' => '10', 'button-radius' => '30', 'shadow' => 'soft'];
$css = $look::css(['appearance' => 'match', 'appearance_tokens' => $site]);
foreach (['--afa-font-size:18px', '--afa-radius:10px', '--afa-button-radius:30px', '--afa-font-heading:Lora', '--afa-shadow:' . $look::SHADOWS['soft'][0]] as $rule) {
    afa_assert(str_contains($css, $rule), "The site's own style must reach the banner: {$rule}", $css);
}
$css = $look::css(['appearance' => 'match', 'appearance_tokens' => $site, 'appearance_adjust' => ['radius' => '2', 'shadow' => 'none', 'font' => 'heading', 'size' => 'large']]);
foreach (['--afa-radius:2px', '--afa-button-radius:30px', '--afa-shadow:none', '--afa-font-body:Lora', '--afa-popup-width:640px'] as $rule) {
    afa_assert(str_contains($css, $rule), "An adjustment must win while the rest follows the site: {$rule}", $css);
}
afa_assert('' === $look::css(['appearance' => 'neutral', 'appearance_tokens' => $site]), 'Neutral style must not use the site.');

foreach ([$site, ['surface' => '#ffffff', 'text' => '#000000', 'link' => '#000000', 'primary-bg' => '#ffee00', 'primary-text' => '#000000'] + $site,
    ['surface' => '#777777', 'text' => '#ffffff'] + $site, ['surface' => '#101820', 'text' => '#eeeeee', 'link' => '#99ccff'] + $site, []] as $tokens) {
    $dark = $look::dark($look::sanitize_tokens($tokens));
    foreach ([['text', 'surface'], ['link', 'surface'], ['primary-text', 'primary-bg']] as [$front, $back]) {
        afa_assert($look::contrast($dark[$front], $dark[$back]) >= 4.5, "A dark banner must keep {$front} readable.", $dark);
    }
    afa_assert($look::contrast($dark['surface'], '#000000') < 4, 'A dark banner must be dark.', $dark);
}
$css = $look::css(['appearance' => 'neutral', 'appearance_scheme' => 'auto']);
afa_assert(str_contains($css, '@media (prefers-color-scheme:dark)') && str_contains($css, ':root[data-afa-scheme="dark"]'), 'Automatic dark mode must follow the device and a site switch.', $css);
afa_assert(
    [] === Ask_First_Analytics_Consent_Revision::change_reasons($contract, ['appearance_scheme' => 'dark', 'banner_media' => 'logo', 'banner_motion' => 'fade', 'prompt_variant' => 'modal'] + $contract),
    'New looks must not renew choices.'
);

/* Owner-run browser check. */
$settings = ['healthcare_mode' => true, 'measurement_id' => 'G-TEST'];
$hit = ['tid' => 'G-TEST', 'dl' => 'https://site.test/analytics/page-7/', 'dt' => 'Public page 7', 'dr' => '', 'en' => 'page_view'];
$good = [
    'before'    => ['opened' => true, 'allowed' => true, 'running' => true, 'trackers' => []],
    'allowed'   => ['opened' => true, 'tag_loaded' => true, 'trackers' => ['google'], 'hits' => [$hit]],
    'excluded'  => ['opened' => true, 'trackers' => []],
    'held'      => ['opened' => true, 'trackers' => []],
    'withdrawn' => ['state' => 'denied', 'trackers' => [], 'cookies' => []],
];
$verdict = static fn (array $seen): bool => ! in_array('fail', array_column(Ask_First_Analytics_Owner_Check::evaluate($seen, $settings, 7), 'status'), true);
afa_assert($verdict($good), 'A clean browser check must pass.', Ask_First_Analytics_Owner_Check::evaluate($good, $settings, 7));
afa_assert(! $verdict([]), 'Empty observations must fail.');
foreach ([
    'A tracker before any choice'        => ['before' => ['trackers' => ['meta']] + $good['before']],
    'A blocked Google tag'               => ['allowed' => ['tag_loaded' => false] + $good['allowed']],
    'A banner script that never started'  => ['before' => ['running' => false] + $good['before']],
    'A tag that loaded but counted nothing' => ['allowed' => ['hits' => []] + $good['allowed']],
    'Analytics stopped on the test page' => ['allowed' => ['stopped' => 'form'] + $good['allowed']],
    'Advertising requests after Allow'   => ['allowed' => ['trackers' => ['google', 'google_ads']] + $good['allowed']],
    'A real page address'                => ['allowed' => ['hits' => [['dl' => 'https://site.test/anxiety/'] + $hit]] + $good['allowed']],
    'A real page title'                  => ['allowed' => ['hits' => [['dt' => 'Anxiety'] + $hit]] + $good['allowed']],
    'A referrer'                         => ['allowed' => ['hits' => [['dr' => 'https://site.test/anxiety/'] + $hit]] + $good['allowed']],
    'A different destination'            => ['allowed' => ['hits' => [['tid' => 'G-OTHER'] + $hit]] + $good['allowed']],
    'Enhanced measurement events'        => ['allowed' => ['hits' => [$hit, ['en' => 'scroll'] + $hit]] + $good['allowed']],
    'another tracker on a kept-off page' => ['excluded' => ['opened' => true, 'trackers' => ['meta']]],
    'Google on a kept-off page'          => ['excluded' => ['opened' => true, 'trackers' => ['google']]],
    'Google right after a kept-off page' => ['held' => ['opened' => true, 'trackers' => ['google']]],
    'Google after withdrawal'            => ['withdrawn' => ['trackers' => ['google']] + $good['withdrawn']],
    'Cookies left after withdrawal'      => ['withdrawn' => ['cookies' => ['_ga']] + $good['withdrawn']],
] as $problem => $changes) {
    afa_assert(! $verdict($changes + $good), "{$problem} must fail the browser check.");
}

/* Updates. */
$updates = Ask_First_Analytics_Updates::class;
$strategies = ['latest_release' => 'a', 'latest_tag' => 'b', 'stable_tag' => 'c', 'branch' => 'd'];
afa_assert(['latest_release' => 'a'] === $updates::only_releases($strategies), 'Tags and branches must never be offered as updates.');
$file = (string) tempnam(sys_get_temp_dir(), 'afa');
file_put_contents($file, 'package');
$sum = hash('sha256', 'package');
afa_assert($updates::matches($file, "{$sum}  ask-first-analytics-9.9.9.zip\n", '', ''), 'A matching checksum must verify.');
afa_assert(! $updates::matches($file, '', '', ''), 'A missing checksum must fail.');
afa_assert(! $updates::matches($file, hash('sha256', 'other'), '', ''), 'A wrong checksum must fail.');
$pair = sodium_crypto_sign_keypair();
$public = base64_encode(sodium_crypto_sign_publickey($pair));
$signature = base64_encode(sodium_crypto_sign_detached('ask-first-analytics:' . $sum, sodium_crypto_sign_secretkey($pair)));
afa_assert($updates::matches($file, $sum, $signature, $public), 'A valid signature must verify.');
afa_assert(! $updates::matches($file, $sum, '', $public), 'Once a key is set, an unsigned package must fail.');
afa_assert(! $updates::matches($file, $sum, base64_encode(random_bytes(64)), $public), 'A wrong signature must fail.');
file_put_contents($file, 'changed');
afa_assert(! $updates::matches($file, $sum, $signature, $public), 'A changed package must fail.');
unlink($file);

fwrite(STDOUT, "Ask First Analytics admin contracts passed.\n");
