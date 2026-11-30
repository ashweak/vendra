<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;

class RecoveryCode extends Model
{
    protected $table = 'control_recovery_codes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    /** Codes are shown once; only their hashes are kept. Format: XXXXX-XXXXX (letters and digits, no look-alikes). */
    public static function hashOf(string $code): string
    {
        return hash_hmac('sha256', strtoupper(str_replace([' ', '-'], '', trim($code))), (string) (config('control.audit_key') ?: config('app.key')));
    }
}
