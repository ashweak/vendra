<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recovery-code sign-in that waits (24 hours by default) and can be cancelled from the alert email. */
class Recovery extends Model
{
    protected $table = 'control_recoveries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function admin(): BelongsTo { return $this->belongsTo(Admin::class, 'control_admin_id'); }

    public function isOpen(): bool
    {
        return $this->completed_at === null && $this->cancelled_at === null;
    }
}
