#!/usr/bin/env bash
#
# Smoke test: requests the public pages of every configured server of a running site and fails on any HTTP error.
#   tests/smoke.sh http://127.0.0.1:8099
#   SERVERS="1 2" tests/smoke.sh https://example.com/xlrstatsv3
# Use it after an installation or an upgrade. It only reads pages.
set -u
BASE="${1:-http://127.0.0.1:8099}"
BASE="${BASE%/}"
fail=0

# check URL "200|302" [extra curl arguments]   (the second argument is a list of accepted HTTP codes)
check() {
    local url="$1" want="$2"
    shift 2
    local code
    code="$(curl -s -o /dev/null -w '%{http_code}' "$@" "$BASE$url")"
    if [[ "$code" =~ ^($want)$ ]]; then
        printf 'ok    %s %s\n' "$code" "$url"
    else
        printf 'FAIL  %s (wanted %s) %s\n' "$code" "$want" "$url"
        fail=1
    fi
}

servers="${SERVERS:-1 2 3}"
for s in $servers; do
    # a server that does not exist answers 404: skip it quietly
    code="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$s")"
    [ "$code" = 200 ] || { echo "skip  server $s (HTTP $code)"; continue; }
    for p in "" /leagues/view/1 /weapon_stats /map_stats /penalties /server_players /pages/about/index /pages/tos /pages/help; do
        check "/$s$p" 200
    done
    check "/$s/feeds" "200|302"
    # detail pages: id 1 of each list (a player, weapon and map that does not exist answers 302/404 and is not a failure)
    for p in /player_stats/view/1 /achievements/view/1 /opponents/view/1 /player_hit_zones/view/1 /player_weapons/view/1 /player_maps/view/1 /weapon_stats/view/1 /map_stats/view/1; do
        check "/$s$p" "200|302|404"
    done
    check "/$s/weapon_stats/weapon_stats_json?sEcho=1&iDisplayStart=0&iDisplayLength=10&iSortCol_0=1&sSortDir_0=desc" 200 -H 'X-Requested-With: XMLHttpRequest'
    check "/$s/map_stats/map_stats_json?sEcho=1&iDisplayStart=0&iDisplayLength=10&iSortCol_0=1&sSortDir_0=desc" 200 -H 'X-Requested-With: XMLHttpRequest'
done
# static files of the map: Apache answers 403 here when the folder name collides with an application folder
check /leaflet/leaflet.js 200
check /leaflet/leaflet.css 200
check /leaflet/images/marker-icon.png 200
check /login 200
check /register 200
exit $fail
