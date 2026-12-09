<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = [
        'job_card_id', 'invoice_number', 'customer_name',
        'subtotal', 'discount_amount', 'discount_reason',
        'tax_rate', 'tax_amount', 'total',
        'amount_paid', 'status', 'due_date',
        'next_service_km', 'next_service_date',
        'notes', 'void_reason', 'voided_at', 'voided_by', 'generated_by',
    ];

    protected $casts = [
        'due_date' => 'date',
        'next_service_date' => 'date',
        'voided_at' => 'datetime',
    ];

    public function jobCard()
    {
        return $this->belongsTo(JobCard::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function generator()
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function voider()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function recalculate(): void
    {
        if ($this->status === 'void') {
            return;
        }

        $paid = $this->payments()->sum('amount');

        if ($this->total <= 0) {
            // Nothing owed — treat as settled immediately.
            $status = 'paid';
        } elseif ($paid >= $this->total) {
            $status = 'paid';
        } elseif ($paid > 0) {
            $status = 'partial';
        } else {
            $status = 'unpaid';
        }

        $this->update(['amount_paid' => $paid, 'status' => $status]);
    }

    public function getBalanceAttribute(): float
    {
        if ($this->status === 'void') {
            return 0.0;
        }

        return max(0, $this->total - $this->amount_paid);
    }
}
