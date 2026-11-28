#!/usr/bin/env bash
#
# upgrade.sh : put a new XLRstats release over the installed one (Linux, macOS, WSL, Git Bash).
#
#   bin/upgrade.sh [--dry-run] [--yes] [--no-backup] [--no-geoip] RELEASE
#
#   RELEASE      the release package: a .zip, .tar.gz or .tgz file, or an already unpacked folder.
#   --dry-run    only show what would change; nothing is touched.
#   --yes        do not ask for confirmation (for scripts).
#   --no-backup  skip the backup of the installed version (not recommended).
#   --no-geoip   do not download the IP location database at the end (see step 6).
#
# What it does:
#   1. checks that this PHP can run the new release (PHP version and extensions),
#   2. saves the installed version as a .tar.gz (default folder: ../xlrstats-backups, change it with
#      XLR_UPGRADE_BACKUP_DIR=/some/folder),
#   3. replaces the program files (src, vendor, plugins, templates, webroot, bin, ...) with the new ones,
#   4. keeps YOUR files: config/app_local.php, config/install.lock, config/image_sources.json, config/location.json, config/games/local/,
#      logs/, tmp/, your own logos in webroot/img/branding/ and every picture below webroot/img/games/ (only
#      pictures that do not exist yet are added),
#   5. empties the cache,
#   6. downloads the current IP location database (DB-IP: free, no key) when the installed one is missing or
#      old, so the map and flags are right from the first page view.
#
# Your database is not touched. If a release needs database changes, its release notes say so.
# Needs: bash, rsync, tar, php, and unzip for .zip packages (sudo apt install rsync unzip).

set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
BACKUP_DIR="${XLR_UPGRADE_BACKUP_DIR:-$(dirname "$APP_DIR")/xlrstats-backups}"
DRY=0; YES=0; BACKUP=1; GEOIP=1; RELEASE=""

die() { echo "ERROR: $*" >&2; exit 1; }
say() { echo "$*"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --dry-run) DRY=1 ;;
        --yes|-y) YES=1 ;;
        --no-backup) BACKUP=0 ;;
        --no-geoip) GEOIP=0 ;;
        -h|--help) sed -n '2,24p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
        -*) die "unknown option $1 (see --help)" ;;
        *) [ -z "$RELEASE" ] || die "give one release only"; RELEASE="$1" ;;
    esac
    shift
done
[ -n "$RELEASE" ] || die "usage: bin/upgrade.sh [--dry-run] [--yes] RELEASE.zip   (see --help)"
[ -e "$RELEASE" ] || die "$RELEASE does not exist"

command -v rsync >/dev/null || die "rsync is missing: sudo apt install rsync"
command -v tar >/dev/null   || die "tar is missing"
command -v "$PHP_BIN" >/dev/null || die "php is missing (or set PHP_BIN=/path/to/php)"
[ -f "$APP_DIR/bin/cake.php" ] && [ -d "$APP_DIR/src" ] || die "$APP_DIR does not look like an XLRstats folder"
[ -f "$APP_DIR/config/install.lock" ] || say "NOTE: config/install.lock is missing: this folder looks like it was never installed."

WORK="$(mktemp -d "${TMPDIR:-/tmp}/xlr-upgrade.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT

# ---- 1. unpack ------------------------------------------------------------------------------------------------
if [ -d "$RELEASE" ]; then
    SRC="$RELEASE"
else
    case "$RELEASE" in
        *.zip) command -v unzip >/dev/null || die "unzip is missing: sudo apt install unzip"; unzip -q "$RELEASE" -d "$WORK/new" ;;
        *.tar.gz|*.tgz) mkdir "$WORK/new"; tar -xzf "$RELEASE" -C "$WORK/new" ;;
        *) die "RELEASE must be a .zip, .tar.gz or .tgz file or a folder" ;;
    esac
    SRC="$WORK/new"
fi
# the package may have one folder around everything
ROOT=""
for candidate in "$SRC" "$SRC"/* "$SRC"/*/*; do
    if [ -f "$candidate/bin/cake.php" ] && [ -f "$candidate/src/Application.php" ]; then ROOT="$candidate"; break; fi
done
[ -n "$ROOT" ] || die "this does not look like an XLRstats release (bin/cake.php or src/Application.php missing)"

OLD_VERSION="$(tr -d '[:space:]' < "$APP_DIR/VERSION" 2>/dev/null || true)"; OLD_VERSION="${OLD_VERSION:-unknown}"
NEW_VERSION="$(tr -d '[:space:]' < "$ROOT/VERSION" 2>/dev/null || true)"; NEW_VERSION="${NEW_VERSION:-unknown}"
say "Installed version : $OLD_VERSION   ($APP_DIR)"
say "New version       : $NEW_VERSION"
if [ "$OLD_VERSION" = "$NEW_VERSION" ] && [ "$NEW_VERSION" != unknown ] && [ "$YES" -eq 0 ]; then
    read -r -p "The versions are the same. Continue anyway? [y/N] " a; [ "$a" = y ] || [ "$a" = Y ] || exit 0
fi

# ---- 2. can this PHP run the new release? ---------------------------------------------------------------------
if [ -f "$ROOT/vendor/composer/platform_check.php" ]; then
    say "Checking PHP $("$PHP_BIN" -r 'echo PHP_VERSION;') against the new release ..."
    if ! "$PHP_BIN" -r 'require $argv[1];' "$ROOT/vendor/composer/platform_check.php" 2>"$WORK/platform.txt"; then
        cat "$WORK/platform.txt" >&2
        die "this PHP cannot run the new release (see above). Nothing was changed."
    fi
    say "  OK (note: the web server may use a different PHP than the command line; phpinfo() shows which)."
fi

# ---- 3. what is kept ------------------------------------------------------------------------------------------
KEEP=(
    --exclude=/config/app_local.php
    --exclude=/config/install.lock
    --exclude=/config/image_sources.json
    --exclude=/config/location.json
    --exclude=/config/games/local/
    --exclude=/logs/
    --exclude=/tmp/
    --exclude=/webroot/img/games/
    --exclude=/webroot/img/branding/
    --exclude=/.git/
)
RSYNC=(rsync -rlt --delete --no-owner --no-group "--chmod=D755,F644")

if [ "$DRY" -eq 1 ]; then
    say; say "Dry run: these files would change (nothing is touched):"
    "${RSYNC[@]}" -n -i "${KEEP[@]}" "$ROOT/" "$APP_DIR/" | grep -v '^\.d' | sed 's/^/  /' | head -200
    exit 0
fi

if [ "$YES" -eq 0 ]; then
    say
    read -r -p "Upgrade $APP_DIR from $OLD_VERSION to $NEW_VERSION now? [y/N] " a
    [ "$a" = y ] || [ "$a" = Y ] || { say "Cancelled."; exit 0; }
fi

# ---- 4. backup ------------------------------------------------------------------------------------------------
if [ "$BACKUP" -eq 1 ]; then
    mkdir -p "$BACKUP_DIR" || die "cannot create $BACKUP_DIR (set XLR_UPGRADE_BACKUP_DIR)"
    FILE="$BACKUP_DIR/xlrstats-$OLD_VERSION-$(date +%Y%m%d-%H%M%S).tar.gz"
    say "Backing up the installed version to $FILE ..."
    tar -czf "$FILE" -C "$APP_DIR" --exclude=./tmp/cache --exclude=./tmp/sessions --exclude=./logs . || die "backup failed, nothing was changed"
    chmod 600 "$FILE" || true
fi

# ---- 5. copy --------------------------------------------------------------------------------------------------
say "Copying the new files ..."
"${RSYNC[@]}" "${KEEP[@]}" "$ROOT/" "$APP_DIR/"
mkdir -p "$APP_DIR/config/games/local" "$APP_DIR/webroot/img/games" "$APP_DIR/tmp/cache" "$APP_DIR/tmp/sessions" "$APP_DIR/logs"
# pictures: only add what does not exist yet, never overwrite a picture of yours
if [ -d "$ROOT/webroot/img/games" ]; then
    rsync -rlt --no-owner --no-group --ignore-existing "--chmod=D755,F644" "$ROOT/webroot/img/games/" "$APP_DIR/webroot/img/games/"
fi
[ -f "$ROOT/config/games/local/README.txt" ] && rsync -t --ignore-existing "$ROOT/config/games/local/README.txt" "$APP_DIR/config/games/local/README.txt" || true
chmod +x "$APP_DIR/bin/cake" "$APP_DIR/bin/"*.sh 2>/dev/null || true

# ---- 6. cache -------------------------------------------------------------------------------------------------
find "$APP_DIR/tmp/cache" -type f ! -name '.*' -delete 2>/dev/null || true
"$PHP_BIN" "$APP_DIR/bin/cake.php" cache clear_all >/dev/null 2>&1 || true

# ---- 7. IP location data (free DB-IP database, no account and no key) ----------------------------------------
if [ "$GEOIP" -eq 1 ]; then
    say "Checking the IP location database (about 100 MB when it has to be downloaded) ..."
    GEOIP_CMD=("$PHP_BIN" "$APP_DIR/bin/cake.php" geoip update)
    command -v timeout >/dev/null && GEOIP_CMD=(timeout 900 "${GEOIP_CMD[@]}")
    # as root, run it as the owner of tmp/ so the web server can replace the file later
    OWNER="$(stat -c %U "$APP_DIR/tmp" 2>/dev/null || true)"
    if [ "$(id -u)" -eq 0 ] && [ -n "$OWNER" ] && [ "$OWNER" != root ] && command -v runuser >/dev/null; then
        GEOIP_CMD=(runuser -u "$OWNER" -- "${GEOIP_CMD[@]}")
    fi
    "${GEOIP_CMD[@]}" 2>&1 | sed 's/^/  /' || say "  (not done: you can do it later in the Dashboard under Map & location data)"
fi

say
say "Done: XLRstats is now at version $NEW_VERSION."
[ "$BACKUP" -eq 1 ] && say "The old version is saved in $FILE"
say
say "If you ran this as root, give the files back to the web server user, for example:"
say "  sudo chown -R www-data:www-data $APP_DIR/config $APP_DIR/tmp $APP_DIR/logs $APP_DIR/webroot/img"
say "Now open the site (and the dashboard) in the browser and press Ctrl+F5."
[ "$BACKUP" -eq 1 ] && say "To go back:  tar -xzf $FILE -C $APP_DIR    (then empty tmp/cache)"
