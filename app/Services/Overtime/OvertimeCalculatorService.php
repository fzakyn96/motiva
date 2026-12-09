<?php

namespace App\Services\Overtime;

use App\Models\Employee;
use App\Models\NationalHoliday;
use App\Models\OvertimeOrder;
use App\Models\OvertimeSetting;
use Carbon\Carbon;

class OvertimeCalculatorService
{
    public function resolveDayType(
        Carbon|string $date,
        string $workMode = 'non_shift',
        bool $isShiftDayOff = false
    ): string {
        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);

        if (NationalHoliday::isHoliday($carbon)) {
            return 'L';
        }

        if ($isShiftDayOff) {
            return 'L';
        }

        if ($workMode === 'shift') {
            return 'N';
        }

        return $carbon->isWeekend() ? 'L' : 'N';
    }

    /**
     * Rumus perusahaan sesuai Pengaturan Lembur (default PP 35/2021):
     * MAX((tariff_base_percentage% * (UD + TP)) / divisor, UD / divisor)
     */
    public function calculateHourlyTariff(float $baseSalary, float $positionAllowance): float
    {
        $setting = OvertimeSetting::current();
        $divisor = max(1.0, (float) ($setting->monthly_divisor_hours ?: 173.0));
        $basePct = max(0.0, (float) ($setting->tariff_base_percentage ?: 75.0)) / 100.0;

        $tariffOne = $basePct * ($baseSalary + $positionAllowance) / $divisor;
        $tariffTwo = $baseSalary / $divisor;

        return max($tariffOne, $tariffTwo);
    }

    public function calculateDurationHours(string $startTime, string $endTime): float
    {
        $start = Carbon::parse('2000-01-01 ' . $startTime);
        $end = Carbon::parse('2000-01-01 ' . $endTime);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return round($start->diffInMinutes($end) / 60, 2);
    }

    /**
     * Koefisien lembur dinamis berdasarkan Pengaturan Lembur (default 5 hari kerja PP 35/2021):
     * - N (Hari Kerja): jam 1 = 1.5x, jam 2+ = 2x
     * - L (Hari Libur/Akhir Pekan): jam 1..8 = 2x, jam 9 = 3x, jam 10+ = 4x
     */
    public function calculateMultiplier(float $hours, string $dayType): float
    {
        if ($hours <= 0) {
            return 0.0;
        }

        $setting = OvertimeSetting::current();

        if ($dayType === 'L') {
            $tier1Max = max(1.0, (float) ($setting->holiday_tier1_max_hours ?: 8.0));
            $tier1Mult = (float) ($setting->holiday_tier1_multiplier ?: 2.0);
            $tier2Mult = (float) ($setting->holiday_tier2_multiplier ?: 3.0);
            $tier3Mult = (float) ($setting->holiday_tier3_multiplier ?: 4.0);

            $tier1 = min($hours, $tier1Max) * $tier1Mult;
            $tier2 = min(max(0.0, $hours - $tier1Max), 1.0) * $tier2Mult;
            $tier3 = max(0.0, $hours - ($tier1Max + 1.0)) * $tier3Mult;

            return round($tier1 + $tier2 + $tier3, 2);
        }

        $firstMult = (float) ($setting->weekday_first_hour_multiplier ?: 1.5);
        $nextMult = (float) ($setting->weekday_next_hour_multiplier ?: 2.0);

        $firstHour = min($hours, 1.0) * $firstMult;
        $remaining = max(0.0, $hours - 1.0) * $nextMult;

        return round($firstHour + $remaining, 2);
    }

    public function roundAmount(float $amount): float
    {
        $mode = OvertimeSetting::current()->rounding_mode ?: 'nearest';

        return match ($mode) {
            'up' => ceil($amount),
            'down' => floor($amount),
            'none' => round($amount, 2),
            default => round($amount, 0),
        };
    }

    /**
     * @return array{
     *     day_type: string,
     *     actual_hours: float,
     *     hourly_tariff: float,
     *     multiplier: float,
     *     overtime_pay: float
     * }
     */
    public function calculateOrder(OvertimeOrder $order, ?Employee $employee = null): array
    {
        $emp = $employee ?? $order->employee;
        $workMode = $order->work_mode ?: ($emp?->overtime_work_mode ?: 'non_shift');
        $dayType = in_array($order->day_type, ['N', 'L'], true)
            ? $order->day_type
            : $this->resolveDayType(
                $order->overtime_date,
                $workMode,
                (bool) $order->is_shift_day_off
            );

        $hours = 0.0;
        if ($order->start_time && $order->end_time) {
            $hours = $this->calculateDurationHours($order->start_time, $order->end_time);
        } elseif ($order->actual_hours !== null) {
            $hours = (float) $order->actual_hours;
        } elseif ($order->planned_hours !== null) {
            $hours = (float) $order->planned_hours;
        }

        $ud = (float) ($emp?->base_salary ?? 0);
        $tp = (float) ($emp?->position_allowance ?? 0);
        $tariff = $this->calculateHourlyTariff($ud, $tp);
        $multiplier = $this->calculateMultiplier($hours, $dayType);
        $pay = round($tariff * $multiplier, 2);

        return [
            'day_type' => $dayType,
            'actual_hours' => $hours,
            'hourly_tariff' => round($tariff, 4),
            'multiplier' => $multiplier,
            'overtime_pay' => $pay,
        ];
    }
}
