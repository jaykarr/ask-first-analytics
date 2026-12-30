=== Ask First Analytics ===
Contributors: jaykarr
Tags: analytics, google analytics, ga4, consent, privacy
Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.5.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Google Analytics that asks visitors first, with extra protections for therapy and health practices.

== Description ==

Ask First Analytics adds Google Analytics 4 only after a visitor chooses Allow. On a health or therapy site it also makes sure that only pages you have looked at can count a visit, and that Google never sees their real titles or addresses.

**For every site**

* Nothing from Google loads before Allow. Both choices are the same size and equally easy.
* The banner picks up your site's own colors and corners and stays readable in any theme.
* A "Privacy choices" control lets visitors change their mind. Turning analytics off removes Google's cookies.
* Global Privacy Control is respected, and visitors are asked again after 12 months.
* The choice stays in the visitor's browser. There is no outside consent service and no account.

**For health and therapy sites (on by default)**

* You choose the pages. The plugin loads your public pages, sorts them and explains anything it finds.
* Pages with intake, contact or sign-in forms, booking embeds and client portals never load analytics. After a visitor opens one, analytics stays off until they close their browser.
* Google receives "Public page 12" and a neutral address. You can look up or download which page that is.
* One switch leaves out every page about services and conditions.
* The plugin checks your site every day and pauses analytics when another tracking service appears.
* A browser check shows you what your site actually contacts before you turn analytics on.

The plugin does not certify HIPAA compliance. Google does not sign a business associate agreement for Analytics and must never receive patient information. A visitor's Allow is not a HIPAA authorization.

== External services ==

After a visitor chooses Allow on a page that may count visits, their browser loads Google's tag from googletagmanager.com and sends the visit to google-analytics.com. Google receives the page name and address described above, the IP address, browser type and identifiers it stores in its own cookies. [Terms](https://marketingplatform.google.com/about/analytics/terms/us/), [privacy policy](https://policies.google.com/privacy).

The plugin asks GitHub (api.github.com) whether a new release exists. GitHub receives your server's address.

== Installation ==

1. Remove any other Google Analytics or Tag Manager code. In Site Kit, turn off "Place Google Analytics code"; its reports keep working.
2. Upload the ZIP under **Plugins > Add Plugin > Upload Plugin** and activate it.
3. Open **Settings > Ask First Analytics** and follow the four steps: connect, match your site, choose pages, check and turn on.

== Frequently Asked Questions ==

= Do I need a developer? =
No. The browser check runs in your own browser. A deeper developer test exists for organizations that want documented evidence, and it is optional.

= Does this make Google Analytics HIPAA compliant? =
No plugin can. It keeps analytics off private pages and limits what Google receives on the public pages you choose. Whether to measure public pages is your practice's decision.

= Why did analytics pause? =
The Status tab says why. Usually another tracking service was found, a setting changed and the browser check needs another run, or your host blocks the site from loading its own pages.

= Why did one page stop counting? =
Something that must stay out of analytics was found on it, such as a form that asks for personal details, an embedded booking tool or a password. Pages lists the reason. An ordinary edit does not stop a page; it is only flagged for you to look over.

= Google Analytics shows "Public page 12". Which page is that? =
Search for that name under Pages, or download the whole list there.

= Does it work with Site Kit? =
Yes. Turn off Site Kit's own Google Analytics code and keep it for reports.

= How do I match my theme? =
Choose "Match my site" under Appearance. It reads your colors, fonts, text size, corners and shadow, and you can change each one. There are bars, cards and a centered pop-up, a dark version, a logo or icon and simple animations. Themes can also set the `--afa-*` CSS properties.

= Does it work with page caching? =
Yes. Common page caches are cleared after changes. Clear other caches and CDNs yourself.

= Does it support the WP Consent API? =
Yes. Statistics consent is shared only on pages where analytics may run.

= What happens if I turn healthcare protections off? =
Every public page can count visits with its real title and address, after consent. Use that only for sites that do not offer health services.

== Screenshots ==

1. The banner on a therapy site, in the site's own colors.
2. Matching the banner to the site during setup.
3. Choosing pages, with reasons for the ones that stay off.
4. The browser check lists what the site contacted.

== Changelog ==

= 1.5.3 =
* Editing an included page no longer stops it from counting visits. The edit is flagged on the dashboard, the Status tab and under Pages.
* The same goes for a new link to a booking tool or portal, a chat widget, or a newsletter or search form. A form that asks for personal details, a sign-in form, an embedded booking tool or portal, tracking code or a password still stops the page.
* Pages that stopped only because they were edited start counting again after this update.

= 1.5.2 =
* When analytics is paused, the Status tab shows one numbered path with a single open step and its button. The dashboard notice and the Pages tab point to the same step.
* The browser check mentions ad blockers before it starts, and says what stopped analytics: a delayed script, a form added after loading, another tag or another script's event.
* The browser check no longer passes when Google's tag loads but no visit is seen.

= 1.5.1 =
* Fixed: consent settings printed by Site Kit's consent mode were mistaken for a second Google tag and paused analytics. They load nothing and are now accepted. A real second tag still pauses analytics.
* The page check now shows the code it found, which plugin adds it where that is known, and where to turn it off.

= 1.5.0 =
* Font, text size, corners and shadow follow your site, and you can change each one.
* New layouts: top bar and centered pop-up.
* Dark banner, always or following the visitor's device.
* A logo or icon, and entrance animations that respect reduced motion.
* Fixed: in older browsers, a private page could fail to pause another open tab.

= 1.4.0 =
* Setup is four steps with a live preview, and no developer is needed.
* The plugin checks your pages every day for forms, portals and other trackers, and pauses analytics when it finds another tracker.
* A browser check you run yourself replaces the required developer test.
* After a private page, analytics pauses until the browser closes. It was permanent.
* Plugin updates and edits to shared headers or footers no longer clear your included pages.
* New: leave out service and condition pages, look up or download neutral page names, match the banner to your site, Global Privacy Control, choices that expire after 12 months.
* Fixed: capital letters in excluded addresses, a blank site name that blocked setup, and search terms in page titles on general sites.
* Updates install only from a published release whose checksum matches.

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

= 1.5.3 =
Editing an included page no longer stops it from counting visits. You get a reminder instead.

= 1.5.2 =
Clearer steps when analytics is paused. Nothing you set up needs to be repeated.

= 1.5.1 =
Fixes a false "Google tag code was found" warning on sites that use Site Kit's consent mode. Your pages are checked again automatically.

= 1.5.0 =
More ways to style the banner. Nobody is asked again. Open Appearance and save once to pick up your site's text size and shadow.

= 1.4.0 =
Every visitor is asked again. Health and therapy sites need to include their pages again and run two short checks before analytics resumes. If you restyled the banner with your own CSS, look at it after updating.

= 1.3.0 =
Restricted healthcare mode defaults on, including upgrades. Existing consent does not approve pages or verify the Google property. Collection stays off until current approvals and site-review evidence exist. Plan synthetic commissioning and site-specific verification before relying on analytics.

= 1.2.0 =
Version 1.2.0 introduces new layout options for the consent prompt, a dynamic block for block themes, improved CSS handling using cascade layers, and new extensibility hooks for developers.
