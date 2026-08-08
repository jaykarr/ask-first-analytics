=== Ask First Analytics ===
Contributors: jaykarr
Tags: analytics, google analytics, ga4, consent, privacy
Requires at least: 6.8
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.2.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Consent-first Google Analytics 4 for WordPress. Asks visitors before loading analytics, never tracks sensitive pages.

== Description ==

Ask First Analytics keeps the Google tag out of your initial document, asks visitors for permission before optional analytics loads, and protects sensitive therapy or healthcare pages from being tracked.

Built for site operators who want ethical analytics without bloated consent vendors, this plugin respects privacy by default.

**Key Features:**

* **Zero Google requests before explicit consent:** The tracking script is only loaded if the visitor opts in.
* **localStorage only:** No cookies, no external consent vendors, and choices are stored entirely in the visitor's first-party browser storage.
* **Sensitive page protection:** Automatically exclude pages like client portals, intake forms, and administrative areas.
* **Cache-safe architecture:** Works reliably with page caching and CDNs.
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
5. Enter your GA4 measurement ID (beginning with `G-`) and review the automatically suggested content exclusions.
6. Add the persistent consent control to your site's footer (using the block, shortcode `[ask_first_analytics_privacy_choices]`, or PHP function).
7. Enable the plugin's analytics switch.
8. Purge your page and CDN caches.
9. Test the consent flow in a private browser window.

== Frequently Asked Questions ==

= Does it work with Site Kit? =
Yes, but you must configure Site Kit to *not* place the Google Analytics snippet. Ask First Analytics handles the snippet placement based on consent.

= How does consent work? =
The Google tag is absent from the initial page load. A prompt asks the visitor for consent. If granted, the choice is saved to the browser's `localStorage` and the sanitized tag is loaded. If denied, nothing is loaded.

= What about GDPR/HIPAA? =
This plugin is a technical tool that describes specific behavior (asking first, not tracking sensitive pages), but it does not claim legal compliance. Each site owner remains responsible for provider configuration, sensitive-page classification, public policy language, and consulting legal professionals regarding compliance.

= How do I customize the appearance? =
The plugin uses CSS custom properties (variables) like `--afa-primary-bg` and `--afa-surface` to inherit your active theme's styling. You can map these tokens in your theme's stylesheet to match your brand without writing complex CSS overrides. See the `examples/` directory for adapters covering block themes, classic themes, and page builders.

= What data does it send? =
When consent is granted, it sends one reviewed `page_view` containing the page title, origin, path, and a minimized referrer. Query strings and URL fragments are removed. Advertising features and automatic page views are disabled.

= How do I exclude sensitive pages? =
You can mark individual posts/pages as "Sensitive page: disable analytics" in the editor. You can also configure exclusions by page IDs, path prefixes, post types, or block names in the settings. A PHP filter (`ask_first_analytics_allowed`) allows for advanced programmatic exclusions.

= Does it work with page caching? =
Yes. Because the consent choice is evaluated in the visitor's browser (using client-side JavaScript and `localStorage`) rather than on the server, the prompt and tag loading work perfectly with full-page caching.

= Does it support the WP Consent API? =
Yes. When the [WP Consent API](https://wordpress.org/plugins/wp-consent-api/) plugin is installed, Ask First Analytics automatically registers as a consent provider and pushes consent decisions to the shared `statistics` category. This means other plugins that check `wp_has_consent('statistics')` will respect your visitors' choices. If another consent management plugin is providing the banner, Ask First Analytics will listen for its consent changes and synchronize automatically.

= How do updates work? =
When you materially change the analytics destination, visitor wording, or privacy policy, the plugin automatically invalidates previous consents, prompting returning visitors again to ensure their consent matches your current policies.

== Screenshots ==

1. Consent prompt — The accessible consent banner asks visitors for permission before loading any analytics.
2. Preference panel — Visitors can review or withdraw their analytics choice at any time.
3. Admin settings — The Analytics Privacy screen shows site readiness, measurement ID configuration, and at-a-glance status.
4. Content inventory — A searchable table suggests sensitive pages (contact forms, portals, booking pages) to exclude from tracking.

== Changelog ==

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

= 1.2.0 =
Version 1.2.0 introduces new layout options for the consent prompt, a dynamic block for block themes, improved CSS handling using cascade layers, and new extensibility hooks for developers.
