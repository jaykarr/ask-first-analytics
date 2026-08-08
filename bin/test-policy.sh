#!/usr/bin/env bash
set -euo pipefail

repository_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
test_file="${repository_root}/tests/page-policy-test.php"
php_binary="${ASK_FIRST_ANALYTICS_PHP:-}"

if [[ -z "${php_binary}" ]] && command -v php >/dev/null 2>&1; then
  php_binary="$(command -v php)"
fi

if [[ -z "${php_binary}" ]] || [[ ! -x "${php_binary}" ]]; then
  echo "PHP 8.1 or newer is required to run the Ask First Analytics policy tests." >&2
  echo "Set ASK_FIRST_ANALYTICS_PHP to the PHP executable path and retry." >&2
  exit 1
fi

exec "${php_binary}" "${test_file}"
