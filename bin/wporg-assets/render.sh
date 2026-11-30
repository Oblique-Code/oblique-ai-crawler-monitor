#!/usr/bin/env bash
#
# Render WordPress.org directory images into .wordpress-org/ (synced to SVN /assets
# by the deploy workflow; never part of the plugin zip).
#
# Needs: Google Chrome/Chromium, Python 3 + Pillow.
# Usage: bin/wporg-assets/render.sh

set -euo pipefail
SRC="$(cd "$(dirname "$0")" && pwd)"
OUT="$SRC/../../.wordpress-org"
mkdir -p "$OUT"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

CHROME=$(command -v google-chrome || command -v chromium || command -v chromium-browser)
shot() { # url width height out
	"$CHROME" --headless=new --no-sandbox --disable-gpu --hide-scrollbars \
		--force-device-scale-factor=1 --window-size="$2,$3" \
		--virtual-time-budget=2000 --screenshot="$4" "$1" >/dev/null 2>&1
}

shot "file://$SRC/icon.svg"      256 256 "$TMP/icon.png"
shot "file://$SRC/banner.html"  1544 500 "$TMP/banner.png"

python3 - "$TMP" "$OUT" <<'PY'
import sys
from PIL import Image
tmp, out = sys.argv[1], sys.argv[2]

def save(img, path):
    # 256-colour palette keeps the files small; gradients stay smooth at this size.
    img.convert('RGB').quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.FLOYDSTEINBERG).save(path, optimize=True)

icon = Image.open(f'{tmp}/icon.png').convert('RGB')
save(icon, f'{out}/icon-256x256.png')
save(icon.resize((128, 128), Image.LANCZOS), f'{out}/icon-128x128.png')

banner = Image.open(f'{tmp}/banner.png').convert('RGB')
save(banner, f'{out}/banner-1544x500.png')
save(banner.resize((772, 250), Image.LANCZOS), f'{out}/banner-772x250.png')
PY

cp "$SRC/icon.svg" "$OUT/icon.svg"
ls -l "$OUT"
