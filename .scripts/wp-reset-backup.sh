#!/usr/bin/env bash
set -euo pipefail

log() { printf "\n%s\n" "$1"; }

SCRIPT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
ASSETS_DIR="$SCRIPT_DIR/assets/cspf"
SQL_FILE="$ASSETS_DIR/backup-coachkit-20260206.sql"
UPLOADS_TAR="$ASSETS_DIR/uploads-backup-20260206.tar"

# Hardcoded values from the backup
BACKUP_PREFIX="nbu_"
BACKUP_URL="https://dave.apps.cspf.co"
BACKUP_TITLE="Dave Apps"

# Require WP installed
wp core is-installed >/dev/null 2>&1 || {
  echo "WordPress is not installed here. Aborting."
  exit 1
}

# Auto detect from existing WP
SITE_URL="$(wp option get siteurl)"
SITE_TITLE="$(wp option get blogname)"
TABLE_PREFIX="$(wp config get table_prefix)"
WP_CONTENT_DIR="$(wp eval 'echo WP_CONTENT_DIR;')"

# Credentials
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-pass}"

PLUGINS_DEFAULT="metabase-post-user-meta-editor spatie-ray user-switching code-snippets membercore membercore-cli membercore-directory"
PLUGINS="${PLUGINS:-$PLUGINS_DEFAULT}"

log "Using site: $SITE_TITLE ($SITE_URL)"
log "Table prefix: $TABLE_PREFIX"

# --- 1. Reset database ---
log "Resetting database"
wp db reset --yes

# --- 2. Import SQL with replacements ---
if [ ! -f "$SQL_FILE" ]; then
  echo "Backup SQL file not found: $SQL_FILE"
  exit 1
fi

log "Importing backup SQL (replacing prefix: ${BACKUP_PREFIX} -> ${TABLE_PREFIX})"

# Only sed-replace the table prefix (safe, not inside serialized data)
sed -e "s|${BACKUP_PREFIX}|${TABLE_PREFIX}|g" "$SQL_FILE" | wp db import -

# Use wp search-replace for URL and title (handles serialized data correctly)
log "Replacing URL: ${BACKUP_URL} -> ${SITE_URL}"
wp search-replace "$BACKUP_URL" "$SITE_URL" --all-tables --skip-columns=guid

log "Replacing title: ${BACKUP_TITLE} -> ${SITE_TITLE}"
wp search-replace "$BACKUP_TITLE" "$SITE_TITLE" --all-tables

# --- 3. Extract uploads ---
if [ -f "$UPLOADS_TAR" ]; then
  log "Extracting uploads to $WP_CONTENT_DIR/"
  tar xf "$UPLOADS_TAR" -C "$WP_CONTENT_DIR/"
else
  log "Uploads tar not found, skipping: $UPLOADS_TAR"
fi

# --- 4. Deactivate plugins that don't exist locally ---
log "Deactivating plugins not present locally"
wp plugin deactivate wp-fail2ban wp-mail-logging --skip-plugins --skip-themes 2>/dev/null || true

# --- 5. Set admin credentials ---
log "Setting admin credentials"
wp user update "$ADMIN_USER" --user_pass="$ADMIN_PASS" --skip-email

# --- 5. Activate plugins ---
log "Activating plugins"
# shellcheck disable=SC2086
wp plugin activate $PLUGINS 2>/dev/null || log "Some plugins could not be activated"

# --- 6. Flush rewrite rules ---
log "Flushing rewrite rules"
wp rewrite flush

# --- 7. Done ---
log "========================================="
log "  Reset from backup complete!"
log "  Username: $ADMIN_USER"
log "  Password: $ADMIN_PASS"
log "========================================="
