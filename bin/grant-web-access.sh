#!/usr/bin/env bash
#
# grant-web-access.sh : let the web server user read the game files (Dashboard -> Game pictures).
#
#   sudo bash bin/grant-web-access.sh FOLDER [WEB_USER] [--chmod]
#
#   FOLDER     the game folder with the .pk3 files, e.g. /home/urt/GameServer/q3ut4
#   WEB_USER   the user the web server runs as (default: found by itself, usually www-data)
#   --chmod    only when the "acl" package cannot be used: opens the folders with plain permissions instead
#              (everybody on the machine can then read the game folder and enter its parent folders)
#
# The Dashboard says "Folder not found (or not readable for the web server user)" when the game lives in a
# home folder such as /home/urt (mode 750: nobody else may enter it). This script gives the web server user, and
# only that user, the right to ENTER each parent folder (not to list or read it) and to READ the game folder.
# Nothing is made writable, nothing is changed for other users, and your own files stay as they are.
# It can be run again at any time.

set -Eeuo pipefail

usage() { sed -n '3,15p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

FOLDER=""; WEB_USER=""; USE_CHMOD=0
for arg in "$@"; do
    case "$arg" in
        -h|--help) usage 0 ;;
        --chmod) USE_CHMOD=1 ;;
        *) if [ -z "$FOLDER" ]; then FOLDER="$arg"; elif [ -z "$WEB_USER" ]; then WEB_USER="$arg"; else usage 1; fi ;;
    esac
done
[ -n "$FOLDER" ] || usage 1
[ "$(id -u)" = 0 ] || { echo "Run this as root: sudo bash $0 $*" >&2; exit 1; }
[ -d "$FOLDER" ] || { echo "ERROR: $FOLDER does not exist on this machine (check the spelling)." >&2; exit 1; }
FOLDER="$(cd "$FOLDER" && pwd -P)"

# --- which user runs the web server / PHP? ---------------------------------------------------------------------
if [ -z "$WEB_USER" ]; then
    for pattern in '^php-fpm' '^apache2$|^httpd$' '^nginx$'; do
        WEB_USER="$(ps -eo user:32=,comm= | awk -v p="$pattern" '$1 != "root" && $2 ~ p {print $1}' | sort | uniq -c | sort -rn | awk 'NR==1{print $2}')"
        [ -z "$WEB_USER" ] || break
    done
    if [ -z "$WEB_USER" ]; then
        for candidate in www-data apache nginx http; do
            if id "$candidate" >/dev/null 2>&1; then WEB_USER="$candidate"; break; fi
        done
    fi
fi
[ -n "$WEB_USER" ] || { echo "ERROR: could not find the web server user; give it as the second argument." >&2; exit 1; }
id "$WEB_USER" >/dev/null 2>&1 || { echo "ERROR: there is no user called $WEB_USER." >&2; exit 1; }
echo "Web server user : $WEB_USER"
echo "Game folder     : $FOLDER"

can() { runuser -u "$WEB_USER" -- test "$1" "$2" 2>/dev/null; }   # can -x DIR / can -r DIR

# --- parent folders: the user must be able to ENTER every one of them ------------------------------------------------
parents=()
p="$(dirname "$FOLDER")"
while [ "$p" != "/" ]; do parents=("$p" "${parents[@]}"); p="$(dirname "$p")"; done

if [ "$USE_CHMOD" = 0 ]; then
    command -v setfacl >/dev/null 2>&1 || {
        echo "ERROR: setfacl is not installed. Install it ('apt install acl' / 'dnf install acl') and run this again," >&2
        echo "       or run it with --chmod to use plain permissions (less strict)." >&2
        exit 1
    }
    for d in "${parents[@]}"; do
        if can -x "$d"; then continue; fi
        setfacl -m "u:${WEB_USER}:x" "$d"
        echo "  may enter       : $d"
    done
    setfacl -R -m "u:${WEB_USER}:rX" "$FOLDER"
    # folders created later (new map files that are uploaded) are readable too
    find "$FOLDER" -type d -exec setfacl -d -m "u:${WEB_USER}:rX" {} +
    echo "  may read        : $FOLDER (all files and folders in it)"
else
    for d in "${parents[@]}"; do
        if can -x "$d"; then continue; fi
        chmod o+x "$d"
        echo "  o+x (enter)     : $d"
    done
    chmod -R o+rX "$FOLDER"
    echo "  o+rX (read)     : $FOLDER (all files and folders in it)"
fi

# --- check as the web server user ------------------------------------------------------------------------------------
if ! can -r "$FOLDER" || ! can -x "$FOLDER"; then
    echo "ERROR: $WEB_USER still cannot open $FOLDER." >&2
    ok=0
else
    count="$(runuser -u "$WEB_USER" -- sh -c 'n=0; for f in "$1"/*.pk3; do [ -r "$f" ] && n=$((n+1)); done; echo $n' sh "$FOLDER" 2>/dev/null || echo 0)"
    echo "Check as $WEB_USER: the folder opens, $count readable .pk3 file(s)."
    ok=1
    [ "$count" -gt 0 ] || echo "WARNING: no readable .pk3 file in $FOLDER. Is this the 'q3ut4' folder of the game?" >&2
fi

# --- a systemd setting can hide /home from the web server even with the right permissions ------------------------
if command -v systemctl >/dev/null 2>&1 && [[ "$FOLDER" == /home/* || "$FOLDER" == /root/* ]]; then
    for unit in apache2 httpd nginx $(systemctl list-units --no-legend --type=service 'php*fpm*' 2>/dev/null | awk '{print $1}'); do
        value="$(systemctl show -p ProtectHome --value "${unit%.service}" 2>/dev/null || true)"
        case "$value" in
            yes|true|read-only|tmpfs)
                echo "NOTE: the service ${unit%.service} has ProtectHome=$value, which hides /home from it. Add" >&2
                echo "      'ProtectHome=no' in a drop-in (systemctl edit ${unit%.service}) and restart it, or put a copy of" >&2
                echo "      the .pk3 files outside /home." >&2
                ;;
        esac
    done
fi

[ "$ok" = 1 ] && echo "Done. Dashboard -> Game pictures -> Extract now should work now."
[ "$ok" = 1 ]
