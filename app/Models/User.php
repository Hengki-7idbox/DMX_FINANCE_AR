<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Group (role) yang masih aktif.
     */
    public function activeRoles()
    {
        return $this->roles()->where('is_active', true);
    }

    /**
     * Apakah user boleh login: akun aktif + punya minimal satu group aktif.
     * super_admin selalu dianggap boleh.
     */
    public function canLogin(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->activeRoles()->exists();
    }

    /**
     * Cek akses halaman berdasarkan permission "page.*".
     * Hanya permission dari group yang aktif yang dihitung.
     */
    public function hasPageAccess(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->is_active) {
            return false;
        }

        return $this->activeRoles()
            ->with('permissions:id,name')
            ->get()
            ->pluck('permissions')
            ->flatten(1)
            ->contains(fn ($p) => $p->name === $permission);
    }

    /**
     * Gabungan nama permission dari semua group aktif.
     *
     * @return list<string>
     */
    public function activePermissionNames(): array
    {
        return $this->activeRoles()
            ->with('permissions:id,name')
            ->get()
            ->pluck('permissions')
            ->flatten(1)
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }
}
