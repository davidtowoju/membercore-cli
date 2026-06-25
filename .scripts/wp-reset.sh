#!/usr/bin/env bash
set -euo pipefail

log() { printf "\n%s\n" "$1"; }

# Silence PHP 8.4 "implicitly nullable parameter" deprecation notices emitted by
# old vendored libs (tightenco/collect, fakerphp/faker, MecoUtils, ground-level).
# WP_DEBUG forces error_reporting to include E_DEPRECATED at runtime, so php -d /
# WP_CLI_PHP_ARGS can't suppress them — we filter them off wp's stderr instead.
# Real errors and the command exit code are preserved (process substitution does
# not alter exit status). Set KEEP_DEPRECATIONS=1 to see the raw output.
if [ "${KEEP_DEPRECATIONS:-0}" -eq 0 ]; then
  wp() {
    command wp "$@" 2> >(grep -v -E 'Deprecated:|Implicitly marking parameter' >&2)
  }
fi

# Optional runner: runs command, if it fails we continue with a message
optional() {
  local name="$1"; shift
  "$@" >/dev/null 2>&1 || log "$name skipped"
}

# Require WP installed
wp core is-installed >/dev/null 2>&1 || {
  echo "WordPress is not installed here. Aborting."
  exit 1
}

# Auto detect from existing WP
SITE_URL="$(wp option get siteurl)"
SITE_TITLE="$(wp option get blogname)"

# Flexible settings (override by env vars)
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-pass}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@example.test}"

FIRST_NAME="${FIRST_NAME:-Deji}"
LAST_NAME="${LAST_NAME:-Towoju}"

PLUGINS_DEFAULT="metabase-post-user-meta-editor spatie-ray user-switching code-snippets membercore membercore-cli membercore-directory"
PLUGINS="${PLUGINS:-$PLUGINS_DEFAULT}"

# Leave empty to auto-derive from the products created below (robust against
# WP auto-increment drift). Set explicitly to pin specific membership IDs.
MEMBERSHIPS="${MEMBERSHIPS:-}"
USER_COUNT="${USER_COUNT:-20}"
MEMBERSHIP_PROBABILITY="${MEMBERSHIP_PROBABILITY:-75}"

# Switches (set to 1 to skip)
SKIP_DB_RESET="${SKIP_DB_RESET:-0}"
SKIP_PLUGIN_ACTIVATE="${SKIP_PLUGIN_ACTIVATE:-0}"
SKIP_ADMIN_NAME="${SKIP_ADMIN_NAME:-0}"
SKIP_SNIPPET="${SKIP_SNIPPET:-0}"
SKIP_PRODUCTS="${SKIP_PRODUCTS:-0}"
SKIP_USERS="${SKIP_USERS:-0}"
SKIP_STRIPE="${SKIP_STRIPE:-0}"
SKIP_CONNECT_COACHKIT="${SKIP_CONNECT_COACHKIT:-0}"
SKIP_DEBUG_LOG_CLEAR="${SKIP_DEBUG_LOG_CLEAR:-0}"

log "Using site: $SITE_TITLE ($SITE_URL)"

if [ "$SKIP_DB_RESET" -eq 0 ]; then
  log "Resetting database"
  wp db reset --yes
  
  log "Reinstalling WordPress"
  wp core install \
    --url="$SITE_URL" \
    --title="$SITE_TITLE" \
    --admin_user="$ADMIN_USER" \
    --admin_password="$ADMIN_PASS" \
    --admin_email="$ADMIN_EMAIL" \
    --skip-email
else
  log "DB reset skipped"
fi

if [ "$SKIP_PLUGIN_ACTIVATE" -eq 0 ]; then
  log "Activating plugins"
  # shellcheck disable=SC2086
  wp plugin activate $PLUGINS
else
  log "Plugin activation skipped"
fi

if [ "$SKIP_ADMIN_NAME" -eq 0 ]; then
  log "Setting admin name"
  ADMIN_ID="$(wp user list --field=ID --role=administrator | head -n 1)"
  wp user meta update "$ADMIN_ID" first_name "$FIRST_NAME"
  wp user meta update "$ADMIN_ID" last_name "$LAST_NAME"
else
  log "Admin name update skipped"
fi

# Optional Mailtrap snippet (requires membercore-directory plugin)
if [ "$SKIP_SNIPPET" -eq 0 ]; then
  log "Creating Mailtrap snippet (optional)"

  if [ -n "${MAILTRAP_USER:-}" ] && [ -n "${MAILTRAP_PASS:-}" ]; then
    wp mcdir snippet create "Mailtrap Email Configuration" \
      --code="// Mailtrap SMTP for local testing
function mailtrap(\$phpmailer) {
  \$phpmailer->isSMTP();
  \$phpmailer->Host = 'sandbox.smtp.mailtrap.io';
  \$phpmailer->SMTPAuth = true;
  \$phpmailer->Port = 2525;
  \$phpmailer->Username = '${MAILTRAP_USER}';
  \$phpmailer->Password = '${MAILTRAP_PASS}';
}
add_action('phpmailer_init', 'mailtrap');" \
      >/dev/null 2>&1 || log "mcdir snippet command not available, skipping"
  else
    log "MAILTRAP_USER or MAILTRAP_PASS not set, skipping snippet"
  fi
else
  log "Snippet creation skipped"
fi

# Products (optional)
PRODUCT_IDS=()

# Create a membercoreproduct and remember its real post ID (handles WP
# auto-increment drift instead of assuming a fixed starting ID).
create_product() {
  local title="$1" meta="$2" id
  id="$(wp post create --post_type=membercoreproduct \
    --post_title="$title" \
    --post_status=publish \
    --meta_input="$meta" \
    --porcelain)"
  PRODUCT_IDS+=("$id")
  log "Created product '$title' (ID $id)"
}

if [ "$SKIP_PRODUCTS" -eq 0 ]; then
  log "Creating products"

  create_product "Basic Membership" \
    '{"_meco_product_price":"29.00","_meco_product_period_type":"lifetime","_meco_product_period":"1"}'
  create_product "Basic Membership – Monthly" \
    '{"_meco_product_price":"9.00","_meco_product_period_type":"months","_meco_product_period":"1"}'
  create_product "Pro Membership – Yearly" \
    '{"_meco_product_price":"99.00","_meco_product_period_type":"years","_meco_product_period":"1"}'
  create_product "Elite Membership – Monthly" \
    '{"_meco_product_price":"19.00","_meco_product_period_type":"months","_meco_product_period":"1"}'

  # Derive membership IDs from what we just created, unless the caller pinned them.
  if [ -z "$MEMBERSHIPS" ] && [ "${#PRODUCT_IDS[@]}" -gt 0 ]; then
    MEMBERSHIPS="$(IFS=,; echo "${PRODUCT_IDS[*]}")"
  fi
else
  log "Products skipped"
fi


# Users (optional)
if [ "$SKIP_USERS" -eq 0 ]; then
  log "Creating test users (optional)"

  # Products were skipped or none captured — fall back to existing products in the DB.
  if [ -z "$MEMBERSHIPS" ]; then
    MEMBERSHIPS="$(wp post list --post_type=membercoreproduct --post_status=publish --field=ID | paste -sd, -)"
  fi

  if [ -z "$MEMBERSHIPS" ]; then
    log "No membership products found; skipping test user creation"
  else
    log "Enrolling test users into membership IDs: $MEMBERSHIPS"
    wp meco user bulk-create-from-json \
      --count="$USER_COUNT" \
      --upload-avatars \
      --skip-existing \
      --memberships="$MEMBERSHIPS" \
      --membership-probability="$MEMBERSHIP_PROBABILITY" \
      --confirm
  fi
else
  log "User creation skipped"
fi

# Stripe setup (optional)
if [ "$SKIP_STRIPE" -eq 0 ]; then
  log "Stripe setup (optional)"
  optional "Stripe setup failed" wp meco stripe-setup
else
  log "Stripe setup skipped"
fi

# Connect/CoachKit setup (optional)
if [ "$SKIP_CONNECT_COACHKIT" -eq 0 ]; then
  log "Setting up Connect/CoachKit"
  # wp mcch seed --programs=3 --assign-memberships --memberships-per-program=2
  # wp mcch sync-enrollments
    # wp plugin activate membercore-connect
else
  log "Connect/CoachKit setup skipped"
fi

# Clear the WP debug log (optional) so the dev starts with a clean slate.
# The reset itself logs many deprecation notices here when WP_DEBUG_LOG is on.
if [ "$SKIP_DEBUG_LOG_CLEAR" -eq 0 ]; then
  log "Clearing WP debug log"
  DEBUG_LOG="$(wp eval '
    if ( defined("WP_DEBUG_LOG") && is_string(WP_DEBUG_LOG) ) { echo WP_DEBUG_LOG; }
    else { echo WP_CONTENT_DIR . "/debug.log"; }
  ' 2>/dev/null)"
  if [ -n "$DEBUG_LOG" ] && : > "$DEBUG_LOG" 2>/dev/null; then
    log "Cleared $DEBUG_LOG"
  else
    log "Could not clear debug log${DEBUG_LOG:+ ($DEBUG_LOG)}; skipped"
  fi
else
  log "Debug log clear skipped"
fi

log "Done"
