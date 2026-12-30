# Ask First Analytics

Google Analytics 4 for WordPress sites that ask first, with extra protections
for health and therapy practices.

- Nothing from Google is on the page until a visitor chooses **Allow**.
- Forms, booking tools, client portals and other private pages never load
  analytics.
- On a health or therapy site, only pages you have looked at and included can
  count a visit, and Google receives a neutral name such as "Public page 12"
  instead of the real title and address.
- The banner picks up your site's own colors and corners, and keeps both choices
  equal and readable.

The plugin does not certify HIPAA compliance. Google does not sign a business
associate agreement for Analytics and must never receive patient information. A
visitor's Allow is a courtesy to the visitor, not a HIPAA authorization. The
decision to use analytics on a public page stays with the practice.

## Screenshots

| Banner | Guided setup |
|---|---|
| ![Banner on a therapy site](assets/screenshots/screenshot-1.jpg) | ![Matching the banner to the site](assets/screenshots/screenshot-2.jpg) |

| Choosing pages | Checks |
|---|---|
| ![Page list](assets/screenshots/screenshot-3.jpg) | ![Browser check results](assets/screenshots/screenshot-4.jpg) |

## Requirements

- WordPress 6.8 or newer and PHP 8.1 or newer with the DOM extension
- A GA4 measurement ID beginning with `G-`
- _(Optional)_ [WP Consent API](https://wordpress.org/plugins/wp-consent-api/)
  to share the visitor's choice with other plugins

## Install

1. Remove any other Google Analytics or Tag Manager code. In Site Kit, turn off
   **Place Google Analytics code**; its reports keep working.
2. Upload the ZIP under **Plugins > Add Plugin > Upload Plugin** and activate it.
3. Open **Settings > Ask First Analytics** and follow the four steps:

| Step | What happens |
|---|---|
| Connect | Paste the measurement ID and follow the short list of Google settings to turn off. |
| Match your site | The banner preview shows your own home page. Keep the matched colors or pick your own. |
| Choose pages | The plugin loads your public pages and sorts them: ready to review, worth a closer look, or kept off. Include the ones you looked at. |
| Check and turn on | Your browser opens the site as a new visitor, makes each choice and lists the tracking services it contacted. When it passes, **Turn on** unlocks. |

[The setup guide](docs/setup-guide.md) explains each screen, what pauses
analytics and how to recover.

### Upgrading from 1.3.0 or earlier

- Every visitor is asked once more.
- Included pages need one new look, and the two checks need one run. Until then
  a health or therapy site does not collect.
- The developer test record is now optional. An old record is kept but no longer
  switches analytics on or off.
- Visitors whose browser was paused permanently by 1.3.0 are released.
- If you restyled the banner with your own CSS selectors, check it. Setting the
  `--afa-*` properties still works; overriding individual rules now needs more
  specificity. See [Styling](#styling).
- To go back, reinstall the earlier ZIP. Settings are kept, but 1.3.0 asks
  for its own page approvals and site review again.

## The privacy control

Visitors need a way to change their mind. In a block theme, add the **Analytics privacy choices** block to a footer or
other persistent template part. Its sidebar settings provide a label and
button-or-link presentation without code.

The equivalent shortcode is:

```text
[ask_first_analytics_privacy_choices]
```

Themes may render the same button directly:

```php
<?php
if (function_exists('ask_first_analytics_render_privacy_choices_button')) {
    ask_first_analytics_render_privacy_choices_button([
        'label'   => 'Cookie preferences',
        'class'   => 'site-footer__privacy-link',
        'element' => 'a',
    ]);
}
?>
```

The function echoes by default and also returns the generated HTML. Pass
`'echo' => false` to return without echoing. Supported arguments are `label`,
`class` (a string or array), `element` (`button` or `a`), and an optional
anchor `href`. Existing no-argument calls remain compatible. The final markup
passes through `ask_first_analytics_launcher_html` with the normalized
arguments as the second filter parameter.

If the theme does not place a control, the plugin adds one. Under **Appearance**
it can float in either corner or sit below the footer. Code can choose too:

```php
add_filter(
    'ask_first_analytics_fallback_position',
    static fn (): string => 'bottom-left'
);
```

The banner can be a full-width bar at the bottom (the default) or the top, a card
on the left, center or right, or a centered pop-up. The bars reserve their own
space, and the top bar moves a fixed site header down until the visitor chooses.

The pop-up covers the page until the visitor answers. Both choices stay the same
size and neither is preselected. Escape closes it until the visitor opens a new
tab, stores no answer and leaves analytics off. Pages where analytics never
runs, such as a contact page, show a card instead, so nobody looking for help is
stopped by it.

## When analytics stays off

Always:

- admin, REST, feeds, previews, error pages, search results and private or
  password-protected content;
- logged-in users, unless you change that setting;
- pages, addresses, content types and blocks you excluded, and pages marked
  **Sensitive page: disable analytics** in the editor.

With healthcare protections on, which is the default:

- pages nobody has included. An included page keeps counting after an edit, and
  the plugin asks you to look it over;
- pages with a form that asks for personal details, a sign-in form, a booking or
  portal embed, or an address such as `/intake` or `/thank-you`. These cannot be
  included;
- for the rest of the browser session after a visitor opens a form, intake or
  portal page. Allow does not end the pause; closing the browser does;
- everywhere, while the page check sees another tracking service, while it is
  out of date, or after a settings change until the browser check passes again.

Pages that only link to a booking tool or portal, or have a newsletter or search
form, ask for a closer look and can be included. If one of these appears on a page
you already included, it is flagged and the page keeps counting.

**Leave out service and condition pages** is a switch at the top of **Pages**.
Off is the standard setting. On is the conservative one: pages about the care you
provide stay off, following
[Google's guidance for organizations covered by HIPAA](https://support.google.com/analytics/answer/13297105).
The plugin guesses from titles and addresses, and you can correct each page.

Site code can only add denials, never remove one:

```php
add_filter(
    'ask_first_analytics_allowed',
    static function (bool $allowed, array $context): bool {
        return str_starts_with($context['path'], '/private-area') ? false : $allowed;
    },
    10,
    2
);
```

If a portal or scheduler runs on your own domain, return `true` from
`ask_first_analytics_sensitive_context` while a patient session is open, and call
`window.AskFirstAnalytics.suppress()` before showing sensitive content without a
page load.

## What Google receives

| | Healthcare protections on | Off |
|---|---|---|
| Page title | `Public page 12` | the page's own title |
| Page address | `/analytics/page-12/` | the address without its query and fragment |
| Referrer | empty | empty |
| Events | one `page_view`, plus what Google adds, such as `session_start` | the same |
| Advertising | denied | denied |

Google also receives what any request carries, such as the IP address and browser
type, and sets its own cookies. The neutral name is data minimization, not
de-identification. **Pages** shows which page each name belongs to, finds a page
when you search for "Public page 12", and offers the whole list as a CSV.

The plugin turns off automatic page views and Google Signals in the tag itself.
Enhanced measurement is a setting in your Google account that the plugin cannot
read, so the browser check looks for its events and says when it is still on.

## Visitor choice

- The choice is stored under `ask_first_analytics_consent` in the visitor's own
  browser and is never sent to WordPress or a consent service.
- It is asked again after 12 months, and when the wording, the privacy policy or
  the measurement ID changes.
- Turning analytics off stops collection, removes the `_ga` cookies and reloads
  the page without the tag. If the browser refuses to store a choice, analytics
  stays off.
- Global Privacy Control is respected: the visitor is treated as having said no
  unless they choose Allow themselves.
- Consent Mode v2 grants `analytics_storage` only.
- With the WP Consent API, statistics consent is shared only where analytics may
  run. Other plugins may ignore it.

## Styling

**Appearance** covers most sites. It reads colors, fonts, text size, corners and
shadow from your site, and you can change each one. What you leave alone keeps
the site's value. The site is read again whenever you save that screen, so save
it once after you change your theme. Text that would be hard to read is corrected.

- **Light or dark:** the same as your site, always dark, or following the
  visitor's device. Dark colors are worked out from your site's own.
- **Logo or icon:** your site logo or icon, a picture from the media library, or
  a simple shield or chart. Dark banners put pictures on your light background
  color, because most logos are drawn for it.
- **Animation:** fade, slide or grow, on the way in only. Visitors who ask their
  device for less motion never see it.

If your site has its own dark mode switch, choose **Follow the visitor's device**
and let the switch set `data-afa-scheme="dark"` or `"light"` on the `<html>`
element. It wins over the device.

Theme code can set the same properties. Any ordinary rule wins over the
settings screen:

```css
:root {
  --afa-font-body: var(--site-font-body, inherit);
  --afa-font-heading: var(--site-font-display, inherit);
  --afa-text: #1d2327;
  --afa-muted: #50575e;
  --afa-surface: #fffdf8;
  --afa-border: #8c8f94;
  --afa-link: #135e96;
  --afa-primary-bg: #1d2327;
  --afa-primary-text: #ffffff;
  --afa-focus: #2271b1;
  --afa-radius: 6px;
  --afa-button-radius: var(--afa-radius);
  --afa-font-size: 16px;
  --afa-shadow: 0 12px 40px rgb(0 0 0 / 18%);
  --afa-card-width: 416px;
  --afa-popup-width: 520px;
  --afa-media-height: 40px;
  --afa-motion-duration: 320ms;
  --afa-control-height: 44px;
  --afa-control-font-size: calc(var(--afa-font-size) * 0.9375);
  --afa-launcher-height: var(--afa-control-height);
  --afa-launcher-padding: 12px 16px;
  --afa-launcher-font-size: 15px;
}
```

The banner and panel reset the theme's button, heading and link styles, so the
two choices stay the same size and readable in any theme. To override a single
rule anyway, match that specificity:

```css
[data-afa-part="title"]:not(#_):not(#_) { font-size: 18px; }
```

A control you place in your own footer is styled weakly on purpose, so the footer
can restyle it with ordinary rules.

Stable selectors are `[data-afa-component="prompt"]`, `preferences` and
`launcher`, and `[data-afa-part="title"]`, `description`, `media`, `actions`, `choice`,
`policy`, `status` and `launcher`. Class names may change. Do not hide or weaken
either choice.

`examples/` has token files for block themes, classic themes and page builders.

## Hooks

| Hook | Purpose |
|---|---|
| `ask_first_analytics_allowed` | Deny analytics for a request. Receives `bool $allowed`, `array $context`. |
| `ask_first_analytics_sensitive_context` | Return `true` during a patient or portal session. Denies the page and pauses the browser session. |
| `ask_first_analytics_sensitive_providers` | Add booking, form or portal services as `['host.example' => 'Name']`. Built-in ones cannot be removed. |
| `ask_first_analytics_builder_meta_keys` | Add post meta keys where a page builder keeps its content, so changes there are noticed. |
| `ask_first_analytics_purge_page_cache` | Action. Clear a page cache the plugin does not know about. |
| `ask_first_analytics_review_context` | Add integration versions to the developer test record. Never patient or visitor data. |
| `ask_first_analytics_consent_config` | Change the banner configuration. Protections are applied again afterward. |
| `ask_first_analytics_settings_defaults` | Change default settings, for example from a must-use plugin. |
| `ask_first_analytics_launcher_html` | Change the privacy control's markup. |
| `ask_first_analytics_fallback_position` | `bottom-left` or `bottom-right`. |
| `ask_first_analytics_footer_priority` | `wp_footer` priority of the banner. Default `1`. |

In the browser, `window.AskFirstAnalytics` has `getState()`,
`getEffectiveState()`, `isSuppressed()`, `suppress()` and `openPreferences()`.

## Limits

- The page check loads pages from your own server and reads the HTML. A tracker
  that another script adds later is caught by the browser check, and only on the
  pages it opens.
- Single-page navigation is not supported. When a script changes the address,
  analytics stops on that page.
- A cached page stops counting visits when the page check behind it expires, after
  seven days at most.
  Known page caches are cleared after changes; clear others yourself.
- Turning analytics off cannot reach a tab that is already open.

## Development

```bash
npm install
npm test                  # PHP rules, no WordPress needed
npm run test:browser      # Banner and tag behavior with a stand-in for Google
npm run test:wordpress    # Setup and collection on a disposable WordPress site
bash bin/build-zip.sh
```

[CONTRIBUTING.md](CONTRIBUTING.md) explains the disposable site and the optional
test against the real Google tag. Release notes for testing are in
[docs/release-validation-1.5.0.md](docs/release-validation-1.5.0.md).

## Changelog

### 1.5.3

- Editing an included page no longer stops it from counting visits. The edit is
  flagged on the dashboard, the Status tab and under Pages.
- The same goes for a new link to a booking tool or portal, a chat widget, or a
  newsletter or search form. A form that asks for personal details, a sign-in
  form, an embedded booking tool or portal, tracking code or a password still
  stops the page.
- Pages that stopped only because they were edited start counting again after
  this update.

### 1.5.2

- When analytics is paused, the Status tab shows one numbered path with a single
  open step and its button. The dashboard notice and the Pages tab point to the
  same step.
- The browser check mentions ad blockers before it starts, and says what stopped
  analytics: a delayed script, a form added after loading, another tag or
  another script's event.
- The browser check no longer passes when Google's tag loads but no visit is
  seen.

### 1.5.1

- Fixed: consent settings printed by Site Kit's consent mode were mistaken for a
  second Google tag, both by the page check and in the visitor's browser. They
  load nothing and are now accepted. A real second tag still pauses analytics.
- The page check shows the code it found, which plugin adds it where that is
  known, and where to turn it off.

### 1.5.0

- Font, text size, corners and shadow follow the site, and each can be changed on
  the Appearance screen.
- New layouts: a top bar that does not cover a fixed site header, and a centered
  pop-up that works by keyboard and never blocks pages where analytics is off.
- A dark banner, always or following the visitor's device.
- A logo or icon, and entrance animations that respect reduced motion.
- Fixed: in browsers without BroadcastChannel, a private page could fail to pause
  another open tab.

### 1.4.0

- Setup is four steps with a live preview of your own site, and an owner can
  finish it without a developer.
- A page check runs daily and after changes. It recognizes about 60 form,
  booking and portal services and 24 trackers, and pauses analytics when another
  tracker appears.
- A browser check replaces the developer test as the requirement for turning
  analytics on. The developer test remains as an optional record.
- The pause after a private page lasts for the browser session. It was permanent.
- Included pages stay included through plugin updates and through edits to
  shared headers and footers.
- A switch leaves service and condition pages out.
- Neutral names can be looked up and downloaded with their real pages.
- The banner matches the site's colors and corners and looks the same in every
  theme.
- Global Privacy Control is respected, and choices expire after 12 months.
- Fixed: excluded addresses ignored capital letters, enabling could be refused
  when the site name was blank, and general sites could report search terms in a
  page title.
- Updates install only from a published release whose checksum matches.

### 1.3.0

- Added a task-based Setup checklist, clearer page decisions and status, live
  consent text preview, receipt file loading, and recoverable review/action errors.
- Default restricted healthcare mode requires current public-page approval and
  human site review with an actual Google tag acceptance receipt.
- Replaced raw healthcare page metadata with neutral static values; strengthened
  patient/session, query, referrer and dynamic-navigation denials.
- Kept effective shared consent denied in blocked contexts and hardened
  withdrawal, cookie cleanup, storage failure and tab/lifecycle restrictions.
- Added review export/staleness gates, real-wire tests and a site-specific
  verification, risk-analysis and incident protocol.

### 1.2.1

- Refactored consent prompt layout into a condensed full-width banner default
- Added left (`card-left`), center (`card-center`), and right (`card-right` / `corner`) card alignment variants
- Added admin settings for customizable Accept (`grant_button_label`) and Decline (`deny_button_label`) button text

### 1.2.0

- Moved public component CSS into a cascade layer and removed blanket armor
- Added shared control and launcher-specific physical-dimension tokens
- Added a configurable launcher API with link, label, class, return, and filter support
- Added bottom-banner and corner-card prompt layouts plus fallback-corner controls
- Added a dynamic Privacy Choices block for block-theme footers
- Documented stable component parts and the reusable site-adapter pattern
- Added extensibility filters for consent config, settings defaults, and footer priority
- Added generic theme adapter examples for block, classic, and builder themes

### 1.1.0

- Added a four-tab administration screen with an at-a-glance readiness summary
- Added read-only Site Kit configuration detection and same-origin HTML checks
- Added a searchable content inventory with explainable exclusion suggestions
- Automated consent-generation renewal after material configuration changes
- Prevented enabling the loader while known duplicate-tag blockers remain

### 1.0.0

- Initial consent-first GA4 loader
- Versioned browser-local preference
- Sensitive-page policy and editor override
- Accessible prompt, preference panel, shortcode, and fallback control
- Theme-token adapter contract
- Deterministic browser and release-package tests

