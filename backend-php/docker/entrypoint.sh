#!/bin/sh
# Start PHP-FPM in the background, then run nginx in the foreground.
set -e
php-fpm84 --daemonize
exec nginx -g 'daemon off;'
