<?php

namespace App\Console\Commands;

use App\Models\Control\Admin;
use App\Models\Control\Passkey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * First Control admin on hosts without a shell. Runs at start-up when CONTROL_BOOTSTRAP_EMAIL is set:
 * while no real admin has registered a passkey, it creates that Super admin (if needed) and prints a
 * one-time 30-minute link to the server log. Once any admin has a passkey it does nothing at all.
 */
class ControlBootstrap extends Command
{
    protected $signature = 'control:bootstrap {email}';

    protected $description = 'Print a one-time passkey link for the first Vendra Control admin (only until one exists)';

    public function handle(): int
    {
        if ((string) config('control.path') === '' || config('control.demo')) {
            $this->warn('Control bootstrap skipped: set CONTROL_PATH, and use it outside the public demo.');

            return self::SUCCESS;
        }
        $realAdminIds = Admin::where('is_demo', false)->pluck('id');
        if (Passkey::whereIn('control_admin_id', $realAdminIds)->exists()) {
            $this->info('Vendra Control already has an admin with a passkey: bootstrap is off. You can remove CONTROL_BOOTSTRAP_EMAIL.');

            return self::SUCCESS;
        }
        $email = strtolower(trim((string) $this->argument('email')));
        $existing = Admin::where('email', $email)->where('is_demo', false)->first();
        if ($realAdminIds->isNotEmpty() && ! $existing) {
            $this->error('A different Control admin is waiting to register; bootstrap only works for that address.');

            return self::FAILURE;
        }

        Artisan::call('control:admin', ['email' => $email, 'name' => $existing?->name ?? 'Owner', '--role' => 'super', '--url-only' => true]);
        $url = trim(Artisan::output());
        $this->line('==================== VENDRA CONTROL ====================');
        $this->line('Register your passkey within 30 minutes (works once):');
        $this->line($url);
        $this->line('After that, remove CONTROL_BOOTSTRAP_EMAIL from the environment.');
        $this->line('========================================================');

        return self::SUCCESS;
    }
}
