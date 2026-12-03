#!/usr/bin/env bash
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$APP_DIR"

echo "==> [1/6] Menarik pembaruan terbaru dari Git (master)..."
git pull origin master

echo "==> [2/6] Menginstal dependency PHP (Composer)..."
composer install --no-dev --optimize-autoloader

echo "==> [3/6] Menginstal dependency Frontend & Build produksi (Vite)..."
npm ci && npm run build

echo "==> [4/6] Menjalankan migrasi database & seeder idempoten..."
php artisan migrate --force
php artisan db:seed --force

echo "==> [5/6] Membersihkan & membangun ulang cache Laravel..."
php artisan optimize:clear && php artisan optimize

echo "==> [6/6] Memastikan direktori & izin tulis storage/bootstrap untuk web server..."
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs bootstrap/cache
if [ "$(id -u)" -eq 0 ] && id -u www >/dev/null 2>&1; then
    chown -R www:www storage bootstrap/cache
    chmod -R 775 storage bootstrap/cache
fi

echo "==> Deploy SIPAY SMKAN selesai!"
