<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inventory extends Model
{
    protected $fillable = [
        'branch_id', 'product_variant_id', 'qty_on_hand', 'qty_reserved', 'qty_transit', 'qty_minimum',
    ];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'integer',
            'qty_reserved' => 'integer',
            'qty_transit' => 'integer',
            'qty_minimum' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function getQtyAvailableAttribute(): int
    {
        return max(0, $this->qty_on_hand - $this->qty_reserved);
    }
}
