<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A signed-in Control session. Ending the row ends the session everywhere, immediately. */
class ControlSession extends Model
{
    protected $table = 'control_sessions';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'stepped_up_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function admin(): BelongsTo { return $this->belongsTo(Admin::class, 'control_admin_id'); }

    public function isLive(): bool
    {
        return $this->ended_at === null
            && $this->last_seen_at->gt(now()->subMinutes(config('control.idle_minutes')))
            && $this->created_at->gt(now()->subHours(config('control.absolute_hours')));
    }

    public function isSteppedUp(): bool
    {
        return $this->stepped_up_at !== null && $this->stepped_up_at->gt(now()->subMinutes(config('control.step_up_minutes')));
    }

    public function end(string $reason): void
    {
        if ($this->ended_at === null) {
            $this->forceFill(['ended_at' => now(), 'ended_reason' => $reason])->save();
        }
    }
}
