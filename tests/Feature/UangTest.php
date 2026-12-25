<?php

namespace Tests\Feature;

use App\Models\Commissions;
use App\Models\CommissionRule;
use App\Models\Deposits;
use App\Models\Products;
use App\Models\Transactions;
use App\Models\User;
use App\Models\Wallets;
use App\Services\CommissionService;
use App\Services\ReconciliationService;
use App\Services\WalletService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Pengaman untuk semua yang menyangkut uang. Memakai database sementara di memori, bukan database OSPay. */
class UangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.server_key' => 'kunci-uji', 'logging.default' => 'null', 'fcm.enabled' => false]);
    }

    private function user(string $role, array $more = []): User
    {
        $u = User::create($more + ['name' => $role, 'email' => Str::random(8) . '@uji.test', 'password' => 'rahasia123', 'role' => $role, 'status' => 'active']);
        if ($role === 'agen') {
            Wallets::create(['user_id' => $u->id, 'balance' => 0, 'held_balance' => 0]);
        }

        return $u;
    }

    private function trx(User $u, array $more = []): Transactions
    {
        $p = Products::firstOrCreate(['product_code' => 'uji10'], [
            'category' => 'prepaid', 'brand' => 'UJI', 'type' => 'pulsa', 'name' => 'Pulsa uji', 'base_price' => 10000,
            'price_user' => 12000, 'price_agent' => 11000, 'status' => 'active', 'raw_response' => ['x' => 1],
        ]);

        return Transactions::create($more + [
            'user_id' => $u->id, 'product_id' => $p->id, 'customer_id' => '081200001111', 'ref_id' => 'R' . Str::random(8),
            'midtrans_order_id' => 'M' . Str::random(8), 'base_price' => 10000, 'sell_price' => 12000, 'payment_method' => 'midtrans',
            'payment_status' => 'pending', 'status' => 'pending', 'refund_status' => 'not_required',
        ])->fresh();
    }

    private function kirimCallback(string $order, string $amount, string $key = 'kunci-uji')
    {
        return $this->postJson('/api/callback/midtrans', [
            'order_id' => $order, 'status_code' => '200', 'gross_amount' => $amount, 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $order . '200' . $amount . $key),
        ]);
    }

    private function deposit(User $agent): Deposits
    {
        return Deposits::create([
            'user_id' => $agent->id, 'transaction_number' => 'DP-' . Str::random(8), 'amount' => 50000, 'payment_method' => 'va', 'bank' => 'bri',
            'fee_admin' => 3000, 'fee_service' => 1500, 'total' => 54500, 'status' => 'pending',
        ]);
    }

    public function test_callback_dengan_tanda_tangan_palsu_ditolak(): void
    {
        $d = $this->deposit($a = $this->user('agen'));
        $this->kirimCallback($d->transaction_number, '54500.00', 'kunci-palsu')->assertStatus(403);
        $this->assertSame(0, (int) $a->wallet()->value('balance'));
    }

    public function test_deposit_masuk_sekali_sebesar_nominal_walau_callback_dobel(): void
    {
        $d = $this->deposit($a = $this->user('agen'));
        $this->kirimCallback($d->transaction_number, '54500.00')->assertOk();
        $this->kirimCallback($d->transaction_number, '54500.00')->assertOk();
        $this->assertSame(50000, (int) $a->wallet()->value('balance'));
    }

    public function test_pembayaran_dengan_nominal_beda_tidak_diproses(): void
    {
        $d = $this->deposit($a = $this->user('agen'));
        $this->kirimCallback($d->transaction_number, '50000.00');
        $this->assertSame(0, (int) $a->wallet()->value('balance'));

        $t = $this->trx($this->user('user'));
        $this->kirimCallback($t->midtrans_order_id, '1000.00');
        $this->assertSame('pending', $t->fresh()->payment_status);
    }

    public function test_pembayaran_qris_diteruskan_ke_iak_dan_sukses(): void
    {
        Http::fake(fn () => Http::response(['data' => ['status' => 1, 'rc' => '00', 'sn' => 'SN123']]));
        $t = $this->trx($this->user('user'));
        $this->kirimCallback($t->midtrans_order_id, '12000.00')->assertOk();
        $this->assertSame(['paid', 'success', 'SN123'], [$t->fresh()->payment_status, $t->fresh()->status, $t->fresh()->sn]);
    }

    public function test_saldo_agen_tidak_bisa_dipakai_melebihi_yang_ada(): void
    {
        $a = $this->user('agen');
        $w = app(WalletService::class);
        $w->credit($a, 15000, 'deposit', 1);
        $w->hold($a, 11000);

        try {
            $w->hold($a, 11000);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException) {
        }

        $w->commit($a, 11000, 'transaction', 1);
        $this->assertSame([4000, 0], [(int) $a->wallet()->value('balance'), (int) $a->wallet()->value('held_balance')]);
    }

    public function test_komisi_tidak_melebihi_untung_dan_hanya_cair_sekali(): void
    {
        CommissionRule::create(['type' => 'nominal', 'value' => 5000, 'status' => 'active']);
        $a = $this->user('agen');
        $t = $this->trx($this->user('user', ['parent_agent_id' => $a->id]), ['status' => 'success', 'payment_status' => 'paid']);
        $s = app(CommissionService::class);
        $k = $s->createForTransaction($t);
        $s->createForTransaction($t);
        $this->assertSame(1, Commissions::count());
        $this->assertLessThan(2000, (int) $k->amount);
        $s->payout($k);
        $s->payout($k);
        $this->assertSame((int) $k->amount, (int) $a->wallet()->value('balance'));
    }

    public function test_transaksi_orang_lain_tidak_bisa_dibuka(): void
    {
        $t = $this->trx($this->user('user'), ['status' => 'success', 'payment_status' => 'paid']);
        $token = $this->user('user')->createToken('uji')->plainTextToken;
        $this->withToken($token)->getJson("/api/transactions/{$t->id}")->assertStatus(403);
    }

    public function test_harga_modal_tidak_keluar_di_api(): void
    {
        $t = $this->trx($u = $this->user('user'), ['status' => 'success', 'payment_status' => 'paid']);
        $json = $this->withToken($u->createToken('uji')->plainTextToken)->getJson("/api/transactions/{$t->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('base_price', $json);
    }

    public function test_rekonsiliasi_menemukan_saldo_yang_tidak_cocok(): void
    {
        $a = $this->user('agen');
        app(WalletService::class)->credit($a, 20000, 'deposit', 1);
        $this->assertSame(0, app(ReconciliationService::class)->run()['open']);
        $a->wallet()->update(['balance' => 99000]);
        $this->assertSame(1, app(ReconciliationService::class)->run()['open']);
    }

    public function test_kode_2fa_sesuai_standar(): void
    {
        // Contoh resmi RFC 6238.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::at($secret, 1));
        $this->assertSame('005924', Totp::at($secret, intdiv(1234567890, 30)));
    }
}
