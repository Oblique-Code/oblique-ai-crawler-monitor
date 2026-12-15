#!/usr/bin/env bash
# End to end: real requests through WordPress, then read what was logged.
# Usage: test-http.sh <wordpress-dir> <base-url>
set -uo pipefail

WP_DIR="$1"
BASE="$2"
FAIL=0
N=0
GPT='Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'
MU="$WP_DIR/wp-content/mu-plugins/oais-test-proxy.php"

wpq() { wp --path="$WP_DIR" "$@" 2>/dev/null; }
reset_log() { wpq eval 'global $wpdb; $wpdb->query( "DELETE FROM " . Oblique_Logger::get_requests_table() ); $wpdb->query( "DELETE FROM " . Oblique_Logger::get_hits_table() );'; }
last_ip() { wpq eval 'global $wpdb; echo $wpdb->get_var( "SELECT ip_address FROM " . Oblique_Logger::get_requests_table() . " ORDER BY id DESC LIMIT 1" );'; }
count_rows() { wpq eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . Oblique_Logger::get_requests_table() );'; }
check() { # expected actual message
	N=$((N + 1))
	if [ "$1" = "$2" ]; then echo "  ok    $3"; else echo "  FAIL  $3 (expected '$1', got '$2')"; FAIL=$((FAIL + 1)); fi
}

reset_log
echo "Detection"
curl -s -o /dev/null -A "$GPT" "$BASE/"
check 1 "$(count_rows)" "GPTBot request logged"
curl -s -o /dev/null -A 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0 Safari/537.36' "$BASE/"
check 1 "$(count_rows)" "browser request not logged"
curl -s -o /dev/null -A "$GPT" "$BASE/no-such-page-oais/"
check 1 "$(count_rows)" "404 not logged"
curl -s -o /dev/null -A "$GPT" "$BASE/?feed=rss2"
check 1 "$(count_rows)" "feed not logged"
curl -s -o /dev/null -A "$GPT" "$BASE/?rest_route=/"
check 1 "$(count_rows)" "REST request not logged"

echo
echo "Spoofed headers on a direct request"
curl -s -o /dev/null -A "$GPT" -H 'X-Forwarded-For: 8.8.8.8' "$BASE/"
check 127.0.0.0 "$(last_ip)" "X-Forwarded-For ignored: REMOTE_ADDR stored (anonymised)"
curl -s -o /dev/null -A "$GPT" -H 'Forwarded: for=8.8.8.8' "$BASE/"
check 127.0.0.0 "$(last_ip)" "Forwarded ignored"
curl -s -o /dev/null -A "$GPT" -H 'X-Forwarded-For: <script>alert(1)</script>' "$BASE/"
check 127.0.0.0 "$(last_ip)" "malformed X-Forwarded-For ignored"

echo
echo "Behind a trusted proxy (127.0.0.1 trusted through the filter)"
mkdir -p "$(dirname "$MU")"
cat > "$MU" <<'PHP'
<?php
add_filter( 'oblique_ai_scout_trusted_proxies', function () { return array( '127.0.0.1' ); } );
PHP
curl -s -o /dev/null -A "$GPT" -H 'X-Forwarded-For: 6.6.6.6, 198.51.100.9' "$BASE/"
check 198.51.100.0 "$(last_ip)" "nearest client address from X-Forwarded-For"
curl -s -o /dev/null -A "$GPT" -H 'X-Forwarded-For: garbage' "$BASE/"
check 127.0.0.0 "$(last_ip)" "malformed header falls back to REMOTE_ADDR"
rm -f "$MU"

echo
echo "IP storage off"
wpq option update oblique_ai_scout_settings '{"retention_days":90,"ip_mode":"none"}' --format=json >/dev/null
curl -s -o /dev/null -A "$GPT" "$BASE/"
check "" "$(last_ip)" "no IP stored"
wpq option delete oblique_ai_scout_settings >/dev/null

reset_log
echo
if [ "$FAIL" -gt 0 ]; then echo "$FAIL of $N checks failed"; exit 1; fi
echo "$N checks passed"
