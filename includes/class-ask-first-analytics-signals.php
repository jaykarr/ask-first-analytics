<?php
/**
 * Recognizes forms, booking tools, patient portals and trackers in page markup.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Pure markup inspection. Findings are explainable and carry one of two tiers:
 * "block" can never be overridden, "confirm" needs a recorded owner decision.
 */
final class Ask_First_Analytics_Signals
{
    public const BLOCK = 'block';
    public const CONFIRM = 'confirm';

    /** Finding code => tier. Anything unknown is treated as blocking. */
    private const TIERS = [
        'private_route'             => self::BLOCK,
        'sensitive_template'        => self::BLOCK,
        'unresolved_content'        => self::BLOCK,
        'form_content'              => self::BLOCK,
        'form_block'                => self::BLOCK,
        'login_form'                => self::BLOCK,
        'external_form_or_portal'   => self::BLOCK,
        'analytics_code_in_content' => self::BLOCK,
        'sensitive_title_or_path'   => self::CONFIRM,
        'provider_link'             => self::CONFIRM,
        'newsletter_form'           => self::CONFIRM,
        'search_form'               => self::CONFIRM,
        'chat_widget'               => self::CONFIRM,
    ];

    /** Booking, form, telehealth and portal services. "host" or "host/path". */
    private const PROVIDERS = [
        'simplepractice.com' => 'SimplePractice', 'clientsecure.me' => 'SimplePractice',
        'therapyportal.com' => 'TherapyNotes', 'therapynotes.com' => 'TherapyNotes',
        'janeapp.com' => 'Jane', 'intakeq.com' => 'IntakeQ', 'practiceq.com' => 'IntakeQ',
        'hushmail.com' => 'Hushmail', 'hushforms.com' => 'Hushmail', 'headway.co' => 'Headway',
        'helloalma.com' => 'Alma', 'growtherapy.com' => 'Grow Therapy', 'rula.com' => 'Rula',
        'theranest.com' => 'TheraNest', 'therapyappointment.com' => 'TherapyAppointment',
        'counsol.com' => 'CounSol', 'carepaths.com' => 'CarePaths', 'valant.io' => 'Valant',
        'osmind.org' => 'Osmind', 'luminello.com' => 'Luminello', 'charmhealth.com' => 'CharmHealth',
        'charmtracker.com' => 'CharmHealth', 'practicebetter.io' => 'Practice Better',
        'gethealthie.com' => 'Healthie', 'drchrono.com' => 'DrChrono', 'tebra.com' => 'Tebra',
        'kareo.com' => 'Tebra', 'patientpop.com' => 'PatientPop', 'zocdoc.com' => 'Zocdoc',
        'doxy.me' => 'Doxy.me', 'sprucehealth.com' => 'Spruce', 'klara.com' => 'Klara',
        'mychart.com' => 'MyChart', 'athenahealth.com' => 'athenahealth', 'sessionshealth.com' => 'Sessions Health',
        'acuityscheduling.com' => 'Acuity Scheduling', 'squarespacescheduling.com' => 'Acuity Scheduling',
        'as.me' => 'Acuity Scheduling', 'calendly.com' => 'Calendly', 'cal.com' => 'Cal.com',
        'setmore.com' => 'Setmore', 'youcanbook.me' => 'YouCanBookMe', 'oncehub.com' => 'OnceHub',
        'vagaro.com' => 'Vagaro', 'mindbodyonline.com' => 'Mindbody', 'schedulicity.com' => 'Schedulicity',
        'booksy.com' => 'Booksy', 'squareup.com/appointments' => 'Square Appointments',
        'app.squareup.com/appointments' => 'Square Appointments', 'book.squareup.com' => 'Square Appointments',
        'docs.google.com/forms' => 'Google Forms', 'forms.gle' => 'Google Forms',
        'calendar.google.com/calendar/appointments' => 'Google appointment booking',
        'forms.office.com' => 'Microsoft Forms', 'forms.microsoft.com' => 'Microsoft Forms',
        'outlook.office365.com/owa/calendar' => 'Microsoft Bookings', 'outlook.office.com/bookwithme' => 'Microsoft Bookings',
        'jotform.com' => 'Jotform', 'jotfor.ms' => 'Jotform', 'typeform.com' => 'Typeform',
        'hsforms.net' => 'HubSpot forms', 'hsforms.com' => 'HubSpot forms', 'meetings.hubspot.com' => 'HubSpot meetings',
        'cognitoforms.com' => 'Cognito Forms', 'formstack.com' => 'Formstack', 'wufoo.com' => 'Wufoo',
        'paperform.co' => 'Paperform', 'tally.so' => 'Tally', '123formbuilder.com' => '123FormBuilder',
        'formsite.com' => 'Formsite', 'surveymonkey.com' => 'SurveyMonkey', 'fillout.com' => 'Fillout',
        'zohopublic.com' => 'Zoho Forms', 'app.smartsheet.com/b/form' => 'Smartsheet forms',
        'airtable.com/embed' => 'Airtable forms', 'paubox.com' => 'Paubox', 'docusign.net' => 'DocuSign',
    ];

    private const NEWSLETTER_HOSTS = [
        'list-manage.com' => 'Mailchimp', 'chimpstatic.com' => 'Mailchimp', 'ck.page' => 'Kit',
        'convertkit.com' => 'Kit', 'kit.com' => 'Kit', 'mailerlite.com' => 'MailerLite',
        'flodesk.com' => 'Flodesk', 'ctctcdn.com' => 'Constant Contact', 'constantcontact.com' => 'Constant Contact',
        'substack.com' => 'Substack', 'klaviyo.com' => 'Klaviyo', 'activehosted.com' => 'ActiveCampaign',
    ];

    private const CHAT_HOSTS = [
        'tidio.co' => 'Tidio', 'tidiochat.com' => 'Tidio', 'intercom.io' => 'Intercom', 'intercomcdn.com' => 'Intercom',
        'drift.com' => 'Drift', 'driftt.com' => 'Drift', 'tawk.to' => 'Tawk.to', 'crisp.chat' => 'Crisp',
        'livechatinc.com' => 'LiveChat', 'zdassets.com' => 'Zendesk', 'olark.com' => 'Olark', 'smartsupp.com' => 'Smartsupp',
        'podium.com' => 'Podium', 'birdeye.com' => 'Birdeye',
    ];

    /** Tracker id => label, hosts and inline-code pattern. */
    private const TRACKERS = [
        'google'     => ['Google tag', ['googletagmanager.com/gtag', 'googletagmanager.com/gtm', 'googletagmanager.com/ns.html', 'google-analytics.com', 'analytics.google.com'], '/\bgtag\s*\(|\bGTM-[A-Z0-9]{4,}\b|GoogleAnalyticsObject|google-analytics\.com|googletagmanager\.com/'],
        'google_ads' => ['Google Ads', ['doubleclick.net', 'googleadservices.com', 'googlesyndication.com', 'google.com/pagead', 'google.com/ccm', 'google.com/ads'], '/\bAW-\d{6,}\b/'],
        'meta'       => ['Meta Pixel', ['connect.facebook.net', 'facebook.com/tr'], '/\bfbq\s*\(|connect\.facebook\.net\/[^"\']*fbevents/'],
        'clarity'    => ['Microsoft Clarity', ['clarity.ms'], '/\bclarity\.ms\b/'],
        'hotjar'     => ['Hotjar', ['hotjar.com', 'hotjar.io'], '/\bhotjar\.com\b|\b_hjSettings\b/'],
        'tiktok'     => ['TikTok Pixel', ['analytics.tiktok.com'], '/\bttq\.(?:load|track|page)\b/'],
        'linkedin'   => ['LinkedIn Insight', ['snap.licdn.com', 'px.ads.linkedin.com'], '/_linkedin_partner_id/'],
        'pinterest'  => ['Pinterest Tag', ['ct.pinterest.com', 's.pinimg.com/ct'], '/\bpintrk\s*\(/'],
        'x'          => ['X (Twitter) Pixel', ['static.ads-twitter.com', 'analytics.twitter.com', 'ads-api.x.com'], '/\btwq\s*\(/'],
        'bing'       => ['Microsoft Ads', ['bat.bing.com', 'bat.bing.net'], '/\bbat\.bing\.(?:com|net)\b/'],
        'snap'       => ['Snap Pixel', ['sc-static.net', 'tr.snapchat.com'], '/\bsnaptr\s*\(/'],
        'reddit'     => ['Reddit Pixel', ['redditstatic.com/ads', 'alb.reddit.com'], '/\brdt\s*\(\s*["\']init/'],
        'hubspot'    => ['HubSpot tracking', ['hs-scripts.com', 'hs-analytics.net', 'track.hubspot.com', 'hs-banner.com'], '/\bhs-scripts\.com\b/'],
        'fullstory'  => ['FullStory', ['fullstory.com'], '/\b_fs_org\b/'],
        'mixpanel'   => ['Mixpanel', ['mixpanel.com', 'mxpnl.com'], '/\bmixpanel\.init\b/'],
        'segment'    => ['Segment', ['segment.com', 'segment.io'], '/\bcdn\.segment\.com\b/'],
        'amplitude'  => ['Amplitude', ['amplitude.com'], '/\bamplitude\.(?:init|getInstance)\b/'],
        'heap'       => ['Heap', ['heapanalytics.com', 'heap-api.com'], '/\bheap\.load\b/'],
        'crazyegg'   => ['Crazy Egg', ['crazyegg.com'], '/\bscript\.crazyegg\.com\b/'],
        'mouseflow'  => ['Mouseflow', ['mouseflow.com'], '/\bcdn\.mouseflow\.com\b/'],
        'luckyorange'=> ['Lucky Orange', ['luckyorange.com', 'luckyorange.net'], '/\bluckyorange\.(?:com|net)\b/'],
        'callrail'   => ['CallRail', ['callrail.com'], '/\bcdn\.callrail\.com\b/'],
        'quantcast'  => ['Quantcast', ['quantserve.com', 'quantcast.com'], '/\b_qevents\b/'],
        'yandex'     => ['Yandex Metrica', ['mc.yandex.ru', 'mc.yandex.com'], '/\bmc\.yandex\.(?:ru|com)\b/'],
    ];

    /** Routes that are always private, matched against a whole URL segment. */
    private const PRIVATE_SEGMENT = '/^(?:(?:my|client|patient|member|user|customer)-)*(?:portal|login|log-in|signin|sign-in|account|accounts|dashboard|intake|intake-forms?|checkout|register|registration|password(?:-.+)?|lost-password|reset-password|thank-you(?:-.+)?|thanks|(?:.+-)?confirmation|(?:.+-)?confirmed)$/';

    /** Whole words or phrases that usually mean an inquiry or care workflow. */
    private const SENSITIVE_WORDS = '/(?<![\p{L}\p{N}])(?:apply|applications?|assessments?|bookings?|book (?:now|online|an?|your)|checkout|confirmation|contact(?: us)?|contact me|intake|inquir(?:y|ies)|enquir(?:y|ies)|portals?|patients?|register|registration|schedule|scheduling|thank you|wait ?lists?|appointments?|login|log in|sign in|accounts?|passwords?|paperwork|client forms?|new client forms?)(?![\p{L}\p{N}])/u';

    /** Words that usually name a service, a condition or a treatment method. */
    private const SERVICE_WORDS = '/(?<![\p{L}\p{N}])(?:services?|special(?:ty|ties|i[sz]ations?)|treatments?|therap(?:y|ies)|psychotherap(?:y|ies)|counsell?ing|coaching|psychiatry|medications?|medication management|testing|evaluations?|assessments?|intensives?|retreats?|groups?|workshops?|couples?|marriage|premarital|famil(?:y|ies)|child(?:ren)?|teens?|adolescents?|perinatal|postpartum|anxiety|depression|depressed|trauma|ptsd|cptsd|ocd|adhd|autism|autistic|bipolar|grief|loss|addictions?|substance (?:use|abuse)|eating disorders?|panic|phobias?|stress|burnout|abuse|dissociation|insomnia|chronic pain|infertility|emdr|cbt|dbt|ifs|eft|erp|somatic|brainspotting|neurofeedback|hypnotherapy|ketamine|kap|psychedelics?|tms|lgbtq\w*|gender|sex)(?![\p{L}\p{N}])/u';

    /** Block namespaces that only provide forms. */
    private const FORM_NAMESPACES = ['gravityforms', 'wpforms', 'formidable', 'contact-form-7', 'ninja-forms', 'fluent-form', 'fluentfom',
        'fluentform', 'forminator', 'everest-forms', 'sureforms', 'srfm', 'happyforms', 'jotform', 'typeform',
        'gutena-forms', 'weforms', 'caldera-forms', 'metform', 'quform', 'hubspot', 'leadin'];

    private const FORM_SHORTCODES = ['contact-form-7', 'gravityform', 'gravityforms', 'wpforms', 'formidable', 'ninja_form',
        'ninja_forms', 'fluentform', 'jotform', 'typeform', 'woocommerce_checkout', 'woocommerce_my_account',
        'ameliabooking', 'ameliacatalogbooking', 'ameliastepbooking', 'bookly-form', 'latepoint_book_form', 'cp_contactformtoemail'];

    public static function tier(string $code): string
    {
        return self::TIERS[$code] ?? self::BLOCK;
    }

    /** A stable identity for one finding, used to record owner confirmations. */
    public static function signature(array $finding): string
    {
        $detail = strtolower((string) ($finding['detail'] ?? ''));

        return (string) ($finding['code'] ?? 'unknown') . ':' . trim((string) preg_replace('/[^a-z0-9]+/', '-', $detail), '-');
    }

    /** @return array{code: string, detail: string} */
    private static function finding(string $code, string $detail = ''): array
    {
        return ['code' => $code, 'detail' => $detail];
    }

    /** @param array<int, array{code: string, detail: string}> $findings */
    private static function unique(array $findings): array
    {
        $result = [];
        foreach ($findings as $finding) {
            $result[self::signature($finding)] = $finding;
        }

        return array_values($result);
    }

    /** Hosts passed to the browser as a last check for injected embeds. */
    public static function provider_hosts(): array
    {
        return array_keys(self::providers());
    }

    /** Tracker id => hosts, for the owner-run browser check. @return array<string, string[]> */
    public static function tracker_hosts(): array
    {
        return array_map(static fn (array $tracker): array => $tracker[1], self::TRACKERS);
    }

    /** @return array<string, string> */
    private static function providers(): array
    {
        /**
         * Adds booking, form or portal services. Keys are "host" or "host/path".
         * Built-in services cannot be removed.
         *
         * @since 1.4.0
         */
        $extra = function_exists('apply_filters') ? (array) apply_filters('ask_first_analytics_sensitive_providers', []) : [];
        $clean = [];
        foreach ($extra as $host => $label) {
            if (is_string($host) && 1 === preg_match('#^[a-z0-9.-]+\.[a-z]{2,}(?:/[A-Za-z0-9/_-]*)?$#', $host)) {
                $clean[$host] = (string) $label;
            }
        }

        return self::PROVIDERS + $clean;
    }

    /** @param array<string, string> $list */
    private static function match_url(string $url, array $list): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5));
        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        }
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if ('' === $host) {
            return '';
        }
        $path = (string) ($parts['path'] ?? '/');
        foreach ($list as $pattern => $label) {
            [$pattern_host, $pattern_path] = array_pad(explode('/', (string) $pattern, 2), 2, '');
            if (($host === $pattern_host || str_ends_with($host, '.' . $pattern_host))
                && ('' === $pattern_path || str_starts_with($path, '/' . $pattern_path))) {
                return (string) $label;
            }
        }

        return '';
    }

    public static function tracker_for_url(string $url): string
    {
        foreach (self::TRACKERS as $id => [, $hosts]) {
            if ('' !== self::match_url($url, array_fill_keys($hosts, $id))) {
                return $id;
            }
        }

        return '';
    }

    public static function tracker_label(string $id): string
    {
        return self::TRACKERS[$id][0] ?? $id;
    }

    /**
     * Findings from editor content, before the page is rendered.
     *
     * @return array<int, array{code: string, detail: string}>
     */
    public static function stored_findings(string $title, string $path, string $template, string $content): array
    {
        $findings = [];
        $path = strtolower(rawurldecode($path));
        // Page builders store markup inside JSON strings. Each version is parsed by itself,
        // because an escaped closing tag in one can swallow the other.
        $versions = str_contains($content, '\\') ? [$content, stripslashes($content)] : [$content];
        $content = implode("\n", $versions);

        foreach (array_filter(explode('/', $path)) as $segment) {
            if (1 === preg_match(self::PRIVATE_SEGMENT, $segment)) {
                $findings[] = self::finding('private_route', $segment);
            }
        }

        $title = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
        foreach ([$title, $path] as $text) {
            $words = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
            preg_match_all(self::SENSITIVE_WORDS, $words, $matches);
            foreach ($matches[0] as $word) {
                $findings[] = self::finding('sensitive_title_or_path', $word);
            }
        }

        $template_words = preg_split('/[^a-z0-9]+/', strtolower($template)) ?: [];
        if ([] !== array_intersect($template_words, ['form', 'forms', 'intake', 'inquiry', 'application', 'checkout', 'portal', 'booking', 'appointment'])) {
            $findings[] = self::finding('sensitive_template');
        }

        preg_match_all('/\[([a-z][a-z0-9_-]*)(?=[\s\]\/])/i', $content, $shortcodes);
        foreach (array_unique(array_map('strtolower', $shortcodes[1])) as $name) {
            if (str_starts_with($name, 'mc4wp') || str_contains($name, 'newsletter')) {
                $findings[] = self::finding('newsletter_form');
            } elseif (in_array($name, self::FORM_SHORTCODES, true) || self::name_is_form($name)) {
                $findings[] = self::finding('form_content', $name);
            }
        }

        preg_match_all('#<!--\s+wp:(?:([a-z0-9-]+)/)?([a-z0-9-]+)#i', $content, $blocks, PREG_SET_ORDER);
        foreach ($blocks as [, $namespace, $name]) {
            $namespace = strtolower($namespace ?: 'core');
            $name = strtolower($name);
            if ('core' === $namespace) {
                if ('search' === $name) {
                    $findings[] = self::finding('search_form');
                } elseif (str_starts_with($name, 'form')) {
                    $findings[] = self::finding('form_block', $name);
                }
            } elseif ('mailchimp' === $namespace || 'mailchimp-for-wp' === $namespace || str_contains($name, 'newsletter')
                || ('jetpack' === $namespace && 'subscriptions' === $name)) {
                $findings[] = self::finding('newsletter_form');
            } elseif (in_array($namespace, self::FORM_NAMESPACES, true) || self::name_is_form($name)) {
                $findings[] = self::finding('form_block', $namespace . '/' . $name);
            }
        }

        if (1 === preg_match('/"widgetType"\s*:\s*"(?:form|login|(?:[a-z0-9]+[_-])*(?:form|forms|contact|booking|appointment)(?:[_-][a-z0-9]+)*)"/i', $content)) {
            $findings[] = self::finding('form_content', 'builder form');
        }

        foreach ($versions as $version) {
            $markup = self::inspect_html($version);
            $findings = array_merge($findings, $markup['findings']);

            foreach ($markup['trackers'] as $tracker) {
                $findings[] = self::finding('analytics_code_in_content', self::tracker_label($tracker));
            }
        }

        return self::unique($findings);
    }

    /** Used only to suggest which pages the conservative setting leaves out. Owners can correct it per page. */
    public static function names_a_service(string $title, string $path): bool
    {
        $text = $title . ' ' . rawurldecode($path);
        $text = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);

        return 1 === preg_match(self::SERVICE_WORDS, (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    private static function name_is_form(string $name): bool
    {
        $words = preg_split('/[^a-z0-9]+/', $name) ?: [];

        return [] !== array_intersect($words, ['form', 'forms', 'intake', 'inquiry', 'application', 'booking', 'bookings',
            'appointment', 'appointments', 'checkout', 'portal', 'login']);
    }

    /**
     * Inspects HTML without executing it.
     *
     * @return array{findings: array<int, array{code: string, detail: string}>, trackers: string[], hosts: string[], ids: string[], signals: string[], evidence: array<string, string>, added_by: string[], afa_present: bool}
     */
    public static function inspect_html(string $html): array
    {
        $result = ['findings' => [], 'trackers' => [], 'hosts' => [], 'ids' => [], 'signals' => [],
            'evidence' => [], 'added_by' => [], 'afa_present' => str_contains($html, 'ask-first-analytics-config')];

        if ('' === trim($html) || ! str_contains($html, '<')) {
            return $result;
        }
        if (! class_exists('DOMDocument')) {
            throw new RuntimeException('The PHP DOM extension is required to inspect pages.');
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The prefix makes libxml read the bytes as UTF-8.
        $loaded = $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new RuntimeException('The page markup could not be parsed.');
        }

        $findings = [];
        $trackers = [];
        $hosts = [];
        $ids = [];

        if (str_contains($html, 'snippet added by Site Kit')) {
            $result['signals'][] = 'Site Kit marker';
        }
        $evidence = [];

        foreach ($document->getElementsByTagName('script') as $script) {
            $type = strtolower(trim($script->getAttribute('type')));
            $source = $script->getAttribute('src');
            $code = self::without_consent_defaults($script->textContent);
            if ('ask-first-analytics-config' === $script->getAttribute('id')) {
                $config = json_decode($code, true);
                $ids[] = (string) ($config['measurementId'] ?? '');
                continue;
            }
            if (str_contains($code, 'AskFirstAnalytics')) {
                continue;
            }
            // A consent manager holds these back until the visitor decides.
            if ('' !== $type && ! str_contains($type, 'javascript') && 'module' !== $type) {
                continue;
            }
            foreach (['src', 'data-src', 'data-rocket-src', 'data-lazy-src'] as $attribute) {
                $url = $script->getAttribute($attribute);
                self::inspect_url($url, 'embed', $findings, $trackers, $hosts);
                $tracker = self::tracker_for_url($url);
                if ('' !== $tracker) {
                    $evidence[$tracker] ??= self::excerpt($url);
                }
            }
            foreach (self::TRACKERS as $id => [, , $pattern]) {
                if ('' !== $code && 1 === preg_match($pattern, $code, $match, PREG_OFFSET_CAPTURE)) {
                    $trackers[] = $id;
                    $evidence[$id] ??= self::excerpt(substr($code, $match[0][1], 400));
                }
            }
            preg_match_all('/\b(?:G|GT|GTM|AW)-[A-Z0-9]{4,}\b/', $source . "\n" . $code, $matches);
            $ids = array_merge($ids, $matches[0]);
            if (str_contains($source, 'googletagmanager.com/')) {
                $result['signals'][] = 'Google tag script';
            }
            if (1 === preg_match('/\bgtag\s*\(/', $code)) {
                $result['signals'][] = 'Inline gtag call';
            }
            if (1 === preg_match('/\bGTM-[A-Z0-9]{4,}\b/', $source . $code)) {
                $result['signals'][] = 'Tag Manager container';
            }
        }

        foreach (['iframe', 'embed', 'object'] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $node) {
                foreach (['src', 'data', 'data-src', 'data-lazy-src'] as $attribute) {
                    self::inspect_url($node->getAttribute($attribute), 'embed', $findings, $trackers, $hosts);
                }
            }
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            self::inspect_url($image->getAttribute('src'), 'image', $findings, $trackers, $hosts);
        }
        foreach ($document->getElementsByTagName('link') as $link) {
            if (str_contains(strtolower($link->getAttribute('rel')), 'stylesheet')) {
                self::inspect_url($link->getAttribute('href'), 'image', $findings, $trackers, $hosts);
            }
        }
        foreach ($document->getElementsByTagName('a') as $anchor) {
            $label = self::match_url($anchor->getAttribute('href'), self::providers());
            if ('' !== $label) {
                $findings[] = self::finding('provider_link', $label);
            }
        }
        foreach ($document->getElementsByTagName('form') as $form) {
            $kind = self::classify_form($form);
            if (null !== $kind) {
                $findings[] = $kind;
            }
        }

        foreach (array_unique($trackers) as $id) {
            if (! in_array($id, ['google'], true)) {
                $result['signals'][] = self::tracker_label($id);
            }
        }
        if (in_array('google', $trackers, true) && [] === $result['signals']) {
            $result['signals'][] = 'Google Analytics request';
        }

        $result['evidence'] = $evidence;
        $result['added_by'] = self::added_by($html);
        $result['findings'] = self::unique($findings);
        $result['trackers'] = array_values(array_unique($trackers));
        $result['hosts'] = array_values(array_unique($hosts));
        $result['ids'] = array_values(array_unique(array_filter($ids)));
        $result['signals'] = array_values(array_unique($result['signals']));

        return $result;
    }

    /**
     * Consent plugins, such as Site Kit's consent mode, print consent defaults that load nothing.
     * Whatever else a script does stays in the result and is still reported.
     */
    private static function without_consent_defaults(string $code): string
    {
        $rest = (string) preg_replace('/\bgtag\s*\(\s*(["\'])consent\1\s*,\s*(["\'])(?:default|update)\2\s*,\s*\{[^{}]*\}\s*\)/', '', $code, -1, $count);

        return $count > 0 ? (string) preg_replace('/\bfunction\s+gtag\s*\(\s*\)/', '', $rest) : $code;
    }

    private static function excerpt(string $code): string
    {
        $code = trim((string) preg_replace('/\s+/', ' ', $code));

        return strlen($code) > 100 ? (function_exists('mb_strcut') ? mb_strcut($code, 0, 100, 'UTF-8') : substr($code, 0, 100)) . '…' : $code;
    }

    /** Plugins that sign the Google code they add. @return string[] */
    private static function added_by(string $html): array
    {
        $signatures = [
            'Google Tag Manager snippet added by Site Kit' => 'site_kit_tag_manager',
            'Google Tag Manager (noscript) snippet added by Site Kit' => 'site_kit_tag_manager',
            'Google Analytics snippet added by Site Kit' => 'site_kit_analytics',
            'Google Ads snippet added by Site Kit' => 'site_kit_ads',
            'Google Tag Manager for WordPress by gtm4wp.com' => 'GTM4WP',
            'by MonsterInsights' => 'MonsterInsights',
            'by ExactMetrics' => 'ExactMetrics',
        ];

        return array_values(array_unique(array_filter($signatures, static fn (string $name, string $mark): bool => str_contains($html, $mark), ARRAY_FILTER_USE_BOTH)));
    }

    private static function inspect_url(string $url, string $kind, array &$findings, array &$trackers, array &$hosts): void
    {
        if ('' === $url || str_starts_with($url, 'data:')) {
            return;
        }
        $host = strtolower((string) parse_url(str_starts_with($url, '//') ? 'https:' . $url : $url, PHP_URL_HOST));
        if ('' !== $host) {
            $hosts[] = $host;
        }
        $tracker = self::tracker_for_url($url);
        if ('' !== $tracker) {
            $trackers[] = $tracker;
        }
        if ('embed' !== $kind) {
            return;
        }
        foreach ([['external_form_or_portal', self::providers()], ['newsletter_form', self::NEWSLETTER_HOSTS], ['chat_widget', self::CHAT_HOSTS]] as [$code, $list]) {
            $label = self::match_url($url, $list);
            if ('' !== $label) {
                $findings[] = self::finding($code, $label);
            }
        }
    }

    /** Mirrors the browser check in assets/consent.js. @return array{code: string, detail: string}|null */
    private static function classify_form(DOMElement $form): ?array
    {
        $action = $form->getAttribute('action');
        for ($node = $form; $node instanceof DOMElement; $node = $node->parentNode) {
            if (in_array($node->getAttribute('id'), ['ask-first-analytics', 'wpadminbar'], true)) {
                return null;
            }
        }
        if (str_contains($action, 'wp-comments-post.php')) {
            return null;
        }
        $provider = self::match_url($action, self::providers());
        if ('' !== $provider) {
            return self::finding('external_form_or_portal', $provider);
        }

        $counts = [];
        $search = 'search' === strtolower($form->getAttribute('role'));
        foreach ($form->getElementsByTagName('input') as $input) {
            $type = strtolower($input->getAttribute('type')) ?: 'text';
            $counts[$type] = ($counts[$type] ?? 0) + 1;
            $search = $search || 'search' === $type || 's' === $input->getAttribute('name');
        }
        $textareas = $form->getElementsByTagName('textarea')->length;
        $selects = $form->getElementsByTagName('select')->length;
        $text = ($counts['text'] ?? 0) + ($counts['email'] ?? 0) + ($counts['url'] ?? 0) + ($counts['search'] ?? 0);

        if (! empty($counts['password'])) {
            return self::finding('login_form');
        }
        // Screening questionnaires are often nothing but radio buttons.
        $asks_details = $textareas > 0 || ! empty($counts['radio']) || ($counts['checkbox'] ?? 0) > 2 || ! empty($counts['tel']) || ! empty($counts['file']) || ! empty($counts['date'])
            || ! empty($counts['datetime-local']) || $text + $selects > 3 || (! empty($counts['email']) && $selects > 0);
        if ($search && ! $asks_details && empty($counts['email'])) {
            return self::finding('search_form');
        }
        if ($asks_details) {
            return self::finding('form_content', 'web form');
        }

        return $text > 0 ? self::finding('newsletter_form', (string) self::match_url($action, self::NEWSLETTER_HOSTS)) : null;
    }

    /** Plain-language explanation for administrators. */
    public static function label(array $finding): string
    {
        $detail = (string) ($finding['detail'] ?? '');
        $labels = [
            'private_route'             => __('The web address is a sign-in, intake, checkout or confirmation page.', 'ask-first-analytics'),
            'sensitive_template'        => __('The page template looks like a form or portal.', 'ask-first-analytics'),
            'form_content'              => __('The page has a form that asks for personal details.', 'ask-first-analytics'),
            'form_block'                => __('The page has a form block.', 'ask-first-analytics'),
            'login_form'                => __('The page has a sign-in form.', 'ask-first-analytics'),
            'newsletter_form'           => __('The page has a short sign-up form, such as a newsletter.', 'ask-first-analytics'),
            'search_form'               => __('The page has a search box.', 'ask-first-analytics'),
        ];
        $code = (string) ($finding['code'] ?? '');

        return match (true) {
            'sensitive_title_or_path' === $code => sprintf(
                /* translators: %s: Matched word. */
                __('The title or web address contains “%s”.', 'ask-first-analytics'), $detail),
            'external_form_or_portal' === $code => sprintf(
                /* translators: %s: Service name. */
                __('The page embeds %s.', 'ask-first-analytics'), $detail),
            'analytics_code_in_content' === $code => sprintf(
                /* translators: %s: Tracking service name. */
                __('The page contains its own tracking code (%s).', 'ask-first-analytics'), $detail),
            'provider_link' === $code => sprintf(
                /* translators: %s: Service name. */
                __('The page links to %s.', 'ask-first-analytics'), $detail),
            'chat_widget' === $code => sprintf(
                /* translators: %s: Service name. */
                __('The page has a chat widget (%s).', 'ask-first-analytics'), $detail),
            default => $labels[$code] ?? __('The page could not be inspected safely.', 'ask-first-analytics'),
        };
    }
}
