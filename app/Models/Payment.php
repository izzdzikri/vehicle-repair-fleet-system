<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    public const METHOD_LABELS = [
        'cash' => 'Cash',
        'duitnow_qr' => 'DuitNow QR',
        'bank_transfer' => 'Bank Transfer (IBG/DuitNow)',
        'card' => 'Credit / Debit Card',
        'ewallet' => 'E-Wallet (TnG / GrabPay)',
        'online' => 'Online (FPX)',
    ];

    protected $fillable = [
        'invoice_id', 'amount', 'method', 'reference_no', 'paid_at', 'recorded_by', 'notes',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    public function getMethodLabelAttribute(): string
    {
        return self::METHOD_LABELS[$this->method] ?? ucfirst(str_replace('_', ' ', (string) $this->method));
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
