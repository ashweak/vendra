<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small platform-wide settings set in Vendra Control (e.g. how owners pay Vendra). */
class PlatformSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::find($key)?->value;

        return $v === null ? $default : json_decode($v, true);
    }

    public static function put(string $key, mixed $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value === null ? null : json_encode($value)]);
    }
}
