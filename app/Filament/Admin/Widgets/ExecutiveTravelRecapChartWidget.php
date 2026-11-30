<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\OfficialTravelRecap;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveTravelRecapChartWidget extends ChartWidget
{
    use AppliesDashboardFilters;

    protected static ?string $heading = 'Rekap Perjalanan Dinas';
    protected static ?string $description = 'Total nilai Rekap Perjalanan Dinas sesuai periode';
    protected static ?int $sort = 3;

    protected int | string | array $columnSpan = 1;

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    protected function getData(): array
    {
        $scope = $this->resolveDashboardScope();
        $employee = $scope['employee'];
        $workAreaId = $scope['workAreaId'];
        $isAllAccess = $scope['isAllAccess'];

        $travelQuery = OfficialTravelRecap::query();
        if ($workAreaId) {
            $travelQuery->where(function (Builder $q) use ($workAreaId) {
                $q->whereHas('businessTrip.sppds.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId))
                    ->orWhereHas('items.sppd.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
            });
        } elseif (! $isAllAccess && $employee?->department_id) {
            $travelQuery->where('department_id', $employee->department_id);
        }
        $this->applyPeriodFilter($travelQuery, 'created_at', $scope);

        $series = $this->buildPeriodSeries(
            $scope,
            $travelQuery->get(['created_at', 'grand_total']),
            fn (OfficialTravelRecap $recap) => $recap->created_at,
            fn (OfficialTravelRecap $recap): float => (float) $recap->grand_total
        );

        return [
            'datasets' => [
                [
                    'label' => 'Rekap Perjalanan Dinas (Rp)',
                    'data' => $series['values'],
                    'backgroundColor' => '#10b981',
                    'borderColor' => '#059669',
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
