#!/bin/sh
# Entrypoint container produksi MyAbsen (Render).
set -e

# Render memberi port lewat variabel PORT (default 10000)
PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Cache dibuat saat start karena environment variable baru tersedia saat runtime
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Migrasi aman (tidak menghapus data). JANGAN ganti dengan migrate:fresh.
php artisan migrate --force

# AdminSeeder idempoten: dilewati bila akun admin sudah ada
php artisan db:seed --class=AdminSeeder --force

exec apache2-foreground
