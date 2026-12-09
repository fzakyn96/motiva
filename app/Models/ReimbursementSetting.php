<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class ReimbursementSetting extends Model
{
    use UsesUuid;

    protected $fillable = [
        'transport_service_fee_percent',
        'transport_manfee_percent',
        'travel_manfee_percent',
        'manfee_rounding_mode',
    ];

    protected function casts(): array
    {
        return [
            'transport_service_fee_percent' => 'decimal:2',
            'transport_manfee_percent' => 'decimal:2',
            'travel_manfee_percent' => 'decimal:2',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'transport_service_fee_percent' => 0,
            'transport_manfee_percent' => 5.00,
            'travel_manfee_percent' => 6.00,
            'manfee_rounding_mode' => 'nearest',
        ]);
    }

    public function roundManfee(float $amount): float
    {
        return match ($this->manfee_rounding_mode ?: 'nearest') {
            'up' => ceil($amount),
            'down' => floor($amount),
            'none' => round($amount, 2),
            default => round($amount, 0),
        };
    }
}

