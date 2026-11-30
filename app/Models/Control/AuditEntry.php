<?php

namespace App\Models\Control;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One row of Control's hash-chained log. Rows are written once by App\Control\Audit and never changed. */
class AuditEntry extends Model
{
    protected $table = 'control_audit_logs';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Control audit log rows cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Control audit log rows cannot be deleted.'));
    }
}
