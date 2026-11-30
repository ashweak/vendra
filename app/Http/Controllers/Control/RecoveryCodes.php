<?php

namespace App\Http\Controllers\Control;

use App\Models\Control\Admin;
use App\Models\Control\RecoveryCode;

/** Ten one-time codes, shown once. Making new ones retires the old unused ones. */
class RecoveryCodes
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I

    /** @return string[] plain codes, to show once */
    public static function regenerate(Admin $admin): array
    {
        $admin->recoveryCodes()->whereNull('used_at')->update(['used_at' => now()]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = substr($raw, 0, 5).'-'.substr($raw, 5);
            $admin->recoveryCodes()->create(['code_hash' => RecoveryCode::hashOf($code)]);
            $codes[] = $code;
        }

        return $codes;
    }
}
