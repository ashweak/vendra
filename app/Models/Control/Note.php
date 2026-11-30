<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Internal note about a business, visible only in Control. */
class Note extends Model
{
    protected $table = 'control_notes';

    protected $guarded = ['id'];

    public function admin(): BelongsTo { return $this->belongsTo(Admin::class, 'control_admin_id'); }
}
