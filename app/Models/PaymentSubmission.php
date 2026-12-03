<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An owner's "I paid": plan, cycle, amount, GCash/bank reference and a screenshot. Vendra Control
 * approves (the plan is extended) or rejects it with a reason. Not tenant-scoped: Control reads all,
 * and owner pages always filter by their business.
 */
class PaymentSubmission extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['proof_data'];

    public function business(): BelongsTo { return $this->belongsTo(Business::class); }
    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(Control\Admin::class, 'reviewed_by'); }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'amount_cents' => 'integer'];
    }

    public function hasProof(): bool
    {
        return $this->proof_mime !== null && $this->getRawOriginal('proof_data') !== null;
    }
}
