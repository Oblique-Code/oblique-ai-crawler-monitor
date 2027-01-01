#!/usr/bin/env bash
# Set up a throwaway WordPress (SQLite, no database server), activate the
# plugin, and run the integration tests against it.
#
# Usage: tests/integration/run.sh [wordpress-version]   (default: latest)
# OAIS_SUITES="ip robots" runs only those (all: ip robots cache core stats http uninstall).
# To run groups at the same time, give each its own OAIS_TEST_PORT.
# Needs: php, wp-cli, curl, unzip. Uses a temporary folder; nothing else is touched.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
WP_VERSION="${1:-latest}"
WORK="$(mktemp -d)"
WP_DIR="$WORK/wordpress"
PORT="${OAIS_TEST_PORT:-8899}"
SUITES="${OAIS_SUITES:-ip robots cache core stats http uninstall}"
BASE="http://127.0.0.1:$PORT"
SERVER_PID=""

cleanup() {
	if [ -n "$SERVER_PID" ]; then kill "$SERVER_PID" 2>/dev/null || true; fi
	rm -rf "$WORK"
}
trap cleanup EXIT

echo "Setting up WordPress $WP_VERSION in $WP_DIR"
mkdir -p "$WP_DIR"
wp core download --path="$WP_DIR" --version="$WP_VERSION" --quiet
curl -sfL -o "$WORK/sqlite.zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
unzip -q "$WORK/sqlite.zip" -d "$WP_DIR/wp-content/plugins"
SQLITE="$WP_DIR/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$SQLITE/db.copy" > "$WP_DIR/wp-content/db.php"

wp config create --path="$WP_DIR" --dbname=wp --dbuser=wp --dbpass=wp --skip-check --quiet
wp core install --path="$WP_DIR" --url="$BASE" --title="Crawler Monitor test" --admin_user=admin --admin_password="$(head -c 18 /dev/urandom | base64)" --admin_email=admin@example.com --skip-email --quiet
wp rewrite structure '/%postname%/' --path="$WP_DIR" --quiet
ln -s "$PLUGIN_DIR" "$WP_DIR/wp-content/plugins/oblique-ai-crawler-monitor"
wp plugin activate oblique-ai-crawler-monitor --path="$WP_DIR" --quiet

cat > "$WORK/router.php" <<'PHP'
<?php
// Serve static files as they are, and everything else through WordPress.
$root = getenv( 'WP_ROOT' );
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $path && is_file( $root . $path ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
PHP
WP_ROOT="$WP_DIR" php -S "127.0.0.1:$PORT" -t "$WP_DIR" "$WORK/router.php" >"$WORK/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 50); do
	curl -s -o /dev/null "$BASE/" && break
	sleep 0.2
done

STATUS=0
for SUITE in $SUITES; do
	echo
	echo "== $SUITE"
	if [ "$SUITE" = http ]; then
		bash "$PLUGIN_DIR/tests/integration/test-http.sh" "$WP_DIR" "$BASE" || STATUS=1
	else
		# "uninstall" drops the tables, so it must stay last.
		wp eval-file "$PLUGIN_DIR/tests/integration/test-$SUITE.php" --path="$WP_DIR" || STATUS=1
	fi
done

# PHP's own startup messages ("in Unknown on line 0", e.g. JIT vs Xdebug) come
# from the machine's PHP setup, not from WordPress or the plugin: leave them out.
WARNINGS=$(grep -iE "PHP (Warning|Notice|Deprecated|Fatal)" "$WORK/server.log" | grep -v "in Unknown on line 0" || true)
if [ -n "$WARNINGS" ]; then
	echo
	echo "PHP warnings while serving requests:"
	echo "$WARNINGS" | head -20
	STATUS=1
fi
exit "$STATUS"
