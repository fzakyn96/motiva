<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class OvertimeSetting extends Model
{
    use UsesUuid;

    protected $fillable = [
        'allowed_creator_roles',
        'fs_number',
        'revision_number',
        'max_daily_hours_weekday',
        'max_weekly_hours',
        'compliance_mode',
        'compliance_notes',
        'monthly_divisor_hours',
        'tariff_base_percentage',
        'weekday_first_hour_multiplier',
        'weekday_next_hour_multiplier',
        'holiday_tier1_max_hours',
        'holiday_tier1_multiplier',
        'holiday_tier2_multiplier',
        'holiday_tier3_multiplier',
        'rounding_mode',
    ];

    protected function casts(): array
    {
        return [
            'allowed_creator_roles' => 'array',
            'max_daily_hours_weekday' => 'float',
            'max_weekly_hours' => 'float',
            'monthly_divisor_hours' => 'float',
            'tariff_base_percentage' => 'float',
            'weekday_first_hour_multiplier' => 'float',
            'weekday_next_hour_multiplier' => 'float',
            'holiday_tier1_max_hours' => 'float',
            'holiday_tier1_multiplier' => 'float',
            'holiday_tier2_multiplier' => 'float',
            'holiday_tier3_multiplier' => 'float',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'allowed_creator_roles' => ['HR', 'Manager', 'Supervisor'],
            'fs_number' => '05',
            'revision_number' => '01',
            'max_daily_hours_weekday' => 4.00,
            'max_weekly_hours' => 18.00,
            'compliance_mode' => 'warning',
            'monthly_divisor_hours' => 173.00,
            'tariff_base_percentage' => 75.00,
            'weekday_first_hour_multiplier' => 1.50,
            'weekday_next_hour_multiplier' => 2.00,
            'holiday_tier1_max_hours' => 8.00,
            'holiday_tier1_multiplier' => 2.00,
            'holiday_tier2_multiplier' => 3.00,
            'holiday_tier3_multiplier' => 4.00,
            'rounding_mode' => 'nearest',
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function getAllowedRoles(): array
    {
        $roles = $this->allowed_creator_roles;
        if (! is_array($roles) || empty($roles)) {
            return ['HR', 'Manager', 'Supervisor'];
        }

        return array_values(array_intersect($roles, ['HR', 'Manager', 'Supervisor']));
    }

    public function canUserCreate(User $user): bool
    {
        if ($user->hasAnyRole(['Superadmin', 'Admin'])) {
            return true;
        }

        $allowed = $this->getAllowedRoles();

        return ! empty($allowed) && $user->hasAnyRole($allowed);
    }
}
