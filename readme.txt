=== Ask First Analytics ===
Contributors: jaykarr
Tags: analytics, google analytics, ga4, consent, privacy
Requires at least: 6.8
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Consent-first Google Analytics 4 for WordPress. Reviewed public-page restrictions and site verification for healthcare use.

== Description ==

Ask First Analytics keeps its Google tag out of the initial document and asks visitors before optional analytics loads. Restricted healthcare mode is on by default, including upgrades. It requires individual approval of eligible public pages, a current human review of the exact Google property/stream and risk assessment, and a passing real-tag site acceptance receipt.

The plugin does not certify HIPAA compliance. Google prohibits PHI in Analytics and does not offer an Analytics BAA. Ordinary cookie consent is not HIPAA authorization. Patient workflows must remain off. Site owners must verify actual information disclosed, remote property settings, patient-session integrations and competing tags. The bundled docs/healthcare-site-verification.md describes commissioning, acceptance, risk review and incident procedures.

**Key Features:**

* **Consent-first loader:** The plugin's tag loads only after an eligible, stored grant. Other installed tags require separate verification.
* **Browser-local preferences:** Consent uses first-party localStorage; GA may set cookies after an eligible grant.
* **Reviewed public pages:** Only currently approved, published public content can collect in restricted mode; exclusions always win.
* **Patient workflow restrictions:** Sensitive pages and patient sessions remain off; external portal and scheduler sessions need a site integration.
* **Neutral payload:** Restricted mode uses Public page N, a neutral /analytics/page-N/ URL and an empty referrer rather than raw titles or paths.
* **Review evidence:** Human property review and real Google tag acceptance are separate from static HTML diagnostics.
* **Theme-agnostic:** Designed to seamlessly integrate with any theme using CSS custom properties for styling.
* **No dependencies:** Lightweight and standalone.
* **Minimal data collection:** Sends only one sanitized page view per request (removes query strings and fragments). Basic Consent Mode v2 grants only `analytics_storage`; all advertising purposes remain denied.
* **Accessible UI:** Provides a WCAG 2.2 AA accessible consent prompt and preference panel.
* **Works with any theme:** Supports block themes, classic themes, Divi, Elementor, and other builders via CSS custom properties and stable data attributes.

== Installation ==

1. Inventory and remove every existing source of Google Analytics or Google Tag Manager code. If you use Site Kit, turn off "Place Google Analytics code" while leaving reporting connected.
2. Install the plugin through **Plugins > Add New > Upload Plugin**, or extract the ZIP file to your `/wp-content/plugins/` directory.
3. Activate the **Ask First Analytics** plugin.
4. Go to **Settings > Analytics Privacy**.
5. Enter your GA4 measurement ID (beginning with `G-`), review exclusions and individually approve eligible public content. Existing pages are not automatically approved.
6. Add the persistent consent control to your site's footer (using the block, shortcode `[ask_first_analytics_privacy_choices]`, or PHP function).
7. Review the exact Google property/stream, risk/legal assessment and patient-session denials. Resolve the plugin's HTML scan findings.
8. Follow docs/healthcare-site-verification.md to commission an isolated synthetic non-production deployment, run the real-tag suite and retain the network evidence. Acceptance is bound to the exact site origin; a separate staging-origin receipt does not unlock production.
9. Complete the human review fields and import the passing receipt. Remove qualification configuration before live use.
10. Purge page/CDN caches and complete the site-specific desktop/mobile, session, storage, withdrawal and competing-tag checks before enabling production analytics.

== Frequently Asked Questions ==

= Does it work with Site Kit? =
Yes, but you must configure Site Kit to *not* place the Google Analytics snippet. Ask First Analytics handles the snippet placement based on consent.

= How does consent work? =
The plugin's Google tag is absent initially. A grant is saved locally, but collection also requires current page, session and site-review eligibility. A saved grant on an excluded page does not enable shared WP Consent API statistics permission. Unknown, denied or failed storage blocks the loader. Competing tags must be removed or separately qualified.

= What about GDPR/HIPAA? =
The plugin is a technical tool, not a legal compliance certificate. Google Analytics prohibits PHI and offers no Analytics BAA; a cookie banner is not HIPAA authorization. A public page is not automatically safe. Restricted mode supports reviewed eligible public pages and minimizes data, but the SDK still receives network/device data and may generate identifiers and automatic events. Review actual disclosures, Google policy and applicable law with the site's privacy/security/legal owners. See https://support.google.com/analytics/answer/13297105 and the bundled verification protocol.

= How do I customize the appearance? =
The plugin uses CSS custom properties (variables) like `--afa-primary-bg` and `--afa-surface` to inherit your active theme's styling. You can map these tokens in your theme's stylesheet to match your brand without writing complex CSS overrides. See the `examples/` directory for adapters covering block themes, classic themes, and page builders.

= What data does it send? =
Restricted mode uses a manual page_view with Public page N, a neutral same-site /analytics/page-N/ URL and an explicitly empty referrer, also set in GA configuration. It excludes raw titles, real paths, search/form data, patient identifiers, user IDs and arbitrary custom parameters. This is not HIPAA de-identification. Human review must separately disable enhanced measurement, history-based page views, Signals and advertising features in the exact GA stream, and inspect actual SDK traffic.

= How do I exclude sensitive pages? =
Use the sensitive-page editor flag and exclusions by ID, path, type or block. Restricted mode also requires individual public-page approval. Content/template/slug changes invalidate affected approval. Review intake, appointment, confirmation, portal/login/account, search, private and personalized routes. Integrate external patient sessions using ask_first_analytics_sensitive_context; use stable integration versions/configuration hashes in ask_first_analytics_review_context to invalidate review when integrations change. Never put patient data into that review context. A sensitive workflow creates a persistent browser-local hold across later pages, tabs and future sessions until a controlled site-data reset; consent grant alone cannot resume collection.

= Does it work with page caching? =
Browser-local consent works with caching, but cached policy/configuration can become stale. Purge and verify every page/CDN variant after review, configuration or content changes. Static HTML scans do not prove runtime network behavior.

= Does it support the WP Consent API? =
Yes. It registers as a provider/listener and synchronizes statistics permission using effective eligibility. Excluded, unavailable and suppressed contexts keep statistics denied even with a saved grant. Other plugins may ignore shared consent or load tags early; verify the deployed integration.

= How do updates work? =
Material destination, wording or policy changes renew visitor consent. Relevant plugin/build, settings and approved-content changes also make restricted-mode verification stale. Version 1.3.0 defaults upgrades to restricted mode and keeps collection off until current approvals and site verification exist. Turning restricted mode off removes these gates and does not approve healthcare use.

= Does it support SPA/history navigation? =
Dynamic navigation is unsupported. History, query or fragment changes suppress collection and reload a document when needed. Integrations must call window.AskFirstAnalytics.suppress() before displaying sensitive content and also apply server denials. Keep analytics off on unsupported patient/dynamic flows.

= Do the bundled tests prove my site is ready? =
No. PHP and mocked browser tests verify source behavior. The opt-in real-tag staging suite captures actual Google requests and emits a receipt only after required scenarios pass. Missing configuration explicitly skips acceptance. Additional site-specific property, legal/risk, mobile, session, cache, delayed-tag and browser lifecycle verification remains mandatory. See docs/healthcare-site-verification.md and docs/healthcare-review-record.example.json.

== Screenshots ==

1. Consent prompt — The accessible consent banner asks visitors for permission before loading any analytics.
2. Preference panel — Visitors can review or withdraw their analytics choice at any time.
3. Admin settings — The Analytics Privacy screen shows site readiness, measurement ID configuration, and at-a-glance status.
4. Content inventory — A searchable table suggests sensitive pages (contact forms, portals, booking pages) to exclude from tracking.

== Changelog ==

= 1.3.0 =
* Default restricted healthcare mode, including upgrades, requires current public-page approvals and human review with a real-tag acceptance receipt.
* Neutral static healthcare payload, stronger patient/session, protected/search/query and dynamic-navigation restrictions.
* Effective WP Consent API denials and hardened withdrawal, accessible cookie cleanup, storage and tab/lifecycle behavior.
* Review export/staleness gates, opt-in real Google tag tests and detailed site acceptance, risk-analysis and incident documentation.

= 1.2.1 =
* Added Card alignment options (Bottom right, Bottom center, Bottom left).
* Integrated full WP Consent API support (provider and listener).
* Updated initial HTML audit diagnostics scanner to accurately report Ask First Analytics loader placement and measurement IDs.
* Fixed Plugin Update Checker initialization to ensure background cron and admin updates work seamlessly.

= 1.2.0 =
* Moved public component CSS into a cascade layer and removed blanket armor.
* Added shared control and launcher-specific physical-dimension tokens.
* Added a configurable launcher API with link, label, class, return, and filter support.
* Added bottom-banner and corner-card prompt layouts plus fallback-corner controls.
* Added a dynamic Privacy Choices block for block-theme footers.
* Documented stable component parts and the reusable site-adapter pattern.
* Added extensibility filters for consent config, settings defaults, and footer priority.
* Added generic theme adapter examples for block, classic, and builder themes.

= 1.1.0 =
* Added a four-tab administration screen with an at-a-glance readiness summary.
* Added read-only Site Kit configuration detection and same-origin HTML checks.
* Added a searchable content inventory with explainable exclusion suggestions.
* Automated consent-generation renewal after material configuration changes.
* Prevented enabling the loader while known duplicate-tag blockers remain.

= 1.0.0 =
* Initial consent-first GA4 loader.
* Versioned browser-local preference.
* Sensitive-page policy and editor override.
* Accessible prompt, preference panel, shortcode, and fallback control.
* Theme-token adapter contract.
* Deterministic browser and release-package tests.

== Upgrade Notice ==

= 1.3.0 =
Restricted healthcare mode defaults on, including upgrades. Existing consent does not approve pages or verify the Google property. Collection stays off until current approvals and site-review evidence exist. Plan synthetic commissioning and site-specific verification before relying on analytics.

= 1.2.0 =
Version 1.2.0 introduces new layout options for the consent prompt, a dynamic block for block themes, improved CSS handling using cascade layers, and new extensibility hooks for developers.
