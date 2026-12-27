#!/usr/bin/env bash
set -euo pipefail

# Create a timestamped, compressed, age-encrypted MySQL backup without printing credentials.
# Credentials must be supplied through a MySQL option file with mode 0600:
#   [mysqldump]
#   user=...
#   password=...
#   host=...
# BACKUP_AGE_RECIPIENT is a public age recipient, not a private key.
umask 077

usage() {
    cat <<'USAGE'
Usage: MYSQL_DEFAULTS_FILE=/etc/tapzy/mysql-backup.cnf BACKUP_AGE_RECIPIENT=age1... DB_NAME=tapzy BACKUP_DIR=/var/backups/tapzy scripts/backup-mysql.sh [--dry-run]

Required environment:
  MYSQL_DEFAULTS_FILE  MySQL option file (mode 0600) containing [mysqldump] credentials.
  BACKUP_AGE_RECIPIENT Public age recipient used to encrypt the backup.
  DB_NAME              Database to back up.

Optional environment:
  DB_HOST              Database host (default: 127.0.0.1).
  DB_PORT              Database port (default: 3306).
  BACKUP_DIR           Backup directory (default: /var/backups/tapzy).
  BACKUP_REMOTE_TARGET rsync destination for offsite copy (optional; no remote deletion).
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
: "${BACKUP_AGE_RECIPIENT:?BACKUP_AGE_RECIPIENT is required}"
: "${DB_NAME:?DB_NAME is required}"

if [[ ! "$DB_NAME" =~ ^[A-Za-z0-9_]{1,64}$ ]]; then
    echo "DB_NAME must contain only letters, digits, or underscores (maximum 64 characters)." >&2
    exit 2
fi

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

if [[ "$BACKUP_DIR" != /* || "$BACKUP_DIR" == "/" ]]; then
    echo "BACKUP_DIR must be an absolute, dedicated directory other than /." >&2
    exit 2
fi

if [[ -L "$BACKUP_DIR" ]]; then
    echo "BACKUP_DIR must not be a symlink." >&2
    exit 1
fi

command -v mysqldump >/dev/null 2>&1 || { echo "mysqldump is required." >&2; exit 1; }
command -v gzip >/dev/null 2>&1 || { echo "gzip is required." >&2; exit 1; }
command -v age >/dev/null 2>&1 || { echo "age is required for encrypted backups." >&2; exit 1; }

if [[ "$dry_run" -eq 1 ]]; then
    echo "Dry run: would encrypt a backup of ${DB_NAME} from ${DB_HOST}:${DB_PORT} into ${BACKUP_DIR}"
    exit 0
fi

mkdir -p -m 700 -- "$BACKUP_DIR"
directory_mode="$(stat -c '%a' "$BACKUP_DIR")"
if [[ "$directory_mode" != "700" ]]; then
    echo "BACKUP_DIR must have mode 0700 (current: $directory_mode); refusing to change existing permissions." >&2
    exit 1
fi

timestamp="$(date +%Y%m%d_%H%M%S)_$$"
backup_file="${BACKUP_DIR}/tapzy_${DB_NAME}_${timestamp}.sql.gz.age"
checksum_file="${backup_file}.sha256"
temp_file="$(mktemp "${BACKUP_DIR}/.tapzy_${DB_NAME}_${timestamp}.XXXXXX")"
checksum_temp=""
cleanup_temporary_files() {
    [[ -z "$temp_file" ]] || rm -f -- "$temp_file"
    [[ -z "$checksum_temp" ]] || rm -f -- "$checksum_temp"
}
trap cleanup_temporary_files EXIT
checksum_temp="$(mktemp "${BACKUP_DIR}/.tapzy_${DB_NAME}_${timestamp}.sha256.XXXXXX")"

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
    "$DB_NAME" | gzip -c | age --encrypt --recipient "$BACKUP_AGE_RECIPIENT" > "$temp_file"; then
    echo "Backup encryption or dump failed; temporary output will be removed." >&2
    exit 1
fi

if [[ ! -s "$temp_file" ]]; then
    echo "Backup failed." >&2
    exit 1
fi

if [[ -e "$backup_file" || -e "$checksum_file" ]]; then
    echo "Backup destination already exists; refusing to overwrite it." >&2
    exit 1
fi

mv -- "$temp_file" "$backup_file"
temp_file=""

(
    cd -- "$BACKUP_DIR"
    sha256sum "$(basename "$backup_file")" > "$(basename "$checksum_temp")"
)
mv -- "$checksum_temp" "$checksum_file"
checksum_temp=""

if [[ -n "${BACKUP_REMOTE_TARGET:-}" ]]; then
    command -v rsync >/dev/null 2>&1 || { echo "rsync is required for BACKUP_REMOTE_TARGET." >&2; exit 1; }
    # Append immutable timestamped files; never mirror-delete the remote target.
    rsync -a -- "$backup_file" "$checksum_file" "${BACKUP_REMOTE_TARGET%/}/"
fi

echo "Encrypted backup and checksum created: ${backup_file}"
