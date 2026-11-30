<?php

namespace App\Control;

use App\Models\Business;
use App\Models\Control\Admin;
use App\Models\Control\Enrolment;
use App\Models\Control\PendingAction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Risky changes wait before they run (15 minutes for a business's status, 24 hours for Control
 * admins), email an alert when scheduled, and can be cancelled from any signed-in device meanwhile.
 */
class PendingActions
{
    public const LABELS = [
        'business.suspend' => 'Suspend business',
        'business.reactivate' => 'Reactivate business',
        'admin.add' => 'Add Control admin',
        'admin.remove' => 'Remove Control admin',
        'admin.role' => 'Change Control admin role',
    ];

    public static function schedule(string $action, ?\Illuminate\Database\Eloquent\Model $subject, array $payload, string $summary): PendingAction
    {
        abort_unless(isset(self::LABELS[$action]), 422);
        $admin = ControlContext::admin();
        $delay = str_starts_with($action, 'admin.')
            ? now()->addHours(config('control.admin_change_hours'))
            : now()->addMinutes(config('control.delay_minutes'));

        $p = PendingAction::create([
            'control_admin_id' => $admin?->id, 'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null, 'subject_id' => $subject?->getKey(),
            'payload' => $payload, 'summary' => mb_substr($summary, 0, 250), 'run_at' => $delay,
        ]);
        Audit::log('pending.scheduled', $p, ['action' => $action, 'summary' => $p->summary, 'run_at' => $p->run_at->toIso8601String()]);
        Alerts::send('Scheduled: '.self::LABELS[$action],
            "{$p->summary}\nScheduled by {$admin?->name}. It runs at {$p->run_at->toDayDateTimeString()} (UTC) unless cancelled in Control → Security → Waiting changes.");

        return $p;
    }

    public static function cancel(PendingAction $p): void
    {
        if ($p->state() !== 'waiting') {
            throw new RuntimeException('Only waiting changes can be cancelled.');
        }
        $p->forceFill(['cancelled_at' => now(), 'cancelled_by' => ControlContext::admin()?->id])->save();
        Audit::log('pending.cancelled', $p, ['action' => $p->action, 'summary' => $p->summary]);
        Alerts::send('Cancelled: '.self::LABELS[$p->action], "{$p->summary}\nCancelled by ".(ControlContext::admin()?->name ?? 'system').'.');
    }

    /** Runs every due change. Safe to call often: at most once a minute does any work. */
    public static function runDue(bool $force = false): int
    {
        if (! $force && ! Cache::add('control.pending.tick', 1, 60)) {
            return 0;
        }
        $n = 0;
        foreach (PendingAction::waiting()->where('run_at', '<=', now())->orderBy('id')->get() as $p) {
            // Claim it first, so two workers never run the same change.
            $claimed = PendingAction::whereKey($p->id)->whereNull('ran_at')->whereNull('cancelled_at')->update(['ran_at' => now()]);
            if (! $claimed) {
                continue;
            }
            try {
                $result = self::perform($p);
            } catch (\Throwable $e) {
                $result = 'Failed: '.mb_substr($e->getMessage(), 0, 200);
            }
            $p->forceFill(['result' => $result])->save();
            Audit::log('pending.ran', $p, ['action' => $p->action, 'summary' => $p->summary, 'result' => $result], $p->admin);
            $n++;
        }

        return $n;
    }

    private static function perform(PendingAction $p): string
    {
        $data = $p->payload ?? [];
        switch ($p->action) {
            case 'business.suspend':
            case 'business.reactivate':
                $b = Business::findOrFail($p->subject_id);
                $b->update(['status' => $p->action === 'business.suspend' ? 'suspended' : 'active']);

                return 'Business is now '.$b->status.'.';

            case 'admin.add':
                $a = Admin::findOrFail($p->subject_id);
                $a->forceFill(['active_at' => now()])->save();
                $token = Str::random(48);
                Enrolment::create(['control_admin_id' => $a->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);
                $url = ControlUrls::enrol($token);
                // The sign-up link goes only to the new admin; the alert to super admins never contains it.
                \Illuminate\Support\Facades\Mail::raw("You were added to Vendra Control as {$a->roleLabel()}.\nRegister your passkey within 24 hours: {$url}\nYou'll need a device with a fingerprint, face unlock or PIN.",
                    fn ($m) => $m->to($a->email)->subject('Your Vendra Control access'));
                Alerts::send('Admin added', "{$a->name} ({$a->email}) was added as {$a->roleLabel()} and emailed a passkey link.");

                return 'Admin activated; passkey link emailed.';

            case 'admin.remove':
                $a = Admin::findOrFail($p->subject_id);
                $a->forceFill(['locked_at' => now()])->save();
                $a->sessions()->whereNull('ended_at')->get()->each->end('admin removed');
                $a->passkeys()->delete();
                Alerts::send('Admin removed', "{$a->name} ({$a->email}) can no longer sign in to Control.");

                return 'Admin removed; sessions ended and passkeys deleted.';

            case 'admin.role':
                $a = Admin::findOrFail($p->subject_id);
                $role = $data['role'] ?? null;
                if (! isset(Admin::ROLES[$role])) {
                    throw new RuntimeException('Unknown role.');
                }
                $a->forceFill(['role' => $role])->save();
                $a->sessions()->whereNull('ended_at')->get()->each->end('role changed');

                return "Role is now {$a->roleLabel()}.";
        }

        throw new RuntimeException('Unknown action.');
    }
}
