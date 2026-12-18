#!/bin/bash
# CUTOVER OSPAY -> PRODUKSI (Midtrans + IAK). Jalankan di server OSPAY sebagai user ospay.
# Tidak ada rahasia di berkas ini. Kunci diketik sendiri saat dijalankan (tidak tampil).
set -u
APP=/var/www/laravel_ospay_backend
ENVF=$APP/.env
BK=$HOME/backup-ospay
TS=$(date +%Y%m%d-%H%M%S)
art() { sudo -u www-data env HOME=/tmp php "$APP/artisan" "$@"; }
tink() { sudo -u www-data env HOME=/tmp php "$APP/artisan" tinker --execute="$1"; }
getenvv() { sudo grep -m1 "^$1=" "$ENVF" | cut -d= -f2- | tr -d '"'"'"; }
sidik() { printf %s "$1" | sha256sum | cut -c1-8; }
die() { echo "BERHENTI: $*"; exit 1; }

sudo -v || die "sudo gagal"
echo "=== CUTOVER OSPAY KE PRODUKSI ($TS) ==="
echo "Keadaan sekarang:"
echo "  MIDTRANS_PRODUCTION=$(getenvv MIDTRANS_PRODUCTION)  IAK_PRODUCTION=$(getenvv IAK_PRODUCTION)"
read -rp "Ketik PRODUKSI untuk lanjut: " OK; [ "$OK" = "PRODUKSI" ] || die "dibatalkan"

echo; echo "== 1. Cadangan DB dan .env =="
mkdir -p "$BK"; chmod 700 "$BK"
/usr/local/bin/backup-ospay-db.sh >/dev/null 2>&1 || true
ls -1t "$BK"/db-*.sql.gz 2>/dev/null | head -1
sudo cp "$ENVF" "$BK/env-$TS"; sudo chown ospay:ospay "$BK/env-$TS"; chmod 600 "$BK/env-$TS"
echo "ok: .env lama disimpan di $BK/env-$TS (jangan dibagikan)"

echo; echo "== 2. Kunci Midtrans PRODUKSI (ketikan tidak tampil) =="
read -rsp "Server key (Mid-server-...): " SK; echo
read -rsp "Client key (Mid-client-...): " CK; echo
read -rp  "Merchant ID (mis. G...): " MID
case "$SK" in Mid-server-*) ;; *) die "server key harus berawalan Mid-server- (bukan SB-)";; esac
case "$CK" in Mid-client-*) ;; *) die "client key harus berawalan Mid-client- (bukan SB-)";; esac
[ -n "$MID" ] || die "merchant id kosong"
echo "server key: panjang ${#SK} sidik $(sidik "$SK")   client key: panjang ${#CK} sidik $(sidik "$CK")"
echo "(cocokkan sidik dengan kunci Midtrans Nexora - akunnya sama)"
echo "Uji kunci ke Midtrans produksi (hanya membaca)..."
BODY=$(curl -s --max-time 20 -u "$SK:" "https://api.midtrans.com/v2/CEK-KUNCI-$TS/status")
HC=$(printf %s "$BODY" | grep -o '"status_code":"[0-9]*"' | head -1 | grep -o '[0-9][0-9]*')
echo "  kode di jawaban Midtrans: ${HC:-kosong} (404 = kunci sah, order tidak ada; 401 = kunci SALAH)"
[ "$HC" = "404" ] || die "kunci tidak lolos uji, .env belum diubah"

echo; echo "== 3. Uji IAK produksi (cek saldo, hanya membaca) =="
IU=$(getenvv IAK_USERNAME); IK=$(getenvv IAK_API_KEY_PROD)
IU_URL=$(getenvv IAK_PREPAID_URL_PROD); [ -n "$IU_URL" ] || IU_URL=https://prepaid.iak.id
SIGN=$(printf %s "${IU}${IK}bl" | md5sum | cut -d' ' -f1)
RESP=$(curl -s --max-time 20 -H 'Content-Type: application/json' -d "{\"username\":\"$IU\",\"sign\":\"$SIGN\"}" "$IU_URL/api/check-balance")
echo "$RESP" | grep -o '"rc":"[0-9]*"' | head -1
echo "$RESP" | grep -o '"balance":[0-9]*' | head -1
echo "$RESP" | grep -q '"rc":"00"' || die "IAK produksi tidak membalas rc 00 (cek IP/kunci). .env belum diubah"
unset IK SIGN

echo; echo "== 4. Tulis .env =="
read -rp "Ubah .env ke PRODUKSI sekarang? (ketik y): " Y; [ "$Y" = "y" ] || die "dibatalkan, .env belum diubah"
TMP=$(mktemp); chmod 600 "$TMP"
sudo cat "$ENVF" | NEW_SK="$SK" NEW_CK="$CK" NEW_MID="$MID" awk '
function setv(k, v) { if (index($0, k "=") == 1) { print k "=" v; seen[k] = 1; return 1 } return 0 }
{ if (setv("MIDTRANS_SERVER_KEY", ENVIRON["NEW_SK"])) next
  if (setv("MIDTRANS_CLIENT_KEY", ENVIRON["NEW_CK"])) next
  if (setv("MIDTRANS_MERCHANT_ID", ENVIRON["NEW_MID"])) next
  if (setv("MIDTRANS_PRODUCTION", "true")) next
  if (setv("IAK_PRODUCTION", "true")) next
  print }
END { if (!seen["MIDTRANS_PRODUCTION"]) print "MIDTRANS_PRODUCTION=true"
      if (!seen["IAK_PRODUCTION"]) print "IAK_PRODUCTION=true" }' > "$TMP"
sudo install -o root -g www-data -m 640 "$TMP" "$ENVF"
shred -u "$TMP" 2>/dev/null || rm -f "$TMP"
unset SK CK
art config:cache >/dev/null && echo "config:cache ok"
sudo supervisorctl restart all >/dev/null && echo "worker restart ok"
sudo systemctl reload php8.2-fpm 2>/dev/null || sudo systemctl reload php-fpm 2>/dev/null || true
stat -c '%U:%G %a' "$ENVF"
tink 'echo "midtrans_prod=".var_export((bool)config("midtrans.is_production"),true)." iak_prod=".var_export((bool)config("iak.is_production"),true)." sk_prefix=".substr((string)config("midtrans.server_key"),0,11)."\n";'

echo; echo "== 5. Data sandbox =="
tink 'echo "transaksi pending: ".\App\Models\Transactions::where("status","pending")->count()." | deposit pending: ".\App\Models\Deposits::where("status","pending")->count()." | saldo total wallet: ".\App\Models\Wallets::sum("balance")." | held: ".\App\Models\Wallets::sum("held_balance")."\n";'
read -rp "Batalkan transaksi QRIS + deposit pending bekas sandbox? (ketik y): " Y2
if [ "$Y2" = "y" ]; then
  tink '$n=\App\Models\Transactions::where("status","pending")->where("payment_method","midtrans")->get(); foreach($n as $t){ $t->update(["status"=>"failed","payment_status"=>"cancelled","failure_reason"=>"Dibatalkan: data uji sebelum produksi."]); } $d=\App\Models\Deposits::where("status","pending")->get(); foreach($d as $x){ $x->update(["status"=>"cancelled"]); } echo "dibatalkan: ".$n->count()." transaksi, ".$d->count()." deposit\n";'
  echo "(transaksi wallet pending, kalau ada, tidak disentuh otomatis - periksa manual)"
fi

echo; echo "== 6. Perbarui modal dari IAK produksi (tidak menonaktifkan produk apa pun) =="
read -rp "Sinkron modal+status dari IAK produksi lalu rapikan harga jual? (ketik y): " Y3
if [ "$Y3" = "y" ]; then
  art products:sync-pricelist
  art products:price-tiers --repair --apply | tail -6
  tink 'echo "aktif: ".\App\Models\Products::where("status","active")->count()." | aktif tapi harga user <= modal: ".\App\Models\Products::where("status","active")->where("category","prepaid")->whereColumn("price_user","<=","base_price")->count()."\n";'
fi

cat <<TXT

SELESAI otomatis. Langkah manual berikutnya:
 1. Uji beli 1 produk murah dari akun user (QRIS asli, bayar dari aplikasi bank) dan 1 dari akun agen (saldo kecil).
 2. Uji gagal sengaja (nomor salah) untuk memastikan saldo/refund kembali.
 3. Cek IAK Callback URL dan IP tetap seperti semula (jangan diubah).
TXT
