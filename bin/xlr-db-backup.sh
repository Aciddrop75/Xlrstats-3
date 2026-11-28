#!/usr/bin/env bash
#
# xlr-db-backup.sh : hourly backup and restore of the B3 / XLRstats databases.
#
#   xlr-db-backup.sh backup                    dump every database (run this from cron)
#   xlr-db-backup.sh list [DB]                 show the backups that exist
#   xlr-db-backup.sh restore latest [DB]       restore the newest backup of DB
#   xlr-db-backup.sh restore FILE [--yes]      restore one backup file (name or path)
#
# A restore first saves the current state of the database to BACKUP_DIR/pre-restore/, so a wrong choice can be undone.
# Stop B3 (the bot) before a restore, otherwise it writes into the database while it is being replaced.
#
# Install (as the user "urt"):
#   mkdir -p /home/urt/DB/Backup
#   cp bin/xlr-db-backup.sh /home/urt/DB/ && chmod 700 /home/urt/DB/xlr-db-backup.sh
#   nano /home/urt/DB/.my-backup.cnf      (see MYSQL_CNF below)   then   chmod 600 /home/urt/DB/.my-backup.cnf
#   crontab -e   and add:   0 * * * * /home/urt/DB/xlr-db-backup.sh backup
#
# Settings: change them here, or put the same lines in /home/urt/DB/xlr-db-backup.conf (read when it exists),
# or set them as environment variables.

set -Eeuo pipefail
umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# ---- settings ---------------------------------------------------------------------------------------------------
: "${BACKUP_DIR:=/home/urt/DB/Backup}"            # where the backups go
: "${MYSQL_CNF:=/home/urt/DB/.my-backup.cnf}"     # login file: [client] user=..  password=..  host=localhost
: "${RESTORE_CNF:=$MYSQL_CNF}"                    # login used to restore (needs CREATE/DROP on the databases)
: "${DATABASES:=}"                                # space separated names; empty = all databases except the system ones
: "${KEEP_HOURLY_HOURS:=72}"                      # keep every hourly backup this long ...
: "${KEEP_DAILY_DAYS:=30}"                        # ... and then only the midnight backup of each day for this long
: "${SHRINK_WARN_PERCENT:=50}"                    # warn when a dump is this much smaller than the previous one
: "${XLR_BACKUP_CONF:=$SCRIPT_DIR/xlr-db-backup.conf}"
# -----------------------------------------------------------------------------------------------------------------

# shellcheck disable=SC1090
[ -r "$XLR_BACKUP_CONF" ] && . "$XLR_BACKUP_CONF"

LOG="$BACKUP_DIR/backup.log"

log() {
    local line
    line="$(date '+%Y-%m-%d %H:%M:%S') $*"
    echo "$line" >&2
    [ -d "$BACKUP_DIR" ] && echo "$line" >> "$LOG" || true
}

die() { log "ERROR: $*"; exit 1; }

need() { command -v "$1" >/dev/null 2>&1 || die "'$1' is not installed"; }

check_setup() {
    need mysql; need mysqldump; need gzip
    [ -r "$MYSQL_CNF" ] || die "login file $MYSQL_CNF not found (see the top of this script)"
    mkdir -p "$BACKUP_DIR"
}

mysql_cmd()     { mysql --defaults-extra-file="$MYSQL_CNF" "$@"; }
mysql_restore() { mysql --defaults-extra-file="$RESTORE_CNF" "$@"; }

database_list() {
    if [ -n "$DATABASES" ]; then
        # shellcheck disable=SC2086
        printf '%s\n' $DATABASES
    else
        mysql_cmd -N -B -e 'SHOW DATABASES' | grep -Ev '^(information_schema|performance_schema|mysql|sys)$'
    fi
}

file_size() { stat -c %s "$1" 2>/dev/null || echo 0; }

# newest backup file of a database (empty when none)
newest_for() { ls -1t "$BACKUP_DIR/$1"__[0-9]*.sql.gz 2>/dev/null | head -n 1 || true; }

# ---- backup -----------------------------------------------------------------------------------------------------
do_backup() {
    check_setup
    exec 9>"$BACKUP_DIR/.lock"
    flock -n 9 || die "another backup is still running"

    local stamp failed=0 db target tmp previous prev_size new_size
    stamp="$(date +%Y-%m-%d_%H%M)"

    while IFS= read -r db; do
        [ -n "$db" ] || continue
        target="$BACKUP_DIR/${db}__${stamp}.sql.gz"
        tmp="$target.part"
        previous="$(newest_for "$db")"

        if mysqldump --defaults-extra-file="$MYSQL_CNF" --single-transaction --quick --routines --triggers --events \
                --add-drop-database --databases "$db" | gzip -c > "$tmp" && gzip -t "$tmp" && [ -s "$tmp" ]; then
            mv "$tmp" "$target"
            new_size="$(file_size "$target")"
            log "OK    $db -> $(basename "$target") ($new_size bytes)"
            if [ -n "$previous" ] && [ "$previous" != "$target" ]; then
                prev_size="$(file_size "$previous")"
                if [ "$prev_size" -gt 0 ] && [ $((new_size * 100)) -lt $((prev_size * (100 - SHRINK_WARN_PERCENT))) ]; then
                    log "WARNING $db: this backup is more than ${SHRINK_WARN_PERCENT}% smaller than the previous one" \
                        "($prev_size -> $new_size bytes). Was the data wiped (!xlrinit)? Older backups are kept for $KEEP_HOURLY_HOURS hours."
                fi
            fi
        else
            rm -f "$tmp"
            log "FAILED $db: the dump did not work"
            failed=1
        fi
    done < <(database_list)

    prune
    [ "$failed" -eq 0 ] || exit 1
}

prune() {
    # hourly backups older than KEEP_HOURLY_HOURS go, except the one of the first hour of the day (00:00-00:59)
    find "$BACKUP_DIR" -maxdepth 1 -type f -name '*__*.sql.gz' ! -name '*_00[0-5][0-9].sql.gz' \
        -mmin +$((KEEP_HOURLY_HOURS * 60)) -delete
    # those daily ones go after KEEP_DAILY_DAYS days
    find "$BACKUP_DIR" -maxdepth 1 -type f -name '*_00[0-5][0-9].sql.gz' -mtime +"$KEEP_DAILY_DAYS" -delete
    # leftovers of a dump that was interrupted
    find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.part' -mmin +120 -delete
}

# ---- list -------------------------------------------------------------------------------------------------------
do_list() {
    check_setup
    local db="${1:-}"
    ls -lht --time-style='+%Y-%m-%d %H:%M' "$BACKUP_DIR"/${db:+$db}*.sql.gz 2>/dev/null \
        | awk '{print $6, $7, $5, $8}' || true
    [ -n "$(ls -1 "$BACKUP_DIR"/*.sql.gz 2>/dev/null | head -n 1)" ] || echo "No backups in $BACKUP_DIR yet."
}

# ---- restore ----------------------------------------------------------------------------------------------------
do_restore() {
    check_setup
    local what="${1:-}" db="" file="" assume_yes=0 arg
    [ -n "$what" ] || die "usage: restore latest [DB]   or   restore FILE   (add --yes to skip the question)"
    shift || true
    for arg in "$@"; do
        case "$arg" in
            --yes|-y) assume_yes=1 ;;
            *) db="$arg" ;;
        esac
    done

    if [ "$what" = "latest" ]; then
        if [ -z "$db" ]; then
            local found
            found="$(ls -1 "$BACKUP_DIR"/*__[0-9]*.sql.gz 2>/dev/null | xargs -r -n1 basename | sed 's/__.*//' | sort -u)"
            [ -n "$found" ] || die "no backups found in $BACKUP_DIR"
            [ "$(echo "$found" | wc -l)" -eq 1 ] || die "more than one database has backups, name one: $(echo $found)"
            db="$found"
        fi
        file="$(newest_for "$db")"
        [ -n "$file" ] || die "no backup of '$db' found in $BACKUP_DIR"
    else
        file="$what"
        [ -f "$file" ] || file="$BACKUP_DIR/$what"
        [ -f "$file" ] || die "backup file '$what' not found"
        db="$(basename "$file" | sed 's/__.*//')"
    fi
    [[ "$db" =~ ^[A-Za-z0-9_]+$ ]] || die "cannot tell the database name from '$(basename "$file")'"

    gzip -t "$file" || die "the backup file is damaged: $file"

    echo "Backup file : $file ($(date -r "$file" '+%Y-%m-%d %H:%M'))"
    # after a wipe the newest hourly backup is an empty one: point out when this file is much smaller than the others
    local biggest=0 size_here other
    size_here="$(file_size "$file")"
    for other in "$BACKUP_DIR/$db"__[0-9]*.sql.gz; do
        [ -f "$other" ] && [ "$(file_size "$other")" -gt "$biggest" ] && biggest="$(file_size "$other")"
    done
    if [ "$biggest" -gt 0 ] && [ $((size_here * 100)) -lt $((biggest * (100 - SHRINK_WARN_PERCENT))) ]; then
        echo "WARNING     : this file ($size_here bytes) is much smaller than your biggest backup ($biggest bytes)."
        echo "              If the data was wiped, cancel and pick an older file from: $0 list $db"
    fi
    echo "Database    : $db  (it will be REPLACED by the contents of this file)"
    if [ "$assume_yes" -ne 1 ]; then
        printf 'Stopped B3 first? Type the database name (%s) to go on: ' "$db"
        local answer; read -r answer
        [ "$answer" = "$db" ] || die "cancelled"
    fi

    exec 9>"$BACKUP_DIR/.lock"
    flock -n 9 || die "a backup is running, try again in a minute"

    # save the current state first
    if mysql_restore -N -B -e "SHOW DATABASES LIKE '$db'" | grep -qx "$db"; then
        mkdir -p "$BACKUP_DIR/pre-restore"
        local safety="$BACKUP_DIR/pre-restore/${db}__pre-restore_$(date +%Y-%m-%d_%H%M%S).sql.gz"
        mysqldump --defaults-extra-file="$RESTORE_CNF" --single-transaction --quick --routines --triggers --events \
            --add-drop-database --databases "$db" | gzip -c > "$safety" \
            || die "could not save the current state, nothing was changed"
        gzip -t "$safety" || die "the safety copy is damaged, nothing was changed"
        log "Saved the current state of $db to $safety"
    fi

    gzip -dc "$file" | mysql_restore || die "the restore failed; the previous state is in $BACKUP_DIR/pre-restore/"
    log "RESTORED $db from $(basename "$file")"
    echo "Done. Start B3 again."
}

# ---- main -------------------------------------------------------------------------------------------------------
case "${1:-}" in
    backup)  do_backup ;;
    list)    shift; do_list "$@" ;;
    restore) shift; do_restore "$@" ;;
    *)
        sed -n '3,10p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
        exit 2
        ;;
esac
