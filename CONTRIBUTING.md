# Contributing to Ask First Analytics

Welcome and thank you for considering contributing to Ask First Analytics!

## Prerequisites
- PHP 8.1+
- WordPress 6.8+

## Testing
We use dependency-free PHP tests. You can run them using the following commands:
- `php tests/page-policy-test.php`
- `php tests/admin-contract-test.php`
- `php tests/launcher-api-test.php`

## Building
To build the release ZIP file, run the following command:
`bash bin/build-zip.sh`

## Pull Request Conventions
- Submit one feature or bug fix per Pull Request.
- Include test coverage for new features or bug fixes.
- Follow the WordPress Coding Standards.

## Security
If you discover a security vulnerability within Ask First Analytics, please review our [SECURITY.md](SECURITY.md) for vulnerability reporting guidelines. Do NOT file a public issue for security vulnerabilities.
