<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;

class Probe extends Model
{
    protected $table = 'control_probes';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    public static function isBlocked(?string $ip): bool
    {
        return $ip !== null && self::where('ip', $ip)->where('created_at', '>', now()->subDay())->count() >= config('control.probe_block_after');
    }
}
