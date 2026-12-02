#!/usr/bin/env bash
#
# Build an installable release zip from the committed tree.
#
# Usage: bin/build-zip.sh            -> build/oblique-ai-crawler-monitor-<version>.zip
#
# Uses `git archive`, so only committed files are included and everything marked
# export-ignore in .gitattributes (docs, tooling, tests) is left out.

set -euo pipefail
cd "$(dirname "$0")/.."

SLUG=oblique-ai-crawler-monitor
VERSION=$(sed -n 's/^ \* Version: *//p' "$SLUG.php")
STABLE=$(sed -n 's/^Stable tag: *//p' readme.txt)

if [[ "$VERSION" != "$STABLE" ]]; then
	echo "ERROR: plugin Version ($VERSION) != readme Stable tag ($STABLE). Run bin/bump-version.sh." >&2
	exit 1
fi
if [[ -n "$(git status --porcelain)" ]]; then
	echo "WARNING: uncommitted changes are NOT included in the zip." >&2
fi

mkdir -p build
OUT="build/${SLUG}-${VERSION}.zip"
git archive --format=zip -9 --prefix="${SLUG}/" -o "$OUT" HEAD
unzip -l "$OUT"

BYTES=$(wc -c < "$OUT")
echo "Built $OUT ($((BYTES / 1024)) KB)"

# Size budget: ~30 KB today. Freemius SDK (vendor/freemius) will add ~1 MB later.
LIMIT_KB=${OAIS_ZIP_LIMIT_KB:-100}
if (( BYTES > LIMIT_KB * 1024 )); then
	echo "WARNING: zip is over ${LIMIT_KB} KB. Check for images, libraries or stray files." >&2
fi
