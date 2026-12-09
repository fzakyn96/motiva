<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\SppdCost;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveCostSummaryWidget extends ChartWidget
{
    use AppliesDashboardFilters;

    protected static ?string $heading = 'Realisasi Biaya SPPD';
    protected static ?string $description = 'Total realisasi Biaya SPPD disetujui sesuai periode';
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

        $sppdCostQuery = SppdCost::whereHas('sppd', function (Builder $q) use ($isAllAccess, $workAreaId, $employee) {
            $q->where('status', 'approved');
            if ($workAreaId) {
                $q->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
            } elseif (! $isAllAccess && $employee) {
                $q->whereHas('employee', fn (Builder $eq) => $eq->where('department_id', $employee->department_id)
                    ->orWhere('manager_id', $employee->id)
                    ->orWhere('id', $employee->id));
            }
        });
        $this->applyPeriodFilter($sppdCostQuery, 'created_at', $scope);

        $series = $this->buildPeriodSeries(
            $scope,
            $sppdCostQuery->get(['created_at', 'total_cost']),
            fn (SppdCost $cost) => $cost->created_at,
            fn (SppdCost $cost): float => (float) $cost->total_cost
        );

        return [
            'datasets' => [
                [
                    'label' => 'Realisasi Biaya SPPD (Rp)',
                    'data' => $series['values'],
                    'backgroundColor' => '#f59e0b',
                    'borderColor' => '#d97706',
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
