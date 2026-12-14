#!/bin/sh
# Write the runtime settings the Angular app reads at start-up.
set -e
API_BASE_URL="${API_BASE_URL:-}"
printf '{\n  "apiBaseUrl": "%s"\n}\n' "$API_BASE_URL" > /usr/share/nginx/html/config.json
echo "config.json: apiBaseUrl=${API_BASE_URL:-<same origin>}"
