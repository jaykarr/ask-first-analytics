#!/usr/bin/env bash
# Installs a throwaway WordPress (SQLite, no MySQL needed) with this plugin linked in.
# Usage: tests/wordpress/install.sh <directory> [WordPress version]
# AFA_WITH_PLUGINS="google-site-kit wp-consent-api litespeed-cache" also adds the current releases from WordPress.org, not switched on.
set -euo pipefail

target="${1:?Give a directory for the test site.}"
version="${2:-6.9}"
url="${AFA_WP_URL:-http://localhost:8099}"
here="$(cd "$(dirname "$0")" && pwd)"
plugin="$(cd "$here/../.." && pwd)"

if [ -e "$target" ]; then
  echo "$target already exists. Choose a new directory." >&2
  exit 1
fi

mkdir -p "$target/download" "$target/site"
curl -fsSL "https://codeload.github.com/WordPress/WordPress/tar.gz/refs/tags/$version" | tar xz -C "$target/site" --strip-components=1
curl -fsSL "https://codeload.github.com/WordPress/sqlite-database-integration/tar.gz/refs/heads/main" | tar xz -C "$target/download" --strip-components=1

sqlite="$target/site/wp-content/plugins/sqlite-database-integration"
if [ -d "$target/download/packages/plugin-sqlite-database-integration" ]; then
  cp -RL "$target/download/packages/plugin-sqlite-database-integration" "$sqlite"
else
  cp -R "$target/download" "$sqlite"
fi
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sqlite#g" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#g" \
  "$sqlite/db.copy" > "$target/site/wp-content/db.php"
ln -s "$plugin" "$target/site/wp-content/plugins/ask-first-analytics"
for slug in ${AFA_WITH_PLUGINS:-}; do
  curl -fsSL -o "$target/download/$slug.zip" "https://downloads.wordpress.org/plugin/$slug.latest-stable.zip"
  unzip -q "$target/download/$slug.zip" -d "$target/site/wp-content/plugins"
done
mkdir -p "$target/site/wp-content/mu-plugins"
cp "$here/mu-plugin.php" "$target/site/wp-content/mu-plugins/afa-tests.php"

cat > "$target/site/wp-config.php" <<PHP
<?php
define('DB_NAME', 'test'); define('DB_USER', ''); define('DB_PASSWORD', ''); define('DB_HOST', '');
define('DB_CHARSET', 'utf8mb4'); define('DB_COLLATE', '');
foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as \$key) { define(\$key, 'test-only-' . \$key); }
define('WP_HOME', '$url'); define('WP_SITEURL', '$url');
define('WP_DEBUG', true); define('WP_DEBUG_LOG', true); define('WP_DEBUG_DISPLAY', false);
define('WP_HTTP_BLOCK_EXTERNAL', true); define('WP_ACCESSIBLE_HOSTS', '$(printf '%s' "$url" | sed -E 's#^https?://([^:/]+).*#\1#')');
define('DISABLE_WP_CRON', true); define('AUTOMATIC_UPDATER_DISABLED', true);
\$table_prefix = 'wp_';
if (! defined('ABSPATH')) { define('ABSPATH', __DIR__ . '/'); }
require_once ABSPATH . 'wp-settings.php';
PHP

php -d memory_limit=512M "$here/seed.php" "$target/site"
echo "Installed WordPress $version in $target/site for $url"
echo "Start it with: PHP_CLI_SERVER_WORKERS=6 php -S ${url#*://} -t $target/site $here/router.php"
