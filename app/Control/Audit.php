<?php

namespace App\Control;

use App\Models\Control\Admin;
use App\Models\Control\AuditEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Control's append-only log. Each row stores the hash of its own content plus the previous row's
 * hash, so editing or deleting any row breaks every hash after it and verify() finds it.
 */
class Audit
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    private const SECRET_KEYS = ['public_key', 'token', 'code', 'challenge', 'password', 'secret'];

    public static function log(string $action, ?Model $subject = null, array $details = [], ?Admin $admin = null): AuditEntry
    {
        $admin ??= ControlContext::admin();
        $details = self::scrub($details);
        if ($subject && ! is_int($subject->getKey()) && ! ctype_digit((string) $subject->getKey())) {
            $details['subject_key'] = mb_substr((string) $subject->getKey(), 0, 8).'…'; // enough to tell sessions apart, not to reuse one
        }
        $request = request();

        return DB::transaction(function () use ($action, $subject, $details, $admin, $request) {
            $prev = AuditEntry::query()->orderByDesc('id')->lockForUpdate()->value('hash') ?? self::GENESIS;
            $row = [
                'control_admin_id' => $admin?->id,
                'admin_name' => $admin?->name,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                // Numeric keys only (sessions have random text IDs: those go in the details instead).
                'subject_id' => is_int($subject?->getKey()) || ctype_digit((string) $subject?->getKey()) ? (int) $subject->getKey() : null,
                'details' => $details ?: null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'created_at' => now()->startOfSecond(),
                'prev_hash' => $prev,
            ];
            $row['hash'] = self::hashOf($row);

            return AuditEntry::create($row);
        });
    }

    /** @return array{ok: bool, checked: int, broken_at: ?int} */
    public static function verify(): array
    {
        $prev = self::GENESIS;
        $checked = 0;
        foreach (AuditEntry::query()->orderBy('id')->lazyById(500) as $e) {
            $row = [
                'control_admin_id' => $e->control_admin_id, 'admin_name' => $e->admin_name, 'action' => $e->action,
                'subject_type' => $e->subject_type, 'subject_id' => $e->subject_id, 'details' => $e->details,
                'ip' => $e->ip, 'user_agent' => $e->user_agent, 'created_at' => $e->created_at, 'prev_hash' => $e->prev_hash,
            ];
            if ($e->prev_hash !== $prev || ! hash_equals($e->hash, self::hashOf($row))) {
                Cache::forever('control.chain_broken_at', $e->id);

                return ['ok' => false, 'checked' => $checked, 'broken_at' => $e->id];
            }
            $prev = $e->hash;
            $checked++;
        }
        Cache::forget('control.chain_broken_at');

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null];
    }

    /** Set when the last check found tampering: Control turns read-only until it passes again. */
    public static function chainBroken(): bool
    {
        return Cache::has('control.chain_broken_at');
    }

    private static function hashOf(array $row): string
    {
        $details = is_array($row['details']) ? self::canonical($row['details']) : $row['details'];
        $canonical = json_encode([
            $row['prev_hash'], $row['control_admin_id'] === null ? null : (int) $row['control_admin_id'], $row['admin_name'], $row['action'], $row['subject_type'],
            $row['subject_id'] === null ? null : (int) $row['subject_id'], $details, $row['ip'], $row['user_agent'],
            \Illuminate\Support\Carbon::parse($row['created_at'])->utc()->format('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $canonical, (string) (config('control.audit_key') ?: config('app.key')));
    }

    /** Object keys sorted at every level (databases may reorder JSON keys); list order kept. */
    private static function canonical(array $a): array
    {
        if (! array_is_list($a)) {
            ksort($a, SORT_STRING);
        }

        return array_map(fn ($v) => is_array($v) ? self::canonical($v) : $v, $a);
    }

        private static function scrub(array $details): array
    {
        foreach ($details as $k => $v) {
            if (is_array($v)) {
                $details[$k] = self::scrub($v);
            } elseif (is_string($k) && collect(self::SECRET_KEYS)->contains(fn ($s) => str_contains(strtolower($k), $s))) {
                $details[$k] = '[hidden]';
            }
        }

        return $details;
    }
}
