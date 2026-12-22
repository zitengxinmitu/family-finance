<?php

namespace App\Models;

use App\Modules\Admin\Models\AdminLoginLog;
use App\Support\AdminPermissions;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable implements FilamentUser
{
    use Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_OPERATOR = 'operator';
    public const ROLE_FINANCE = 'finance';
    public const ROLE_READ_ONLY = 'read_only';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_OPERATOR,
        self::ROLE_FINANCE,
        self::ROLE_READ_ONLY,
    ];

    public const ROLE_LABELS = [
        self::ROLE_SUPER_ADMIN => '超级管理员',
        self::ROLE_OPERATOR => '运营管理员',
        self::ROLE_FINANCE => '财务管理员',
        self::ROLE_READ_ONLY => '只读管理员',
    ];

    protected $table = 'admins';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'disabled_at',
        'last_login_at',
        'last_login_ip',
    ];

    protected $attributes = [
        'role' => self::ROLE_SUPER_ADMIN,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public static function roleLabel(?string $role): string
    {
        return self::ROLE_LABELS[$role ?? self::ROLE_SUPER_ADMIN] ?? (string) $role;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isOperator(): bool
    {
        return $this->role === self::ROLE_OPERATOR;
    }

    public function isFinance(): bool
    {
        return $this->role === self::ROLE_FINANCE;
    }

    public function isReadOnly(): bool
    {
        return $this->role === self::ROLE_READ_ONLY;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function hasPermission(string $ability): bool
    {
        return AdminPermissions::allows($this, $ability);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(AdminLoginLog::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && ! $this->isDisabled()
            && in_array($this->role ?? self::ROLE_SUPER_ADMIN, self::ROLES, true);
    }
}
