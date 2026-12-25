#!/bin/bash
# Memasang kode terbaru dari git di server OSPay.
#   bash deploy/deploy.sh          tarik kode, migrasi, muat ulang
# Dibatalkan sebelum mengubah apa pun kalau ada perubahan di server yang belum di-commit.
set -u
APP=${APP:-/var/www/laravel_ospay_backend}
WEB=www-data
art() { sudo -u "$WEB" env HOME=/tmp php "$APP/artisan" "$@"; }
G() { sudo git -c safe.directory="$APP" -C "$APP" "$@"; }
berhenti() { echo "BERHENTI: $*"; exit 1; }

[ -f "$APP/artisan" ] || berhenti "folder Laravel tidak ada di $APP"
sudo -v || berhenti "sudo gagal"
# Cabang mengikuti yang dipakai server, kecuali ditentukan lewat CABANG=nama.
CABANG=${CABANG:-$(G rev-parse --abbrev-ref HEAD)}
UBAH=$(G status --porcelain | wc -l)
[ "$UBAH" = 0 ] || berhenti "ada $UBAH file di server yang belum di-commit. git pull bisa menimpanya. Samakan dulu dengan git."

LAMA=$(G rev-parse HEAD) || berhenti "git tidak bisa dibaca"
G fetch origin "$CABANG" || berhenti "git fetch gagal"
BARU=$(G rev-parse FETCH_HEAD)
[ "$LAMA" != "$BARU" ] || { echo "Sudah versi terbaru ($LAMA)."; exit 0; }
G merge-base --is-ancestor "$LAMA" "$BARU" || berhenti "riwayat git server berbeda dari origin/$CABANG"

echo "== Backup database =="
art ospay:backup || berhenti "backup gagal, tidak ada yang diubah"

# .env dan storage tidak disentuh: hanya berkas dari git dan vendor yang disesuaikan pemiliknya.
milik() {
  local p f; p=$(stat -c %U:%G "$APP/artisan")
  G diff --name-only -z "$LAMA" "$BARU" | while IFS= read -r -d '' f; do [ -e "$APP/$f" ] && sudo chown "$p" "$APP/$f"; done
  sudo chown -R "$p" "$APP/vendor"
}
paket() { sudo env COMPOSER_ALLOW_SUPERUSER=1 HOME=/tmp composer install --working-dir="$APP" --no-dev --optimize-autoloader --no-interaction --no-scripts && art package:discover; }
pasang() { G merge --ff-only "$BARU" && paket && milik && art migrate --force; }
muat() {
  art config:cache && art route:cache && art view:cache && art queue:restart
  local k=$?
  for s in $(systemctl list-units --type=service --state=running --no-legend 'php*fpm*' | awk '{print $1}'); do sudo systemctl reload "$s"; done
  return $k
}

art down --retry=60
if pasang && muat; then
  art up
  echo "SELESAI: $(date). Versi $BARU"
  exit 0
fi

echo "GAGAL. Kode dikembalikan ke $LAMA."
echo "Migrasi yang terlanjur jalan TIDAK dibatalkan. Jangan memakai migrate:rollback tanpa memeriksa isinya."
G reset --hard "$LAMA"
paket
milik
muat
art up
exit 1
