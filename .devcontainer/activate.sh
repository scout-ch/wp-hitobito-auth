#!/usr/bin/env bash

set -eu

# Activate the plugin.
cd "/app"
echo "Activating plugin..."
if ! wp plugin is-active wordpress-hitobito-login 2>/dev/null; then
	wp plugin activate wordpress-hitobito-login --quiet
fi

echo "Done!"
