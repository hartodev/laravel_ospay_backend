<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Support\Tenancy;
use Laravel\Sanctum\HasApiTokens;

/**
 * @mixin IdeHelperUser
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'role',
        'status',
        'parent_agent_id',
        'subdomain',
        'store_name',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery',
        'two_factor_step',
        'pin_hash',
        'pin_failed',
        'pin_locked_until',
    ];

    protected $casts = [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin_locked_until' => 'datetime',
            'closed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'array',
    ];

    /**
     * Setiap agen WAJIB punya subdomain (toko), apa pun jalur pendaftarannya
     * (web, API/mobile, seeder). Kalau belum diisi, dibuat otomatis dari nama.
     */
    protected static function booted(): void
    {
        // Begitu diaktifkan (web atau API), tanda "ditolak" dihapus.
        static::updating(function (User $user) {
            if ($user->getOriginal('closed_at') !== null && $user->isDirty('status') && $user->status !== 'suspended') {
                throw \Illuminate\Validation\ValidationException::withMessages(['user' => ['Akun ini sudah dihapus pemiliknya dan tidak bisa diaktifkan lagi.']]);
            }
            if ($user->status === 'active' && $user->rejected_at !== null) {
                $user->rejected_at = null;
            }
        });
        static::creating(function (User $user) {
            if ($user->role === 'agen') {
                if (blank($user->store_name)) {
                    $user->store_name = $user->name;
                }

                if (blank($user->subdomain)) {
                    $user->subdomain = Tenancy::uniqueSubdomain($user->store_name);
                }
            }
        });
    }

    /** Email atur ulang password memakai tampilan OSPAY (tautan ke halaman web). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\OspayResetPassword($token));
    }

    /** Nama yang tampil sebagai nama toko. */
    public function storeLabel(): string
    {
        return $this->store_name ?: $this->name;
    }

    /** Alamat toko tanpa skema, mis. "ospay.test/tokoabc" (mode path) atau "tokoabc.ospay.test". */
    public function storeHost(): ?string
    {
        return $this->subdomain ? Tenancy::hostFor($this->subdomain) : null;
    }

    /*
     * ================================================================
     * ROLE
     * ================================================================
     */

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isAgent(): bool
    {
        return $this->role === 'agen';
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    /*
     * ================================================================
     * STATUS
     * ================================================================
     */

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Akun ini milik toko tersebut? (pemilik toko atau sub-user-nya)
     */
    public function belongsToTenant(self $tenant): bool
    {
        return Tenancy::belongsToStore($this, $tenant);
    }

    /*
     * ================================================================
     * WALLET
     * ================================================================
     *
     * Hanya agen yang seharusnya mempunyai wallet.
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(
            Wallets::class,
            'user_id'
        );
    }

    /*
     * ================================================================
     * TRANSACTIONS
     * ================================================================
     */

    public function transactions(): HasMany
    {
        return $this->hasMany(
            Transactions::class
        );
    }

    /*
     * ================================================================
     * DEPOSITS
     * ================================================================
     */

    public function deposits(): HasMany
    {
        return $this->hasMany(
            Deposits::class
        );
    }

    /*
     * ================================================================
     * PARENT AGENT
     * ================================================================
     */

    public function parentAgent(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'parent_agent_id'
        );
    }

    /*
     * ================================================================
     * SUB USERS
     * ================================================================
     */

    public function subUsers(): HasMany
    {
        return $this->hasMany(
            User::class,
            'parent_agent_id'
        );
    }

    /*
     * ================================================================
     * COMMISSIONS
     * ================================================================
     */

    public function commissions(): HasMany
    {
        return $this->hasMany(
            Commissions::class,
            'agent_id'
        );
    }
}
