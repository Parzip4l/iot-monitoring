#!/usr/bin/env bash
# Deploy versi terbaru. Jalankan sebagai pemilik folder aplikasi, BUKAN root:
#   bash deploy/deploy.sh
set -euo pipefail

if [ "$(id -u)" -eq 0 ]; then
    echo "Jangan deploy sebagai root. Pakai user pemilik folder aplikasi." >&2
    exit 1
fi

cd "$(dirname "$0")/.."

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "Ada file yang diubah langsung di server. Periksa dulu dengan: git status" >&2
    exit 1
fi

before=$(git rev-parse --short HEAD)
git pull --ff-only
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
composer audit --no-dev || echo "PERINGATAN: ada dependency dengan celah keamanan (lihat di atas)."
php artisan migrate --force
php artisan optimize:clear
php artisan queue:restart

echo "Selesai: $before -> $(git rev-parse --short HEAD)"
