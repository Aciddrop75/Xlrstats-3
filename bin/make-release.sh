#!/usr/bin/env bash
#
# make-release.sh : build the release package (for whoever publishes a new version).
#
#   bin/make-release.sh [OUTPUT_FOLDER]       writes xlrstats-<VERSION>.zip and .tar.gz (default folder: ..)
#
# Leaves out everything that belongs to one installation: config/app_local.php, config/install.lock,
# config/image_sources.json, config/location.json, your logos (webroot/img/branding/), your config/games/local/*.php, logs, caches, sessions and Python caches.
# Folders named .git (CakePHP's own repositories inside vendor/) are left out.
# Change the number in the VERSION file (and 'Xlr.version' in config/app.php) before you build.

set -Eeuo pipefail
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-$(dirname "$APP_DIR")}"
VERSION="$(tr -d '[:space:]' < "$APP_DIR/VERSION")"
[ -n "$VERSION" ] || { echo "VERSION is empty" >&2; exit 1; }
command -v rsync >/dev/null || { echo "rsync is missing" >&2; exit 1; }

# Guard: a folder or file in webroot/ must never share its name with a top-level application folder.
# Apache checks the deny-all .htaccess of the real folder (vendor, config, src, tmp, logs...) BEFORE the
# rewrite to webroot/ happens, so /vendor/x.js would answer 403 on a real Apache server (php -S does not show it).
clash=0
for entry in "$APP_DIR"/webroot/*; do
    n="$(basename "$entry")"
    if [ -d "$APP_DIR/$n" ] && [ "$n" != "webroot" ]; then
        echo "ERROR: webroot/$n collides with the application folder /$n (Apache would answer 403 for /$n/...). Rename it." >&2
        clash=1
    fi
done
[ "$clash" = 0 ] || exit 1

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
NAME="xlrstats-$VERSION"
mkdir -p "$STAGE/$NAME"

rsync -a \
    --exclude=.git/ --exclude=/webroot/img/branding/ \
    --exclude=/config/app_local.php --exclude=/config/install.lock --exclude=/config/image_sources.json --exclude=/config/location.json \
    --exclude='/config/games/local/*.php' \
    --exclude='/logs/*' --exclude='/tmp/*' \
    --exclude='__pycache__/' --exclude='*.pyc' --exclude='/urt43-maps-for-profile.txt' \
    --exclude='*.part' --exclude='*.tmp' \
    "$APP_DIR/" "$STAGE/$NAME/"

# empty skeleton folders the application needs
mkdir -p "$STAGE/$NAME/logs" "$STAGE/$NAME/tmp/cache/models" "$STAGE/$NAME/tmp/cache/persistent" \
         "$STAGE/$NAME/tmp/cache/views" "$STAGE/$NAME/tmp/sessions" "$STAGE/$NAME/tmp/tests"
cp "$APP_DIR/logs/.htaccess" "$STAGE/$NAME/logs/.htaccess" 2>/dev/null || true
cp "$APP_DIR/tmp/.htaccess" "$STAGE/$NAME/tmp/.htaccess" 2>/dev/null || true
# git does not keep empty folders: a .gitkeep in each keeps them in a clone of the repository
for d in logs tmp/cache tmp/sessions tmp/tests; do : > "$STAGE/$NAME/$d/.gitkeep"; done
chmod +x "$STAGE/$NAME/bin/cake" "$STAGE/$NAME/bin/"*.sh 2>/dev/null || true

mkdir -p "$OUT"
rm -f "$OUT/$NAME.zip" "$OUT/$NAME.tar.gz"
( cd "$STAGE" && tar -czf "$OUT/$NAME.tar.gz" "$NAME" )
if command -v zip >/dev/null; then
    ( cd "$STAGE" && zip -qr "$OUT/$NAME.zip" "$NAME" )
else
    echo "zip is not installed: only the .tar.gz was built" >&2
fi
echo "Built:"; ls -l "$OUT/$NAME".* | sed 's/^/  /'
