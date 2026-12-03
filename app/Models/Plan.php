<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A plan businesses can be on: Libre (free), Starter, Pro. Edited in Vendra Control. */
class Plan extends Model
{
    protected $guarded = ['id'];

    /** Features a plan can switch on, with the words owners see. */
    public const FEATURES = [
        'custom_look' => 'All page layouts and colors',
        'gallery' => 'Photo gallery',
        'reports' => 'Reports',
        'csv_import' => 'Catalog import from a spreadsheet',
        'messenger' => 'Facebook Messenger inbox',
        'hide_badge' => 'No "Made with Vendra" badge',
    ];

    protected function casts(): array
    {
        return ['features' => 'array', 'price_monthly_cents' => 'integer', 'price_yearly_cents' => 'integer',
            'staff_limit' => 'integer', 'ai_monthly_limit' => 'integer', 'module_limit' => 'integer'];
    }

    public function has(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }

    public function isFree(): bool
    {
        return $this->price_monthly_cents === 0 && $this->price_yearly_cents === 0;
    }

    public function price(string $cycle): int
    {
        return $cycle === 'yearly' ? $this->price_yearly_cents : $this->price_monthly_cents;
    }

    public static function byKey(string $key): self
    {
        return self::where('key', $key)->firstOrFail();
    }

    /** Copies the plan's limits onto a subscription (other code reads them from there). */
    public function applyTo(Subscription $sub): Subscription
    {
        $sub->forceFill([
            'plan_id' => $this->id, 'plan_name' => $this->name, 'staff_limit' => $this->staff_limit,
            'ai_monthly_limit' => $this->ai_monthly_limit,
            'monthly_fee_cents' => $sub->billing_cycle === 'yearly' ? intdiv($this->price_yearly_cents, 12) : $this->price_monthly_cents,
        ]);

        return $sub;
    }
}
