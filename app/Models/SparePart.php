<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SparePart extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'category', 'brand', 'part_number',
        'stock', 'min_stock', 'max_stock', 'unit_price', 'cost_price',
        'expiry_date', 'manufacture_date',
        'supplier_name', 'supplier_contact', 'is_special_order',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'manufacture_date' => 'date',
        'is_special_order' => 'boolean',
    ];

    public function jobCardParts()
    {
        return $this->hasMany(JobCardPart::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getUnitProfitAttribute(): float
    {
        return round((float) $this->unit_price - (float) ($this->cost_price ?? 0), 2);
    }

    public function getProfitMarginAttribute(): ?float
    {
        $sell = (float) $this->unit_price;
        if ($sell <= 0) {
            return null;
        }

        return round((($sell - (float) ($this->cost_price ?? 0)) / $sell) * 100, 1);
    }

    public function isLowStock(): bool
    {
        return $this->stock <= $this->min_stock;
    }

    public function isOverStock(): bool
    {
        return $this->stock >= $this->max_stock;
    }

    public function stockStatus(): string
    {
        if ($this->stock <= 0) {
            return 'out';
        }
        if ($this->isLowStock()) {
            return 'low';
        }

        return 'ok';
    }
}
