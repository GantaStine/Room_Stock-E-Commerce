<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'method', 'amount', 'proof_path', 'status', 'verified_by', 'verified_at', 'notes',
        'destination_bank_name', 'destination_account_name', 'destination_account_number',
        'destination_qris_image_path', 'provider', 'gateway_order_id', 'gateway_transaction_id',
        'gateway_redirect_url',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'verified_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CustomerOrder::class, 'order_id');
    }
}
