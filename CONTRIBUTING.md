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

| Command | What it covers |
|---|---|
| `npm test` | Page rules, detection, settings and records, with WordPress stand-ins. Needs only PHP. |
| `npm run test:browser` | Banner, preferences and tag behavior in Chromium with a stand-in for Google. |
| `npm run test:wordpress` | Setup, page decisions, checks and collection on a disposable WordPress site. |
| `npm run test:real-tag` | Optional. The real Google tag on an isolated copy of a site. |
| `npm run test:site:ui`, `npm run test:site:controls` | Optional. The banner and sensitive pages on a site you already have, with outside requests blocked. |

Set `AFA_CHROMIUM_PATH` to use a Chromium that is already installed, and
`AFA_TEST_WORKERS` to change how many tests run at once.

### The disposable WordPress site

```bash
AFA_WP_URL=http://localhost:8099 bash tests/wordpress/install.sh /tmp/afa-site 6.9
PHP_CLI_SERVER_WORKERS=6 php -S localhost:8099 -t /tmp/afa-site/site tests/wordpress/router.php &
AFA_WP_DIR=/tmp/afa-site/site AFA_WP_URL=http://localhost:8099 npm run test:wordpress
```

The tests erase the plugin's settings on that site between cases. Never point
them at a site you care about. Set `AFA_SCREENSHOTS` to a directory to keep
pictures of every screen.

### Rules for changes

- Extensions may add denials and never remove one.
- When content, a setting or browser storage cannot be read, analytics stays off.
- Tests distinguish a visitor's saved choice from whether a page may collect.
- Unknown parameters in the real-tag test need a review, not a wildcard. Do not
  commit its output.
- Never commit site names, measurement IDs from real sites or patient data.

## Building
To build the release ZIP file, run the following command:
`bash bin/build-zip.sh`

It writes the ZIP and its checksum to `artifacts/`. A GitHub release must attach
both files, because the updater refuses a package without a matching checksum.
Publishing a release offers it to every site at once.

Once a public key is set in `includes/class-ask-first-analytics-updates.php`, a
release also needs the `.sig` file from `bin/sign-release.php`.

## Pull Request Conventions
- Submit one feature or bug fix per Pull Request.
- Include test coverage for new features or bug fixes.
- Follow the WordPress Coding Standards.

## Security
If you discover a security vulnerability within Ask First Analytics, please review our [SECURITY.md](SECURITY.md) for vulnerability reporting guidelines. Do NOT file a public issue for security vulnerabilities.
