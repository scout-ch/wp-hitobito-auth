#!/usr/bin/env bash

set -eu

# Allow wp-cli to run as root (needed when exec'd via docker compose as root user)
export WP_CLI_ALLOW_ROOT=1

echo "[setup] Starting dev environment setup..."

# Make sure these env vars are always defined (even outside Codespaces)
CODESPACES="${CODESPACES:-}"
CODESPACE_NAME="${CODESPACE_NAME:-}"
GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN="${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}"

# true is shell command and always return 0
# false always return 1
if [ -z "${CODESPACES}" ] ; then
    SITE_HOST="http://localhost:8080"
    echo "[setup] Running locally → site URL: ${SITE_HOST}"
else
    SITE_HOST="https://${CODESPACE_NAME}-8080.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
    echo "[setup] Running in Codespaces → site URL: ${SITE_HOST}"
fi

PLUGIN_DIR=/workspaces/wordpress-hitobito-login
WP_DIR=/app

DB_NAME=wordpress
DB_USER=wordpress
DB_PASS=wordpress
DB_HOST=db

# Attempt to make ipv4 traffic have a higher priority than ipv6.
grep -qxF 'precedence ::ffff:0:0/96 100' /etc/gai.conf || sudo sh -c "echo 'precedence ::ffff:0:0/96 100' >> /etc/gai.conf"

echo "[setup] Plugin dir: ${PLUGIN_DIR}"
echo "[setup] WordPress dir: ${WP_DIR}"

# Fix git safe directory if needed (Windows bind mounts with root user cause dubious ownership errors)
if ! git -C "${PLUGIN_DIR}" rev-parse --git-dir >/dev/null 2>&1; then
    echo "[setup] Adding git safe.directory exception for ${PLUGIN_DIR}..."
    git config --global --add safe.directory "${PLUGIN_DIR}" || true
fi

# Attempt to make ipv4 traffic have a higher priority than ipv6 (best-effort).
echo "[setup] Configuring IPv4 priority..."
if command -v sudo >/dev/null 2>&1; then
    sudo sh -c "grep -q '::ffff:0:0/96 100' /etc/gai.conf || echo 'precedence ::ffff:0:0/96 100' >> /etc/gai.conf" || true
fi

# Ensure we can actually write to the mounted dirs (important on Windows)
echo "[setup] Fixing mount permissions..."
if command -v sudo >/dev/null 2>&1; then
    sudo chown -R wp_php:wp_php "${PLUGIN_DIR}" "${WP_DIR}" 2>/dev/null || true
fi

# --- Composer dependencies (plugin repo) ---
# --no-dev skips test/linting tools and johnpbloch/wordpress-core (a ~50MB zip that
# times out on Windows bind mounts). WP core is installed separately via wp core download.
echo "[setup] Installing Composer dependencies (--no-dev)..."
cd "${PLUGIN_DIR}"
COMPOSER_NO_INTERACTION=1 COMPOSER_ALLOW_XDEBUG=0 COMPOSER_MEMORY_LIMIT=-1 \
    composer install --no-dev --no-progress
echo "[setup] Composer done."

# NOTE: there used to be an NPM install step here. It existed only for
# upstream's Grunt-based build (package.json/Gruntfile.js) - this fork's own
# CSS/JS (css/*.css, includes/js/*.js) are plain, hand-written, directly-served
# files with no compile step, ever. package.json is gone (see git log), so
# there is nothing left for `npm ci` to install against.

# --- WordPress core in /app ---
cd "${WP_DIR}"
echo "[setup] Checking WordPress core in ${WP_DIR}..."

# If wp-load.php is missing, there is no WordPress core yet → download it
if [ ! -f "wp-load.php" ]; then
    echo "[setup] wp-load.php not found — downloading WordPress core..."
    wp core download --force --skip-content
    echo "[setup] WordPress core downloaded."
else
    echo "[setup] WordPress core already present."
fi

# Create wp-config.php if it doesn't exist
if [ ! -f "wp-config.php" ]; then
    echo "[setup] Creating wp-config.php..."
    wp config create \
        --dbname="${DB_NAME}" \
        --dbuser="${DB_USER}" \
        --dbpass="${DB_PASS}" \
        --dbhost="${DB_HOST}" \
        --skip-check \
        --quiet
    echo "[setup] wp-config.php created."
else
    echo "[setup] wp-config.php already exists, skipping."
fi

# Wait for the DB to be reachable (simple retry loop).
# This MUST come after wp-config.php exists: `wp db check` reads its credentials
# from that file, so running it earlier fails for the whole retry window on
# every fresh setup - 60s burned, no actual protection, and the script then
# carried on to `wp core install` regardless. It only ever "worked" on re-runs,
# where the database had already been proven reachable anyway.
echo "[setup] Waiting for database at ${DB_HOST}..."
max_retries=30
for i in $(seq 1 "${max_retries}"); do
    if wp db check --quiet >/dev/null 2>&1; then
        echo "[setup] Database is reachable."
        break
    fi
    echo "[setup]   Attempt ${i}/${max_retries} failed, retrying in 2s..."
    sleep 2
done

# Now install WordPress if not installed yet
if ! wp core is-installed >/dev/null 2>&1; then
    echo "[setup] Installing WordPress at ${SITE_HOST}..."
    wp core install \
        --url="${SITE_HOST}" \
        --title="OpenID Connect Development" \
        --admin_user="admin" \
        --admin_email="admin@example.com" \
        --admin_password="password" \
        --skip-email
    echo "[setup] WordPress installed. Login: admin / password"
else
    echo "[setup] WordPress already installed, skipping."
fi

# --- Default theme ---
# Nothing else in this script provides a theme, and WordPress dies with
# "The theme directory ... does not exist" on every page without one:
#   * `wp core download --skip-content` above deliberately omits WordPress's
#     own bundled themes, and
#   * the composer package that would otherwise supply one
#     (wpackagist-theme/twentytwentythree) is a require-dev entry, so the
#     `composer install --no-dev` above never installs it.
# Before this step existed the dev site only worked on leftover state from
# some earlier full `composer install` - a single `composer install --no-dev`
# deleted the theme and re-running setup could not put it back.
echo "[setup] Checking default theme..."
if wp theme is-installed twentytwentythree >/dev/null 2>&1; then
    echo "[setup] Theme twentytwentythree already present."
else
    echo "[setup] Installing default theme twentytwentythree..."
    wp theme install twentytwentythree --activate
fi

# Enable debug logging (always keep this on in dev)
echo "[setup] Setting WP debug constants..."
wp config set WP_DEBUG true --raw --type=constant --quiet
wp config set WP_DEBUG_LOG true --raw --type=constant --quiet
wp config set WP_DEBUG_DISPLAY false --raw --type=constant --quiet
wp config set SCRIPT_DEBUG true --raw --type=constant --quiet
echo "[setup] Debug constants set."

echo "[setup] Setup complete!"
