<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StockMovement extends Model
{
    public const TYPE_LABELS = [
        'initial' => 'Initial Stock',
        'manual_add' => 'Manual Restock',
        'manual_deduct' => 'Manual Deduction',
        'stocktake' => 'Stocktake Adjustment',
        'job_card_use' => 'Job Card Usage',
        'job_card_return' => 'Job Card Return',
        'po_receive' => 'PO Received',
    ];

    protected $fillable = [
        'spare_part_id',
        'type',
        'quantity_change',
        'stock_before',
        'stock_after',
        'unit_cost',
        'reference_type',
        'reference_id',
        'reason',
        'performed_by',
    ];

    protected $casts = [
        'quantity_change' => 'integer',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
        'unit_cost' => 'decimal:2',
    ];

    public function sparePart()
    {
        return $this->belongsTo(SparePart::class);
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucwords(str_replace('_', ' ', $this->type));
    }

    /**
     * Record an inventory movement for auditability across manual and automated flows.
     */
    public static function log(
        SparePart $part,
        string $type,
        int $quantityChange,
        int $stockBefore,
        int $stockAfter,
        ?float $unitCost = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $reason = null,
        ?int $performedBy = null,
    ): self {
        return self::create([
            'spare_part_id' => $part->id,
            'type' => $type,
            'quantity_change' => $quantityChange,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'unit_cost' => $unitCost,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reason' => $reason,
            'performed_by' => $performedBy ?? Auth::id(),
        ]);
    }
}
