<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Vendra Control account. Separate from Vendra's users: owners and staff can never sign in here. */
class Admin extends Model
{
    protected $table = 'control_admins';

    protected $guarded = ['id'];

    public const ROLES = [
        'super' => 'Super admin',
        'support' => 'Support',
        'billing' => 'Billing',
        'auditor' => 'Auditor (read-only)',
    ];

    /** What each role may do. Every Control route names one of these abilities. */
    public const ABILITIES = [
        'view' => ['super', 'support', 'billing', 'auditor'],
        'reveal' => ['super', 'support'],
        'support.view' => ['super', 'support'],
        'billing.manage' => ['super', 'billing'],
        'plans.manage' => ['super'],
        'business.status' => ['super'],
        'business.notes' => ['super', 'support', 'billing'],
        'users.lock' => ['super', 'support'],
        'users.manage' => ['super'],
        'system.manage' => ['super'],
        'admins.manage' => ['super'],
        'audit.all' => ['super', 'auditor'],
    ];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'active_at' => 'datetime', 'locked_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function passkeys(): HasMany { return $this->hasMany(Passkey::class, 'control_admin_id'); }
    public function sessions(): HasMany { return $this->hasMany(ControlSession::class, 'control_admin_id'); }
    public function recoveryCodes(): HasMany { return $this->hasMany(RecoveryCode::class, 'control_admin_id'); }

    public function can(string $ability): bool
    {
        if ($this->is_demo) {
            return in_array($ability, ['view', 'audit.all'], true); // the public demo's viewer never changes anything
        }

        return in_array($this->role, self::ABILITIES[$ability] ?? [], true);
    }

    public function isUsable(): bool
    {
        return $this->active_at !== null && $this->locked_at === null;
    }

    public function roleLabel(): string
    {
        return $this->is_demo ? 'Demo viewer (read-only)' : (self::ROLES[$this->role] ?? $this->role);
    }

    public function scopeUsable($q)
    {
        return $q->whereNotNull('active_at')->whereNull('locked_at');
    }
}
