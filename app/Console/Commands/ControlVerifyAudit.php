<?php

namespace App\Console\Commands;

use App\Control\Alerts;
use App\Control\Audit;
use App\Models\Control\AuditEntry;
use Illuminate\Console\Command;

/** Nightly: re-checks the whole audit chain and emails the last hash (keep the emails as an outside record). */
class ControlVerifyAudit extends Command
{
    protected $signature = 'control:verify-audit {--quiet-ok : Don\'t email when the check passes}';

    protected $description = 'Check Vendra Control\'s audit log for edited or deleted rows';

    public function handle(): int
    {
        $r = Audit::verify();
        if (! $r['ok']) {
            Alerts::send('Audit log check FAILED', "Row {$r['broken_at']} of the Control audit log doesn't match its hash. Control is read-only until the check passes.");
            $this->error("Broken at row {$r['broken_at']} after {$r['checked']} good rows.");

            return self::FAILURE;
        }
        $last = AuditEntry::query()->orderByDesc('id')->first();
        $this->info("OK: {$r['checked']} rows. Last hash: ".($last?->hash ?? 'none'));
        if (! $this->option('quiet-ok') && $last) {
            Alerts::send('Daily audit check passed', "{$r['checked']} rows checked. Last row #{$last->id} hash:\n{$last->hash}\nKeep this email: if the log is ever rewritten, this hash won't match.");
        }

        return self::SUCCESS;
    }
}
