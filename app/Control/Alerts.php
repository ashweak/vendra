<?php

namespace App\Control;

use App\Models\Control\Admin;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Security alerts by email. Never contains secrets, codes or links that sign anyone in. */
class Alerts
{
    public static function send(string $subject, string $body, ?string $extraTo = null): void
    {
        $to = collect([config('control.alert_email'), $extraTo])->filter();
        if ($to->isEmpty()) {
            $to = Admin::usable()->where('role', 'super')->where('is_demo', false)->pluck('email');
        }
        foreach ($to->unique() as $address) {
            try {
                Mail::raw($body."\n\nTime: ".now()->toDayDateTimeString().' (UTC)'."\nIf this wasn't you, set CONTROL_LOCKDOWN=true on your host right away.",
                    fn ($m) => $m->to($address)->subject('[Vendra Control] '.$subject));
            } catch (\Throwable $e) {
                Log::warning('Control alert could not be sent', ['subject' => $subject, 'error' => $e->getMessage()]);
            }
        }
    }
}
