# Contributing to Ask First Analytics

Welcome and thank you for considering contributing to Ask First Analytics!

## Prerequisites
- PHP 8.1+
- WordPress 6.8+
- Node.js and an available Playwright runtime for browser checks. Use existing
  workspace dependencies; no additional production dependency is needed.

The PHP tests need no installation. For the browser checks, install the
development dependencies with `pnpm install` or `npm install`.
The browser development dependencies are pinned to `playwright@1.62.1` and
`@axe-core/playwright@4.11.3`; use the established available runtime when it
matches rather than installing a duplicate.

## Testing
We use dependency-free PHP tests. You can run them using the following commands:
- `php tests/page-policy-test.php`
- `php tests/admin-contract-test.php`
- `php tests/launcher-api-test.php`
- `php tests/healthcare-policy-test.php`
- `php tests/verification-test.php`
- `php tests/admin-actions-test.php`

`npm test` runs the dependency-free server contract suite. `npm run test:browser`
runs the mocked browser regression suite. Those fixtures verify plugin commands,
ordering and guards; they do not establish what Google's real SDK transmits.

`npm run test:real-tag` includes a small wire-parser regression check and a
separate opt-in test against a deployed synthetic HTTPS commissioning site. It
uses the actual Google tag, never mocks tag/collection endpoints and does not
write site settings or submit forms. Without its required environment it
explicitly skips site acceptance. Partial configuration fails. Configure it using
[the verification protocol](docs/healthcare-site-verification.md#actual-google-tag-tests).

Retain the successful receipt and synthetic network evidence in private local
artifacts. Do not commit these outputs or any patient data. A skipped, failed or
incomplete receipt must never become a release/site acceptance claim. Unknown
real-wire parameters or events require review; do not broaden the verifier with
a wildcard to make a changed Google SDK pass.

After source changes, verify all affected server/client callers, exclusions,
approval/verification fingerprints, export/import records and existing UI/API
contracts. Restricted mode must fail closed when a review, current content or
storage is unavailable. Tests should distinguish a saved visitor preference
from effective collection permission. Preserve deny-only extension behavior.

Repository checks and release packaging do not qualify a site's HIPAA use.
Human page/property/legal review and actual cache, portal/session, competing-tag,
mobile/browser lifecycle and network acceptance remain separate gates.

`npm run test:admin:ux` renders the actual admin PHP with synthetic WordPress
collaborators. It covers setup states, page filters, bulk selection/outcomes,
receipt import and recovery, live text preview, keyboard/no-JavaScript behavior,
and responsive accessibility. Screenshots go to ignored `artifacts/admin-ux/`.
This provides local rendering evidence, not installed WordPress or user-study
acceptance. See [admin journeys](docs/admin-user-journeys.md).

For the rendered visitor UI on a synthetic WordPress installation, run
`AFA_SITE_UI_URL=https://your-site.local npm run test:site:ui`. Without that
variable the installed-site checks explicitly skip. The suite uses fresh browser
contexts at phone, tablet, desktop and short landscape sizes; checks unclipped
labels, 44-pixel controls, modal focus, saved rejection and accessibility; and
saves screenshots under ignored `artifacts/consent-ui/`. It blocks requests to
other origins. This is a UI check, separate from actual Google tag acceptance.
See [the rendering evidence and remaining checks](docs/consent-rendering-validation.md).

`AFA_SITE_UI_URL=https://your-site.local npm run test:site:controls` runs protected
installed-site consent and sensitive-route checks with every external request
blocked. It distinguishes the known Google Forms embed from GA/Ads attempts and
records that provider for separate review. It tests preference withdrawal and
synthetic cookie cleanup while collection remains gated; it cannot establish
withdrawal of a loaded real SDK or actual collection.

## Building
To build the release ZIP file, run the following command:
`bash bin/build-zip.sh`

## Pull Request Conventions
- Submit one feature or bug fix per Pull Request.
- Include test coverage for new features or bug fixes.
- Follow the WordPress Coding Standards.

## Security
If you discover a security vulnerability within Ask First Analytics, please review our [SECURITY.md](SECURITY.md) for vulnerability reporting guidelines. Do NOT file a public issue for security vulnerabilities.
