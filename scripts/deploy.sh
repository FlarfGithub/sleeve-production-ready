#!/bin/sh
set -eu

cd "$(dirname "$0")/.."
php artisan migrate --force
php artisan sleeve:check-albums
php artisan sleeve:provision-demo --no-interaction
php artisan optimize
