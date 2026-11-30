<?php

/*
| Vendra Control: the platform owner's admin app. It shares Vendra's database but has its own
| address, accounts (passkeys only), session cookie, security headers and audit log.
*/

$demo = (bool) env('VENDRA_PUBLIC_DEMO', false);

return [
    // Secret path Control is served under (no leading slash). Empty = Control is switched off,
    // except in the public demo, which shows a read-only Control at /control.
    'path' => trim((string) env('CONTROL_PATH', $demo ? 'control' : ''), '/'),

    // Optional dedicated host (e.g. control.example.ph). When set, Control answers only there.
    'host' => env('CONTROL_HOST') ?: null,

    // Emergency switch: blocks every Control sign-in and every change.
    'lockdown' => (bool) env('CONTROL_LOCKDOWN', false),

    // Where security alerts go (falls back to every active Super admin's email).
    'alert_email' => env('CONTROL_ALERT_EMAIL') ?: null,

    // Passkey relying party; defaults to the address Control is opened on.
    'origin' => env('CONTROL_ORIGIN') ?: null,
    'rp_name' => 'Vendra Control',

    // Key for the audit log's hash chain. Set it separately so rotating APP_KEY doesn't break old rows.
    'audit_key' => env('CONTROL_AUDIT_KEY') ?: null,

    'idle_minutes' => 15,
    'absolute_hours' => 8,
    'step_up_minutes' => 5,
    'delay_minutes' => 15,          // suspend / reactivate a business
    'admin_change_hours' => 24,     // add, remove or change Control admins
    'recovery_wait_hours' => 24,

    // Passkey requests per IP (each sign-in or step-up attempt is two: options, then the answer).
    'login_per_minute' => 10,
    'login_per_hour' => 40,

    // Decoy paths that only scanners visit; repeat visitors are blocked from Control for a day.
    'decoys' => ['admin', 'admin/*', 'wp-admin', 'wp-admin/*', 'wp-login.php', 'phpmyadmin', 'phpmyadmin/*', '.env', '.git/*', 'administrator', 'cpanel'],
    'probe_block_after' => 20,

    'demo' => $demo,
];
