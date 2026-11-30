<?php

namespace App\Console\Commands;

use App\Control\Audit;
use App\Control\ControlUrls;
use App\Models\Control\Admin;
use App\Models\Control\Enrolment;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The only way to create the first Control admin: from the server's command line, never the web.
 * Prints a one-time link (valid 30 minutes) to register that admin's passkey.
 */
class ControlAdmin extends Command
{
    protected $signature = 'control:admin {email} {name?} {--role=super : super, support, billing or auditor} {--url-only : Print only the link}';

    protected $description = 'Create (or re-link) a Vendra Control admin and print a one-time passkey link';

    public function handle(): int
    {
        if ((string) config('control.path') === '') {
            $this->error('Set CONTROL_PATH first (a long random path, e.g. ctl-'.Str::lower(Str::random(16)).').');

            return self::FAILURE;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        $role = (string) $this->option('role');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! isset(Admin::ROLES[$role])) {
            $this->error('Give a valid email and a role: '.implode(', ', array_keys(Admin::ROLES)).'.');

            return self::FAILURE;
        }

        $admin = Admin::where('email', $email)->first();
        if ($admin?->is_demo) {
            $this->error('That is the demo viewer.');

            return self::FAILURE;
        }
        $admin ??= Admin::create([
            'email' => $email, 'name' => (string) ($this->argument('name') ?: Str::before($email, '@')), 'role' => $role,
            'webauthn_handle' => bin2hex(random_bytes(32)),
        ]);
        $admin->forceFill(['active_at' => $admin->active_at ?? now(), 'locked_at' => null])->save();

        $token = Str::random(48);
        Enrolment::create(['control_admin_id' => $admin->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30)]);
        Audit::log('admin.enrolment_link_made', $admin, ['via' => 'command line', 'role' => $admin->role]);
        $url = ControlUrls::enrol($token);

        if ($this->option('url-only')) {
            $this->line($url);
        } else {
            $this->info("{$admin->name} <{$admin->email}> — {$admin->roleLabel()}");
            $this->line('Open this link within 30 minutes on the device that will hold the passkey:');
            $this->line($url);
            $this->comment('It works once. Keep the recovery codes it shows you somewhere offline.');
        }

        return self::SUCCESS;
    }
}
