# Consent rendering validation

The 2026-10-13 rendering pass covers the visitor prompt, preferences dialog and
privacy-choice launcher in the next 1.3.0 iteration. This is usability/rendering
evidence, not approval to collect analytics or a HIPAA certification.

## Changes

- Long decision labels wrap without clipping, both actions retain equal height,
  and decision buttons and privacy links have a 44-pixel target by default.
- Cards stack their decisions on narrow screens, and RTL banners/centered cards
  remain inside the viewport. Short windows allow the panel to scroll.
- Preferences use a native modal dialog: the page behind it is inert, the checked
  radio receives focus, Tab stays inside, and Escape/Save/Cancel restore focus.
  Storage errors and unavailable notices announce inside the open dialog.
  A failed save also stops an already loaded tag and removes the previous grant
  when storage permits; it never reloads into a grant that could not be revoked.
- The fixed fallback launcher hides while a prompt or dialog is displayed, so it
  cannot obscure an action. After a banner decision, focus moves to a visible
  privacy launcher.
- The test site's theme adapter preserves its compact dark strip and pill styling,
  with wrapped labels and 44-pixel decision/launcher targets. Its previous
  28-pixel decisions clipped the rejection label at 320 and 390 pixels.

## Reproduce

Results: 84 source browser regressions and all PHP contracts passed. The
installed WordPress checks passed at all five sizes below, plus an Allow/Off
journey confirming saved preferences while healthcare review blocks collection.
Screenshots were visually inspected for the desktop strip, phone prompt/dialog
and short landscape dialog. No serious/critical Axe findings or page-script
errors occurred during these installed UI journeys.

```sh
npm test
npm run test:browser
AFA_SITE_UI_URL=https://your-site.local npm run test:site:ui
```

The browser regression fixture covers 320/390/768/1280-pixel widths and short
landscape, long labels, enlarged text, LTR/RTL, banner/card positions, native
modal interaction, touch emulation, unavailable service, storage failure, and
consent/privacy lifecycle. It uses mocked Google endpoints.

The opt-in installed-site suite checks the site's actual HTML and styles at
320x640, 390x844, 768x1024, 1440x900 and 667x320. Fresh contexts exercise rejection,
preferences, keyboard containment, Save/Escape, reload persistence, viewport
bounds, unobscured controls and serious/critical Axe findings. Screenshots and
small per-viewport records go to ignored `artifacts/consent-ui/`.
The additional Allow/Off case requires a restricted page awaiting review and
explicitly skips if that condition does not apply.

All external origins are blocked during installed UI checks. No Google tag is
loaded or site form is submitted. These checks cannot qualify real Google
transmissions. Browser choices exist only in disposable test contexts.

The local test installation is upgraded from 1.2.1 to this iteration with its
existing settings retained. Restricted healthcare mode defaults on for legacy
settings; collection remains blocked while page/site reviews are outstanding.
No eligibility approvals or Google property settings are changed for UI testing.
The pre-upgrade plugin is retained under ignored artifacts for recovery.
WordPress reported the `local` environment and a custom block theme.
The settings fingerprint matched before and after the update, including the
existing enabled switch and consent version. Served configuration reported
`healthcareMode: true` and `analyticsAllowed: false`; the HTTP response included
`Referrer-Policy: no-referrer` and `Cache-Control: private, no-store, max-age=0`.

## Still requires site-specific verification

- Exercise Safari/iOS, Firefox and real phones, including safe-area insets,
  browser chrome, orientation changes and assistive technology. Chromium device
  emulation does not establish hardware behavior.
- Review every theme/CSS override, translated/custom notice and label, selected
  prompt position, privacy link, and persistent control. Layered plugin styles
  intentionally allow themes to override presentation and can lose usability
  when overridden. Test the installed site after theme/plugin updates.
- Check modal behavior alongside site menus, other dialogs, sticky navigation,
  third-party widgets, and any wrappers with transforms or clipping.
- Purge and validate actual page/CDN/browser caches after rollout. Confirm the
  served plugin version and asset URLs belong to the tested build.
- If every browser storage mutation is blocked, the plugin stops collection in
  the current document but cannot persist that restriction across later manual
  navigation. Resolve the browser restriction and reset its site data before
  resuming tests. This limitation is exercised by a regression.
- Complete [healthcare commissioning](healthcare-site-verification.md), actual
  Google tag/network acceptance, GA property/legal review and patient-session
  integrations independently. Passing UI tests leaves these gates outstanding.
