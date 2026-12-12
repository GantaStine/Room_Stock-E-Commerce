<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'branch_id', 'product_variant_id', 'user_id', 'type', 'quantity',
        'reference_type', 'reference_id', 'notes', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'quantity' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
