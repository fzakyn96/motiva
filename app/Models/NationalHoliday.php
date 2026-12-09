<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class NationalHoliday extends Model
{
    use UsesUuid;

    protected $fillable = [
        'holiday_date',
        'name',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public static function findActiveHoliday(Carbon|string $date): ?self
    {
        $dateString = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return static::where('holiday_date', $dateString)
            ->where('is_active', true)
            ->first();
    }

    public static function isHoliday(Carbon|string $date): bool
    {
        return static::findActiveHoliday($date) !== null;
    }
}
