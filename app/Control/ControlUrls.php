<?php

namespace App\Control;

/** Absolute links into Control for emails and commands (the path is configured, so never hard-coded). */
class ControlUrls
{
    public static function enrol(string $token): string
    {
        return route('control.enrol', ['token' => $token]);
    }
}
