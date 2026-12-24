# Ask First Analytics 1.3.0 implementation validation

Validated on 2026-10-13 in the local source checkout and the local WordPress test
site. This record qualifies the source/package and bounded installed UI checks
below; it does not approve analytics collection or certify HIPAA compliance.

| Check | Result |
|---|---|
| Dependency-free PHP contracts (`npm test`) | Passed: legacy policy, 79 healthcare cases, missing-verification denial, administration, 62 admin-action cases, 49 evidence-gate cases, launcher and header behavior |
| Admin UX checks using the real PHP view with synthetic WordPress collaborators | 56 passed: task progression, page decisions, action/review recovery, receipt import, keyboard/no-JavaScript use, live text preview, and responsive accessibility at 320/768/1280 pixels |
| Browser regressions with mocked Google endpoints | 84 passed, including responsive layouts, touch emulation, RTL, long/enlarged text, modal focus, accessibility, stale cached configuration, metadata, effective consent, storage/cookie cleanup, sensitive holds, cross-tab and navigation |
| Isolated real-tag verifier regressions | 4 passed: wire restrictions, canonical documents, prohibited-ID guard and unchanged native-fetch observation |
| Controlled actual Google tag acceptance | Passed all six lifecycle checks using a dedicated test stream, one synthetic approved path and seven sensitive paths. Production ID blocked before transport; original configuration restored. The site-specific record is kept privately. |
| PHP / JavaScript syntax and whitespace checks | Passed |
| Installed consent UI on a local WordPress site | 6 passed: five viewport journeys plus Allow/Off persistence with collection gated; see [rendering validation](consent-rendering-validation.md) |
| Protected installed-site consent controls | 8 passed: unknown/rejected choices, gated grant/withdrawal with synthetic cookie cleanup, six sensitive routes and public-return holds; external requests blocked |
| Current initial HTML diagnostic scan | 11 selected URLs checked; no competing tag observed. Does not qualify runtime/provider traffic. |
| Google property settings, portal integrations and production acceptance | Not performed; remain site-specific gates |

The real-tag suite emits a passed receipt only after completing its required
scenarios. Production collection in restricted mode additionally requires
current public-page approvals, a complete current HTML scan, a review by an
administrator with technical/legal evidence references, and a receipt matching
the exact origin, measurement ID, plugin version and captured build/content
context. Manual evidence records are not independently authenticated.

Version 1.3.0 defaults existing installations to restricted healthcare mode.
Collection stops until the required reviews are complete. The general-site mode
is an explicit opt-out from these healthcare gates, not a healthcare approval.
Purge existing page/CDN caches during upgrade; caches that serve old documents
before WordPress runs can bypass plugin controls. The new client also fails
closed when healthcare fields are missing from stale configuration.

Independent/proxied trackers, backend forwarding, remote GA configuration,
patient-session integrations, dynamic rendering, actual cache variations,
long-lived pages, browser/device coverage and live performance remain outside
local source proof. Follow [the commissioning and site acceptance protocol](healthcare-site-verification.md)
before using the release on a healthcare website.

The initial source/admin checks made no site changes. The subsequent consent UI
pass updates only the local test plugin and its theme adapter, retaining the old
plugin as a recovery copy. No production release was published. Existing bundled
development tools were reused without dependency downloads or a checkout-local
pnpm store.

The admin UX pass retains the same collection/verification protections and tab
URLs. Captured layouts were visually reviewed at desktop and phone widths;
screenshots are local fixture evidence, not images from an installed WordPress
site. See [admin journeys](admin-user-journeys.md) for the intended walkthrough.

The subsequent local GA acceptance assessment, kept privately with the site,
records the protected controls, actual test-stream lifecycle receipt, restored
configuration and remaining page/provider/human/deployment review gates. The
production stream was not used for test traffic. The passed receipt qualifies
only the removed commissioning configuration and was not imported as site
verification.
