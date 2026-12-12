<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingSetting extends Model
{
    protected $fillable = [
        'base_fee',
        'included_distance_km',
        'per_kilometer_fee',
        'additional_fee',
    ];

    protected function casts(): array
    {
        return [
            'base_fee' => 'decimal:2',
            'included_distance_km' => 'decimal:2',
            'per_kilometer_fee' => 'decimal:2',
            'additional_fee' => 'decimal:2',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(
            ['id' => 1],
            [
                'base_fee' => 10000,
                'included_distance_km' => 3,
                'per_kilometer_fee' => 2500,
                'additional_fee' => 0,
            ],
        );
    }
}
