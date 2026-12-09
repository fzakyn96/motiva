<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\TransportAccommodationRecap;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveTransportRecapChartWidget extends ChartWidget
{
    use AppliesDashboardFilters;

    protected static ?string $heading = 'Rekap Tiket & Akomodasi';
    protected static ?string $description = 'Total nilai Rekap Tiket & Akomodasi sesuai periode';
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

        $transportQuery = TransportAccommodationRecap::query();
        if ($workAreaId) {
            $transportQuery->where(function (Builder $q) use ($workAreaId) {
                $q->whereHas('businessTrip.sppds.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId))
                    ->orWhereHas('items.sppd.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
            });
        } elseif (! $isAllAccess && $employee?->department_id) {
            $transportQuery->where('department_id', $employee->department_id);
        }
        $this->applyPeriodFilter($transportQuery, 'created_at', $scope);

        $series = $this->buildPeriodSeries(
            $scope,
            $transportQuery->get(['created_at', 'grand_total']),
            fn (TransportAccommodationRecap $recap) => $recap->created_at,
            fn (TransportAccommodationRecap $recap): float => (float) $recap->grand_total
        );

        return [
            'datasets' => [
                [
                    'label' => 'Rekap Tiket & Akomodasi (Rp)',
                    'data' => $series['values'],
                    'backgroundColor' => '#3b82f6',
                    'borderColor' => '#2563eb',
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
