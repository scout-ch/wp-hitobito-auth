#!/usr/bin/env bash

set -eu

# Make sure these env vars are always defined (even outside Codespaces)
CODESPACES="${CODESPACES:-}"
CODESPACE_NAME="${CODESPACE_NAME:-}"
GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN="${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}"

# true is shell command and always return 0
# false always return 1
if [ -z "${CODESPACES}" ] ; then
    SITE_HOST="http://localhost:8080"
else
    SITE_HOST="https://${CODESPACE_NAME}-8080.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
fi

PLUGIN_DIR=/workspaces/wordpress-hitobito-login
WP_DIR=/app

DB_NAME=wordpress
DB_USER=wordpress
DB_PASS=wordpress
DB_HOST=db

# Attempt to make ipv4 traffic have a higher priority than ipv6 (best-effort).
if command -v sudo >/dev/null 2>&1; then
    sudo sh -c "grep -q '::ffff:0:0/96 100' /etc/gai.conf || echo 'precedence ::ffff:0:0/96 100' >> /etc/gai.conf" || true
fi

# Ensure we can actually write to the mounted dirs (important on Windows)
if command -v sudo >/dev/null 2>&1; then
    sudo chown -R wp_php:wp_php "${PLUGIN_DIR}" "${WP_DIR}" 2>/dev/null || true
fi

# --- Composer dependencies (plugin repo) ---
cd "${PLUGIN_DIR}"
echo "Installing Composer dependencies..."
COMPOSER_NO_INTERACTION=1 COMPOSER_ALLOW_XDEBUG=0 COMPOSER_MEMORY_LIMIT=-1 \
    composer install --no-progress

# --- NPM dependencies (plugin repo) ---
cd "${PLUGIN_DIR}"
if [ ! -d "node_modules" ]; then
    echo "Installing NPM dependencies..."
    npm ci
fi

# --- WordPress core in /app ---
cd "${WP_DIR}"

# If wp-load.php is missing, there is no WordPress core yet → download it
if [ ! -f "wp-load.php" ]; then
    echo "Downloading WordPress core into ${WP_DIR}..."
    wp core download --force --skip-content
fi

# Wait for the DB to be reachable (simple retry loop)
echo "Waiting for database at ${DB_HOST}..."
max_retries=30
for i in $(seq 1 "${max_retries}"); do
    if wp db check --quiet >/dev/null 2>&1; then
        echo "Database is reachable."
        break
    fi
    echo "  Attempt ${i}/${max_retries} failed, retrying in 2s..."
    sleep 2
done

# Create wp-config.php if it doesn't exist
if [ ! -f "wp-config.php" ]; then
    echo "Creating wp-config.php..."
    wp config create \
        --dbname="${DB_NAME}" \
        --dbuser="${DB_USER}" \
        --dbpass="${DB_PASS}" \
        --dbhost="${DB_HOST}" \
        --skip-check \
        --quiet
fi

# Now install WordPress if not installed yet
if ! wp core is-installed >/dev/null 2>&1; then
    echo "Setting up WordPress at ${SITE_HOST}..."
    wp core install \
        --url="${SITE_HOST}" \
        --title="OpenID Connect Development" \
        --admin_user="admin" \
        --admin_email="admin@example.com" \
        --admin_password="password" \
        --skip-email
fi

#
# 4) Enable debug logging (always keep this on in dev)
#
echo "Ensuring WP debug constants are set..."

wp config set WP_DEBUG true --raw --type=constant --quiet
wp config set WP_DEBUG_LOG true --raw --type=constant --quiet
wp config set WP_DEBUG_DISPLAY false --raw --type=constant --quiet
wp config set SCRIPT_DEBUG true --raw --type=constant --quiet

echo "Done!"
