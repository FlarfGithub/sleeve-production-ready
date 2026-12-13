#!/bin/sh
set -eu

cd "$(dirname "$0")/.."
php artisan migrate --force
php artisan sleeve:check-albums
php artisan optimize
