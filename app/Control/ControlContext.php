<?php

namespace App\Control;

use App\Models\Control\Admin;
use App\Models\Control\ControlSession;

/** The signed-in Control admin and session for the current request (set by ControlAuthenticate). */
class ControlContext
{
    private static ?Admin $admin = null;

    private static ?ControlSession $session = null;

    public static function set(?Admin $admin, ?ControlSession $session): void
    {
        self::$admin = $admin;
        self::$session = $session;
    }

    public static function admin(): ?Admin
    {
        return self::$admin;
    }

    public static function session(): ?ControlSession
    {
        return self::$session;
    }
}
