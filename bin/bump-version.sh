#!/usr/bin/env bash
#
# Bump the plugin version everywhere it is declared.
#
# Usage: bin/bump-version.sh 1.2.0
#
# Updates:
#   - oblique-ai-crawler-monitor.php   "Version:" header
#   - oblique-ai-crawler-monitor.php   OBLIQUE_AI_SCOUT_VERSION constant
#   - readme.txt             "Stable tag:"
# Then verifies readme.txt and CHANGELOG.md contain an entry for the version.
#
# It does NOT touch OBLIQUE_AI_SCOUT_DB_VERSION — change that by hand only
# when the database schema changes (see docs/versioning-and-release.md).

set -euo pipefail

cd "$(dirname "$0")/.."

NEW="${1:-}"
if [[ ! "$NEW" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
	echo "Usage: $0 MAJOR.MINOR.PATCH   (e.g. $0 1.2.0)" >&2
	exit 1
fi

MAIN=oblique-ai-crawler-monitor.php
OLD=$(sed -n 's/^ \* Version: *//p' "$MAIN")

sed -i.bak -E "s/^( \* Version: +).*/\1${NEW}/" "$MAIN"
sed -i.bak -E "s/(define\( 'OBLIQUE_AI_SCOUT_VERSION', ')[^']+(' \);)/\1${NEW}\2/" "$MAIN"
sed -i.bak -E "s/^(Stable tag: ).*/\1${NEW}/" readme.txt
rm -f "$MAIN.bak" readme.txt.bak

echo "Version: ${OLD} -> ${NEW}"
grep -n "Version:\|OBLIQUE_AI_SCOUT_VERSION'" "$MAIN"
grep -n "Stable tag:" readme.txt

STATUS=0
grep -q "^= ${NEW} =" readme.txt || { echo "WARNING: readme.txt has no '= ${NEW} =' changelog entry." >&2; STATUS=2; }
grep -q "^## \[${NEW}\]" CHANGELOG.md || { echo "WARNING: CHANGELOG.md has no '## [${NEW}]' entry." >&2; STATUS=2; }
exit $STATUS
