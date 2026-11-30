<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\Employee;
use App\Models\OvertimeOrder;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\WorkArea;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class WorkAreaSummaryWidget extends Widget
{
    use AppliesDashboardFilters;

    protected static string $view = 'filament.widgets.work-area-summary';

    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSummaryData(): array
    {
        $scope = $this->resolveDashboardScope();
        $isAllAccess = $scope['isAllAccess'];
        $workAreaId = $scope['workAreaId'];

        if ($isAllAccess && ! $workAreaId) {
            // Mode Division Head / Pusat: Ringkasan per Area Kerja (PKJ)
            $areas = WorkArea::orderBy('name')->get();
            $rows = [];
            $totals = [
                'sppd_approved' => 0,
                'sppd_total' => 0,
                'sppd_cost' => 0.0,
                'ot_approved' => 0,
                'ot_total' => 0,
                'ot_hours' => 0.0,
                'ot_pay' => 0.0,
            ];

            foreach ($areas as $area) {
                $sppdQ = Sppd::whereHas('employee', fn (Builder $q) => $q->where('work_area_id', $area->id));
                $this->applyPeriodFilter($sppdQ, 'created_at', $scope);
                $sppdTotal = (clone $sppdQ)->count();
                $sppdApproved = (clone $sppdQ)->where('status', 'approved')->count();

                $costQ = SppdCost::whereHas('sppd', function (Builder $q) use ($area) {
                    $q->where('status', 'approved')
                        ->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $area->id));
                });
                $this->applyPeriodFilter($costQ, 'created_at', $scope);
                $sppdCost = (float) $costQ->sum('total_cost');

                $otQ = OvertimeOrder::whereHas('employee', fn (Builder $q) => $q->where('work_area_id', $area->id));
                $this->applyPeriodFilter($otQ, 'overtime_date', $scope);
                $otTotal = (clone $otQ)->count();
                $otApprovedQ = (clone $otQ)->where('status', 'approved');
                $otApproved = (clone $otApprovedQ)->count();
                $otHours = (float) (clone $otApprovedQ)->sum('actual_hours');
                $otPay = round((float) (clone $otApprovedQ)->sum('overtime_pay'), 0);

                $rows[] = [
                    'code' => $area->code,
                    'name' => $area->name,
                    'sppd_approved' => $sppdApproved,
                    'sppd_total' => $sppdTotal,
                    'sppd_cost' => $sppdCost,
                    'ot_approved' => $otApproved,
                    'ot_total' => $otTotal,
                    'ot_hours' => $otHours,
                    'ot_pay' => $otPay,
                    'combined' => $sppdCost + $otPay,
                ];

                $totals['sppd_approved'] += $sppdApproved;
                $totals['sppd_total'] += $sppdTotal;
                $totals['sppd_cost'] += $sppdCost;
                $totals['ot_approved'] += $otApproved;
                $totals['ot_total'] += $otTotal;
                $totals['ot_hours'] += $otHours;
                $totals['ot_pay'] += $otPay;
            }

            return [
                'mode' => 'by_area',
                'periodLabel' => $scope['periodLabel'],
                'areaLabel' => 'Semua Area Kerja',
                'rows' => $rows,
                'totals' => $totals,
            ];
        }

        // Mode SPV / Manajer Area / Area Terpilih: Ringkasan per Pegawai di Area Kerja
        $empQuery = Employee::with(['position', 'workArea'])->orderBy('name');
        if ($workAreaId) {
            $empQuery->where('work_area_id', $workAreaId);
        } elseif ($scope['employee']?->department_id) {
            $empQuery->where('department_id', $scope['employee']->department_id);
        }

        $employees = $empQuery->get();
        $rows = [];
        $totals = [
            'sppd_approved' => 0,
            'sppd_total' => 0,
            'sppd_cost' => 0.0,
            'ot_approved' => 0,
            'ot_hours' => 0.0,
            'ot_pay' => 0.0,
        ];

        foreach ($employees as $emp) {
            $sppdQ = Sppd::where('employee_id', $emp->id);
            $this->applyPeriodFilter($sppdQ, 'created_at', $scope);
            $sppdTotal = (clone $sppdQ)->count();
            $sppdApproved = (clone $sppdQ)->where('status', 'approved')->count();

            $costQ = SppdCost::whereHas('sppd', fn (Builder $q) => $q->where('employee_id', $emp->id)->where('status', 'approved'));
            $this->applyPeriodFilter($costQ, 'created_at', $scope);
            $sppdCost = (float) $costQ->sum('total_cost');

            $otQ = OvertimeOrder::where('employee_id', $emp->id);
            $this->applyPeriodFilter($otQ, 'overtime_date', $scope);
            $otApprovedQ = (clone $otQ)->where('status', 'approved');
            $otApproved = (clone $otApprovedQ)->count();
            $otHours = (float) (clone $otApprovedQ)->sum('actual_hours');
            $otPay = round((float) (clone $otApprovedQ)->sum('overtime_pay'), 0);

            if ($sppdTotal === 0 && $otApproved === 0 && (clone $otQ)->count() === 0) {
                continue;
            }

            $rows[] = [
                'nip' => $emp->identity_number,
                'name' => $emp->name,
                'position' => $emp->position?->name ?? '-',
                'sppd_approved' => $sppdApproved,
                'sppd_total' => $sppdTotal,
                'sppd_cost' => $sppdCost,
                'ot_approved' => $otApproved,
                'ot_hours' => $otHours,
                'ot_pay' => $otPay,
                'combined' => $sppdCost + $otPay,
            ];

            $totals['sppd_approved'] += $sppdApproved;
            $totals['sppd_total'] += $sppdTotal;
            $totals['sppd_cost'] += $sppdCost;
            $totals['ot_approved'] += $otApproved;
            $totals['ot_hours'] += $otHours;
            $totals['ot_pay'] += $otPay;
        }

        return [
            'mode' => 'by_employee',
            'periodLabel' => $scope['periodLabel'],
            'areaLabel' => $scope['workAreaName'] ? "Area {$scope['workAreaName']}" : 'Unit Kerja',
            'rows' => $rows,
            'totals' => $totals,
        ];
    }
}
