<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TopupSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Superadmin: pengaturan topup agen (bank VA, biaya, batas) dan PIN. */
class AdminTopupController extends Controller
{
    public function edit()
    {
        $agents = User::where('role', 'agen')->where('status', 'active');

        return view('admin.topup.edit', [
            's' => TopupSettings::all(),
            'cost' => TopupSettings::gatewayFee(),
            'agents' => (clone $agents)->count(),
            'agentsPin' => (clone $agents)->whereNotNull('pin_hash')->count(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'banks' => ['nullable', 'array'],
            'banks.*' => [Rule::in(array_keys(TopupSettings::BANKS))],
            'fee_admin' => ['required', 'integer', 'between:0,50000'],
            'fee_service' => ['required', 'integer', 'between:0,50000'],
            'min' => ['required', 'integer', 'between:10000,1000000'],
            'max' => ['required', 'integer', 'gte:min', 'max:10000000'],
        ], [
            'max.max' => 'Batas paling besar Rp 10.000.000, sama dengan batas QRIS.',
            'max.gte' => 'Batas maksimal harus lebih besar dari minimal.',
        ]);

        TopupSettings::save([
            'banks' => array_values(array_unique($data['banks'] ?? [])),
            'fee_admin' => (int) $data['fee_admin'],
            'fee_service' => (int) $data['fee_service'],
            'min' => (int) $data['min'],
            'max' => (int) $data['max'],
            'require_app_code' => $request->boolean('require_app_code'),
        ]);

        $kurang = TopupSettings::gatewayFee() - (int) $data['fee_admin'] - (int) $data['fee_service'];
        $back = redirect()->route('admin.topup.edit')->with('success', 'Pengaturan topup disimpan.');

        return $kurang > 0
            ? $back->with('warning', 'Biaya dari agen lebih kecil dari biaya Midtrans. OSPay menanggung Rp ' . number_format($kurang, 0, ',', '.') . ' per topup VA.')
            : $back;
    }

    /** Agen kehilangan PIN dan emailnya: PIN dihapus, agen membuat baru dengan password akunnya. */
    public function clearPin(User $user)
    {
        abort_unless($user->isAgent(), 404);
        $user->forceFill(['pin_hash' => null, 'pin_failed' => 0, 'pin_locked_until' => null])->save();

        return back()->with('success', 'PIN dihapus. Agen harus membuat PIN baru sebelum memakai saldo di web.');
    }
}
