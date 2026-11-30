<?php

namespace App\Control;

/** Personal details are hidden in Control until revealed with a fresh passkey tap. */
class Mask
{
    public static function email(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '—';
        }
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($name) - 1))).'@'.$domain;
    }

    public static function phone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) < 6) {
            return $phone ? '•••' : '—';
        }

        return substr($digits, 0, 4).'••••'.substr($digits, -3);
    }
}
