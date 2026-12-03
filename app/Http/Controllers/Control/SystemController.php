<?php

namespace App\Http\Controllers\Control;

use App\Control\Audit;
use App\Services\Backup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    public function index()
    {
        $backups = [];
        try {
            $backups = array_slice((new Backup)->list(), 0, 5);
        } catch (\Throwable) {
            // storage not reachable: shown as "none" below
        }

        return view('control.system', [
            'checks' => $this->checks(),
            'jobs' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->orderByDesc('id')->limit(20)->get(['id', 'queue', 'failed_at', 'exception']),
            'backups' => $backups,
        ]);
    }

    /** Sends one email through the configured mailer, so you can see that email really leaves the server. */
    public function testEmail()
    {
        $to = config('control.alert_email') ?: $this->admin()->email;
        $mailer = (string) config('mail.default');
        if ($mailer === 'log' || $mailer === 'array') {
            return back()->withErrors(['mail' => "Email is set to \"{$mailer}\", so nothing leaves the server. Set MAIL_MAILER=brevo and BREVO_API_KEY."]);
        }
        try {
            \Illuminate\Support\Facades\Mail::raw("This is a test from Vendra Control.\n\nIf you can read this, emails such as verification links and alerts are being delivered.", function ($m) use ($to) {
                $m->to($to)->subject('Vendra test email');
            });
        } catch (\Throwable $e) {
            Audit::log('system.test_email_failed', null, ['mailer' => $mailer, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['mail' => 'Sending failed ('.$mailer.'): '.mb_substr($e->getMessage(), 0, 300)]);
        }
        Audit::log('system.test_email_sent', null, ['mailer' => $mailer, 'to' => $to]);

        return back()->with('status', "Sent through {$mailer} to {$to}. Check that inbox (and Spam).");
    }

    public function retry(int $id)
    {
        $job = DB::table('failed_jobs')->where('id', $id)->first() ?? abort(404);
        Artisan::call('queue:retry', ['id' => [$job->uuid]]);
        Audit::log('system.job_retried', null, ['failed_job_id' => $id, 'queue' => $job->queue]);

        return back()->with('status', 'Job sent back to the queue.');
    }

    public function forget(int $id)
    {
        $job = DB::table('failed_jobs')->where('id', $id)->first() ?? abort(404);
        Artisan::call('queue:forget', ['id' => $job->uuid]);
        Audit::log('system.job_forgotten', null, ['failed_job_id' => $id, 'queue' => $job->queue]);

        return back()->with('status', 'Failed job removed.');
    }

    /** Configuration a production Vendra should have. Values themselves are never shown. */
    private function checks(): array
    {
        $https = str_starts_with((string) config('app.url'), 'https://') || request()->isSecure();

        return [
            ['Debug mode is off', ! config('app.debug'), 'Set APP_DEBUG=false: debug pages reveal code and settings.'],
            ['App key is set', (bool) config('app.key'), 'Run php artisan key:generate once and keep the key safe.'],
            ['Served over HTTPS', $https, 'Use HTTPS so passwords, cookies and passkeys are protected in transit.'],
            ['Secure session cookie', (bool) config('session.secure') || request()->isSecure(), 'Set SESSION_SECURE_COOKIE=true.'],
            ['Email can be sent', config('mail.default') !== 'log' || config('control.demo'), 'Set MAIL_MAILER=brevo and BREVO_API_KEY (free hosts block SMTP ports), plus MAIL_FROM_ADDRESS.'],
            ['Alert address set', (bool) config('control.alert_email') || config('control.demo'), 'Set CONTROL_ALERT_EMAIL to the inbox that gets security alerts.'],
            ['Separate audit key', (bool) config('control.audit_key') || config('control.demo'), 'Set CONTROL_AUDIT_KEY (a long random string) so rotating APP_KEY never breaks the audit chain.'],
            ['Backups configured', (bool) config('vendra.backups_enabled') || config('control.demo'), 'Turn on encrypted backups (see README → Backups).'],
            ['Lockdown is off', ! config('control.lockdown'), 'CONTROL_LOCKDOWN=true is set: sign-ins and changes are blocked.'],
        ];
    }
}
