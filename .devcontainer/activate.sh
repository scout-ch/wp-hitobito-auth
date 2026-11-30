#!/usr/bin/env bash

set -eu

# Allow wp-cli to run as root (needed when exec'd via docker compose as root user)
export WP_CLI_ALLOW_ROOT=1

# Activate the plugin.
cd "/app"
echo "Activating plugin..."
if ! wp plugin is-active authflowsync-hitobito 2>/dev/null; then
	wp plugin activate authflowsync-hitobito --quiet
fi

echo "Done!"
