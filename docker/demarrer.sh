#!/bin/sh
# À chaque mise en ligne : base à jour, puis démarrage du serveur
set -e
mkdir -p storage/app/private
php artisan optimize
php artisan migrate --force
php artisan app:installer
exec frankenphp run --config /etc/frankenphp/Caddyfile
