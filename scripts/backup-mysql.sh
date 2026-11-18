#!/usr/bin/env bash
set -euo pipefail

# Create a timestamped, compressed MySQL backup without printing credentials.
# Credentials must be supplied through a MySQL option file with mode 0600:
#   [mysqldump]
#   user=...
#   password=...
#   host=...
umask 077

usage() {
    cat <<'USAGE'
Usage: MYSQL_DEFAULTS_FILE=/etc/tapzy/mysql-backup.cnf DB_NAME=tapzy BACKUP_DIR=/var/backups/tapzy scripts/backup-mysql.sh [--dry-run]

Required environment:
  MYSQL_DEFAULTS_FILE  MySQL option file (mode 0600) containing [mysqldump] credentials.
  DB_NAME              Database to back up.

Optional environment:
  DB_HOST              Database host (default: 127.0.0.1).
  DB_PORT              Database port (default: 3306).
  BACKUP_DIR           Backup directory (default: /var/backups/tapzy).
  BACKUP_RETENTION_DAYS Number of days to retain backups (default: 14).
  BACKUP_REMOTE_TARGET rsync destination for offsite copy (optional).
USAGE
}

dry_run=0
for arg in "$@"; do
    case "$arg" in
        --dry-run) dry_run=1 ;;
        --help|-h) usage; exit 0 ;;
        *) echo "Unknown argument: $arg" >&2; usage >&2; exit 2 ;;
    esac
done

: "${MYSQL_DEFAULTS_FILE:?MYSQL_DEFAULTS_FILE is required}"
: "${DB_NAME:?DB_NAME is required}"

if [[ ! -f "$MYSQL_DEFAULTS_FILE" ]]; then
    echo "MySQL defaults file not found: $MYSQL_DEFAULTS_FILE" >&2
    exit 1
fi

file_mode="$(stat -c '%a' "$MYSQL_DEFAULTS_FILE")"
if [[ "$file_mode" != "600" ]]; then
    echo "MySQL defaults file must have mode 0600 (current: $file_mode)." >&2
    exit 1
fi

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/tapzy}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"

if [[ "$dry_run" -eq 1 ]]; then
    echo "Dry run: would back up ${DB_NAME} from ${DB_HOST}:${DB_PORT} to ${BACKUP_DIR}"
    exit 0
fi

command -v mysqldump >/dev/null 2>&1 || { echo "mysqldump is required." >&2; exit 1; }
command -v gzip >/dev/null 2>&1 || { echo "gzip is required." >&2; exit 1; }

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

timestamp="$(date +%Y%m%d_%H%M%S)"
backup_file="${BACKUP_DIR}/tapzy_${DB_NAME}_${timestamp}.sql.gz"

if ! mysqldump \
    --defaults-extra-file="$MYSQL_DEFAULTS_FILE" \
    --host="$DB_HOST" \
    --port="$DB_PORT" \
    --single-transaction \
    --quick \
    --lock-tables=false \
    --routines \
    --triggers \
    --events \
    --no-tablespaces \
    "$DB_NAME" | gzip -c > "$backup_file"; then
    rm -f "$backup_file"
    echo "Backup failed." >&2
    exit 1
fi

if [[ ! -s "$backup_file" ]]; then
    rm -f "$backup_file"
    echo "Backup file is empty." >&2
    exit 1
fi

gzip -t "$backup_file"
sha256sum "$backup_file" > "${backup_file}.sha256"

find "$BACKUP_DIR" -type f -name "tapzy_${DB_NAME}_*.sql.gz" -mtime +"$BACKUP_RETENTION_DAYS" -delete
find "$BACKUP_DIR" -type f -name "tapzy_${DB_NAME}_*.sql.gz.sha256" -mtime +"$BACKUP_RETENTION_DAYS" -delete

if [[ -n "${BACKUP_REMOTE_TARGET:-}" ]]; then
    command -v rsync >/dev/null 2>&1 || { echo "rsync is required for BACKUP_REMOTE_TARGET." >&2; exit 1; }
    rsync -a --delete "${BACKUP_DIR}/" "${BACKUP_REMOTE_TARGET}/"
fi

echo "Backup created: ${backup_file}"
