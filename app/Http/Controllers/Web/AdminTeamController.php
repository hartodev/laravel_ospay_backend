<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\AdminScope;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Superadmin utama mengelola admin lain. Setiap perubahan meminta password sendiri. */
class AdminTeamController extends Controller
{
    public function index()
    {
        return view('admin.admins.index', ['rows' => User::where('role', 'superadmin')->orderBy('id')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->ownPassword() + [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'scope' => ['required', Rule::in($this->scopes())],
        ], [
            'current_password.*' => 'Password Anda salah.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'password.min' => 'Password admin baru minimal 10 karakter.',
        ]);

        $admin = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => 'superadmin', 'status' => 'active']);
        $admin->forceFill(['admin_scope' => $data['scope'] === 'penuh' ? null : $data['scope']])->save();

        return back()->with('success', "{$admin->name} ditambahkan. Minta ia mengganti password dan menyalakan 2FA.");
    }

    public function update(Request $request, User $user, TwoFactorService $twoFactor)
    {
        abort_unless($user->isSuperAdmin(), 404);

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Akun sendiri tidak bisa diubah dari sini.');
        }

        $data = $request->validate($this->ownPassword() + [
            'scope' => ['required', Rule::in($this->scopes())],
            'status' => ['required', 'in:active,suspended'],
        ], ['current_password.*' => 'Password Anda salah.']);

        $user->forceFill([
            'admin_scope' => $data['scope'] === 'penuh' ? null : $data['scope'],
            'status' => $data['status'],
            'remember_token' => Str::random(60),
        ])->save();
        $user->tokens()->delete();

        if ($request->boolean('reset_2fa')) {
            $twoFactor->disable($user);
        }

        return back()->with('success', "Hak {$user->name} disimpan.");
    }

    /** @return array<string, list<string>> */
    private function ownPassword(): array
    {
        return ['current_password' => ['required', 'current_password:web']];
    }

    /** @return list<string> */
    private function scopes(): array
    {
        return [...array_keys(AdminScope::LABELS), 'penuh'];
    }
}
