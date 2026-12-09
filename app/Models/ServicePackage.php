<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePackage extends Model
{
    protected $fillable = [
        'name',
        'category',
        'description',
        'labour_description',
        'labour_charge',
        'is_active',
    ];

    protected $casts = [
        'labour_charge' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(ServicePackageItem::class);
    }

    public function getPartsTotalAttribute(): float
    {
        return round((float) $this->items->sum(
            fn (ServicePackageItem $item) => $item->quantity * (float) ($item->sparePart?->unit_price ?? 0)
        ), 2);
    }

    public function getEstimatedTotalAttribute(): float
    {
        return round($this->parts_total + (float) $this->labour_charge, 2);
    }

    public function hasSufficientStock(): bool
    {
        foreach ($this->items as $item) {
            if (! $item->sparePart || (int) $item->sparePart->stock < (int) $item->quantity) {
                return false;
            }
        }

        return true;
    }
}
