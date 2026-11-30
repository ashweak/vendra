<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A risky change that waits before it runs and can be cancelled meanwhile. */
class PendingAction extends Model
{
    protected $table = 'control_pending_actions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'run_at' => 'datetime', 'ran_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function admin(): BelongsTo { return $this->belongsTo(Admin::class, 'control_admin_id'); }

    public function scopeWaiting($q)
    {
        return $q->whereNull('ran_at')->whereNull('cancelled_at');
    }

    public function state(): string
    {
        return $this->cancelled_at ? 'cancelled' : ($this->ran_at ? 'done' : 'waiting');
    }
}
