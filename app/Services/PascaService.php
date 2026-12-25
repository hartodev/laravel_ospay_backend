<?php

namespace App\Services;

use App\Models\PascaInquiry;
use App\Models\Products;
use App\Models\Transactions;
use App\Models\User;
use App\Services\Iak\PostpaidService;
use App\Services\Midtrans\CreateTransactionVaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Tagihan (pascabayar): katalog, cek tagihan, dan checkout (QRIS untuk pembeli, saldo untuk agen). */
class PascaService
{
    public function __construct(
        private PostpaidService $iak,
        private TransactionService $transactions,
        private WalletService $wallet,
        private CreateTransactionVaService $qris,
    ) {}

    private function catalog()
    {
        return Products::query()
            ->where('category', 'postpaid')
            ->where('status', 'active')
            ->where('hidden_by_admin', false)
            ->whereNotNull('raw_response');
    }

    /** @return array<int, array{group:string,label:string,count:int}> */
    public function groups(): array
    {
        $labels = (array) config('pasca.groups', []);
        $counts = $this->catalog()
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $out = [];
        foreach ($labels as $key => $label) {
            $n = (int) ($counts['pasca-' . $key] ?? 0);
            if ($n > 0) {
                $out[] = ['group' => (string) $key, 'label' => (string) $label, 'count' => $n];
            }
        }

        return $out;
    }

    /** @return array<int, array{code:string,name:string,group:string}> */
    public function productList(?string $group, ?string $q = null, int $limit = 400): array
    {
        $query = $this->catalog();

        if (filled($group)) {
            $query->where('type', 'pasca-' . $group);
        }

        if (filled($q)) {
            $like = '%' . addcslashes(trim((string) $q), '%_\\') . '%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('product_code', 'like', $like));
        }

        return $query->orderBy('name')->limit(max(1, min(1000, $limit)))->get(['product_code', 'name', 'type'])
            ->map(fn (Products $p) => [
                'code' => (string) $p->product_code,
                'name' => (string) $p->name,
                'group' => (string) preg_replace('/^pasca-/', '', (string) $p->type),
            ])->all();
    }

    /**
     * Cek tagihan ke IAK. Tidak ada uang yang bergerak di sini.
     *
     * @param  array<string, mixed>  $d  product (kode), customer_id, month, year
     *
     * @throws ValidationException
     */
    public function inquireModel(User $user, array $d): PascaInquiry
    {
        $produk = $this->catalog()->where('product_code', (string) $d['product'])->first();

        if ($produk === null) {
            $this->reject('product', 'Layanan tidak tersedia.');
        }

        $nomor = preg_replace('/\s+/', '', trim((string) $d['customer_id']));

        if (preg_match('/^[A-Za-z0-9._\-\/]{3,40}$/', (string) $nomor) !== 1) {
            $this->reject('customer_id', 'Nomor pelanggan tidak valid.');
        }

        $group = (string) preg_replace('/^pasca-/', '', (string) $produk->type);
        $extra = match ($group) {
            'bpjs' => ['month' => max(1, min(12, (int) ($d['month'] ?? 1)))],
            'pbb' => ['year' => (string) ((int) ($d['year'] ?? 0) ?: now()->year)],
            default => [],
        };

        $refId = 'PSC-' . Str::upper(Str::random(20));

        try {
            $res = $this->iak->inquiry((string) $produk->product_code, (string) $nomor, $refId, $extra);
        } catch (Throwable $e) {
            report($e);
            $this->reject('customer_id', 'Cek tagihan sedang tidak tersedia. Coba lagi beberapa saat.');
        }

        $data = is_array($res['data'] ?? null) ? $res['data'] : $res;
        $rc = trim((string) ($data['response_code'] ?? $data['rc'] ?? ''));

        if ($rc !== '00') {
            Log::info('Pasca cek tagihan ditolak IAK', ['code' => $produk->product_code, 'rc' => $rc, 'message' => (string) ($data['message'] ?? '')]);
            $this->reject('customer_id', $this->pesanGagal($data));
        }

        $nominal = max(0, (int) ($data['nominal'] ?? 0));
        $admin = max(0, (int) ($data['admin'] ?? 0));
        $price = (int) ($data['price'] ?? 0);

        if ($price <= 0) {
            $price = $nominal + $admin;
        }

        if ($price <= 0 || $nominal <= 0) {
            $this->reject('customer_id', 'Tidak ada tagihan yang perlu dibayar.');
        }

        // selling_price = modal kita di IAK (sudah dikurangi komisi). Bila tidak ada, anggap sama dengan price.
        $cost = (int) ($data['selling_price'] ?? 0);
        if ($cost <= 0) {
            $cost = $price;
        }

        $totalUser = $this->hargaUser($price, $cost);
        $totalAgent = $this->hargaAgen($price, $cost);

        $desc = is_array($data['desc'] ?? null) ? $data['desc'] : [];
        $rincian = $desc['tagihan']['detail'] ?? $desc['bill']['detail'] ?? [];
        $bills = collect(is_array($rincian) ? $rincian : [])
            ->filter(fn ($b) => is_array($b))
            ->map(fn (array $b) => array_filter($b, 'is_scalar'))
            ->values()->all();
        $info = array_filter($desc, fn ($v) => is_scalar($v) && $v !== '');

        $detail = [
            'customer_name' => trim((string) ($data['tr_name'] ?? '')),
            'period' => trim((string) ($data['period'] ?? '')),
            'bill' => $nominal,
            'admin_fee' => $admin,
            'info' => $info,
            'bills' => $bills,
        ];

        $cek = new PascaInquiry;
        $cek->forceFill([
            'user_id' => $user->id,
            'product_id' => $produk->id,
            'customer_id' => (string) $nomor,
            'ref_id' => $refId,
            'tr_id' => isset($data['tr_id']) ? Str::limit((string) $data['tr_id'], 40, '') : null,
            'nominal' => $nominal,
            'admin' => $admin,
            'price' => $price,
            'cost' => $cost,
            'total_user' => $totalUser,
            'total_agent' => $totalAgent,
            'detail' => $detail,
            'expires_at' => now()->addMinutes(max(1, (int) config('pasca.inquiry_ttl_minutes', 5))),
        ])->save();

        return $cek;
    }

    /** @return array<string, mixed> */
    public function inquire(User $user, array $d): array
    {
        return $this->present($this->inquireModel($user, $d), $user);
    }

    /** @return array<string, mixed> */
    public function present(PascaInquiry $c, User $user): array
    {
        $produk = Products::query()->find($c->product_id);
        $total = $user->isAgent() ? (int) $c->total_agent : (int) $c->total_user;
        $detail = (array) $c->detail;
        $detail['service_fee'] = max(0, $total - (int) $c->nominal - (int) $c->admin);
        $detail['total'] = $total;

        return [
            'id' => $c->uuid,
            'product' => [
                'code' => (string) ($produk->product_code ?? ''),
                'name' => (string) ($produk->name ?? ''),
            ],
            'customer_id' => $c->customer_id,
            'detail' => $detail,
            'total' => $total,
            'payment' => $user->isAgent() ? 'wallet' : 'qris',
            'expires_at' => $c->expires_at?->toIso8601String(),
            'expires_in_seconds' => max(0, (int) floor(now()->diffInSeconds($c->expires_at, false))),
        ];
    }

    /**
     * Bayar tagihan dari hasil cek yang masih berlaku. Nominal selalu dari server.
     *
     * @throws ValidationException
     */
    public function checkout(User $user, string $uuid): Transactions
    {
        if (! $user->isAgent() && ! $user->isUser()) {
            $this->reject('user', 'Role pengguna tidak dapat melakukan pembelian.');
        }

        $cek = PascaInquiry::query()->where('uuid', $uuid)->where('user_id', $user->id)->first();

        if ($cek === null || $cek->used_at !== null || $cek->expires_at === null || $cek->expires_at->isPast()) {
            $this->reject('inquiry', 'Tagihan sudah kedaluwarsa atau sudah dipakai. Cek tagihan sekali lagi.');
        }

        $produk = $this->catalog()->where('id', $cek->product_id)->first();

        if ($produk === null) {
            $this->reject('inquiry', 'Layanan sedang tidak tersedia.');
        }

        $total = $user->isAgent() ? (int) $cek->total_agent : (int) $cek->total_user;

        if ($total <= (int) $cek->cost) {
            $this->reject('inquiry', 'Harga tagihan sedang tidak valid. Coba lagi nanti.');
        }

        $dobel = Transactions::query()
            ->where('user_id', $user->id)
            ->where('product_id', $produk->id)
            ->where('customer_id', $cek->customer_id)
            ->whereIn('status', ['pending', 'processing', 'success'])
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();

        if ($dobel) {
            $this->reject('inquiry', 'Pesanan yang sama baru saja dibuat. Cek menu Riwayat sebelum mengulang.');
        }

        // Satu hasil cek tagihan hanya boleh menjadi satu pesanan.
        $klaim = PascaInquiry::query()->whereKey($cek->id)->whereNull('used_at')->update(['used_at' => now()]);

        if ($klaim !== 1) {
            $this->reject('inquiry', 'Tagihan ini sudah dipakai. Cek tagihan sekali lagi.');
        }

        try {
            return $user->isAgent()
                ? $this->bayarSaldo($user, $produk, $cek, $total)
                : $this->bayarQris($user, $produk, $cek, $total);
        } catch (Throwable $e) {
            if (! Transactions::query()->where('ref_id', $cek->ref_id)->exists()) {
                PascaInquiry::query()->whereKey($cek->id)->update(['used_at' => null]);
            }

            throw $e;
        }
    }

    private function bayarQris(User $user, Products $produk, PascaInquiry $cek, int $total): Transactions
    {
        return DB::transaction(function () use ($user, $produk, $cek, $total) {
            $trx = Transactions::create([
                'user_id' => $user->id,
                'product_id' => $produk->id,
                'customer_id' => $cek->customer_id,
                'ref_id' => $cek->ref_id,
                'midtrans_order_id' => 'MID-' . $cek->ref_id,
                'base_price' => (int) $cek->cost,
                'sell_price' => $total,
                'payment_method' => 'midtrans',
                'payment_status' => 'pending',
                'status' => 'pending',
                'refund_status' => 'not_required',
                'iak_tr_id' => $cek->tr_id,
                'bill_detail' => $cek->detail,
            ]);

            $response = $this->qris->getQris($trx);

            $trx->update([
                'midtrans_response' => $response,
                'qr_url' => CreateTransactionVaService::extractQrUrl($response),
            ]);

            return $trx->fresh();
        });
    }

    private function bayarSaldo(User $agent, Products $produk, PascaInquiry $cek, int $total): Transactions
    {
        $trx = DB::transaction(function () use ($agent, $produk, $cek, $total) {
            $trx = Transactions::create([
                'user_id' => $agent->id,
                'product_id' => $produk->id,
                'customer_id' => $cek->customer_id,
                'ref_id' => $cek->ref_id,
                'base_price' => (int) $cek->cost,
                'sell_price' => $total,
                'payment_method' => 'wallet',
                'payment_status' => 'paid',
                'status' => 'pending',
                'refund_status' => 'not_required',
                'iak_tr_id' => $cek->tr_id,
                'bill_detail' => $cek->detail,
            ]);

            $this->wallet->hold($agent, $total);

            return $trx;
        });

        return $this->transactions->processAgentTransaction($trx);
    }

    /** Pembeli: tidak di bawah harga IAK, dan setelah biaya QRIS masih menyisakan margin di atas modal. */
    public function hargaUser(int $price, int $cost): int
    {
        $fee = max(0.0, (float) config('pasca.gateway_fee_percent', 0.78)) / 100;
        $minimal = (int) ceil(($cost + max(0, (int) config('pasca.margin_user', 1000))) / (1 - $fee));

        return $this->bulatkan(max($price, $minimal));
    }

    /** Agen: modal + margin kecil, tanpa biaya QRIS (bayar dari saldo). */
    public function hargaAgen(int $price, int $cost): int
    {
        $minimal = $cost + max(0, (int) config('pasca.margin_agent', 300));

        return $this->bulatkan(max($minimal, 1));
    }

    private function bulatkan(int $n): int
    {
        $bulat = max(1, (int) config('pasca.round', 100));

        return (int) (ceil($n / $bulat) * $bulat);
    }

    private function pesanGagal(array $data): string
    {
        $pesan = strtoupper(trim((string) ($data['message'] ?? '')));

        if (str_contains($pesan, 'PAID') || str_contains($pesan, 'LUNAS') || str_contains($pesan, 'NO BILL') || str_contains($pesan, 'TIDAK ADA TAGIHAN')) {
            return 'Tagihan belum tersedia atau sudah dibayar.';
        }

        if (str_contains($pesan, 'NOT FOUND') || str_contains($pesan, 'INVALID') || str_contains($pesan, 'WRONG') || str_contains($pesan, 'SALAH')) {
            return 'Nomor pelanggan tidak ditemukan. Periksa kembali nomornya.';
        }

        $asli = trim((string) ($data['message'] ?? ''));

        return $asli === '' ? 'Tagihan tidak dapat dicek saat ini.' : 'Tagihan tidak dapat dicek: ' . Str::limit($asli, 100, '');
    }

    /** @throws ValidationException */
    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}