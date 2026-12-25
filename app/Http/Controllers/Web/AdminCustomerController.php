<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GuestCheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Superadmin: pelanggan (user umum dan sub-user agen). */
class AdminCustomerController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,suspended'],
            'agent' => ['nullable', 'integer'],
        ]);

        $query = $this->customers()
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%' . addcslashes(trim($v), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['agent'] ?? null, fn ($q, $v) => $q->where('parent_agent_id', $v));

        return view('admin.customers.index', [
            'total' => (clone $query)->count(),
            'rows' => $query->with('parentAgent')
                ->withCount(['transactions as sukses' => fn ($q) => $q->where('status', 'success')])
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function block(User $user)
    {
        $this->assertCustomer($user);

        $user->forceFill(['status' => 'suspended', 'remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();

        return back()->with('success', "{$user->name} diblokir dan dikeluarkan dari semua perangkat.");
    }

    public function unblock(User $user)
    {
        $this->assertCustomer($user);
        $user->update(['status' => 'active']);

        return back()->with('success', "Blokir {$user->name} dibuka.");
    }

    public function reset(User $user)
    {
        $this->assertCustomer($user);

        if (! $user->isActive()) {
            return back()->with('error', 'Buka blokirnya dulu sebelum mengirim tautan.');
        }

        try {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            report($e);
            $status = null;
        }

        return match ($status) {
            Password::RESET_LINK_SENT => back()->with('success', "Tautan ganti password dikirim ke {$user->email}."),
            Password::RESET_THROTTLED => back()->with('error', 'Tautan baru saja dikirim. Tunggu satu menit.'),
            default => back()->with('error', 'Email gagal dikirim. Periksa pengaturan email server.'),
        };
    }

    private function customers()
    {
        // Akun "Tamu" dipakai bersama semua pembeli tanpa akun, jadi tidak ditampilkan.
        return User::query()->where('role', 'user')->whereNull('closed_at')->where('email', '!=', GuestCheckoutService::GUEST_EMAIL);
    }

    private function assertCustomer(User $user): void
    {
        abort_unless($user->isUser() && $user->closed_at === null && $user->email !== GuestCheckoutService::GUEST_EMAIL, 404);
    }
}
