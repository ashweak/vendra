<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One-time link to register an admin's first passkey (made by `php artisan control:admin`). */
class Enrolment extends Model
{
    protected $table = 'control_enrolments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function admin(): BelongsTo { return $this->belongsTo(Admin::class, 'control_admin_id'); }

    public static function findUsable(string $token): ?self
    {
        $e = self::where('token_hash', hash('sha256', $token))->first();

        return $e && $e->used_at === null && $e->expires_at->isFuture() ? $e : null;
    }
}
