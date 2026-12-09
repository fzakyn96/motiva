<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\SppdApprovalResource;
use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\Employee;
use App\Models\OfficialTravelRecap;
use App\Models\OvertimeOrder;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\TransportAccommodationRecap;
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
        $user = $scope['user'] ?? (\Filament\Facades\Filament::auth()->user() ?? auth()->user());
        $isSupervisorOnly = SppdApprovalResource::isSupervisorOnly($user);

        if ($isAllAccess && ! $workAreaId) {
            $areas = WorkArea::orderBy('name')->get();
            $rows = [];
            $totals = [
                'sppd_approved' => 0,
                'sppd_total' => 0,
                'sppd_cost' => 0.0,
                'travel_recap_count' => 0,
                'travel_recap_total' => 0.0,
                'transport_recap_count' => 0,
                'transport_recap_total' => 0.0,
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

                $travelQ = OfficialTravelRecap::query();
                $this->applyRecapWorkAreaFilter($travelQ, $area->id, hasJsonSppdIds: false);
                $this->applyPeriodFilter($travelQ, 'created_at', $scope);
                $travelCount = (clone $travelQ)->count();
                $travelTotal = (float) (clone $travelQ)->sum('grand_total');

                $transportQ = TransportAccommodationRecap::query();
                $this->applyRecapWorkAreaFilter($transportQ, $area->id, hasJsonSppdIds: true);
                $this->applyPeriodFilter($transportQ, 'created_at', $scope);
                $transportCount = (clone $transportQ)->count();
                $transportTotal = (float) (clone $transportQ)->sum('grand_total');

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
                    'travel_recap_count' => $travelCount,
                    'travel_recap_total' => $travelTotal,
                    'transport_recap_count' => $transportCount,
                    'transport_recap_total' => $transportTotal,
                    'ot_approved' => $otApproved,
                    'ot_total' => $otTotal,
                    'ot_hours' => $otHours,
                    'ot_pay' => $otPay,
                ];

                $totals['sppd_approved'] += $sppdApproved;
                $totals['sppd_total'] += $sppdTotal;
                $totals['sppd_cost'] += $sppdCost;
                $totals['travel_recap_count'] += $travelCount;
                $totals['travel_recap_total'] += $travelTotal;
                $totals['transport_recap_count'] += $transportCount;
                $totals['transport_recap_total'] += $transportTotal;
                $totals['ot_approved'] += $otApproved;
                $totals['ot_total'] += $otTotal;
                $totals['ot_hours'] += $otHours;
                $totals['ot_pay'] += $otPay;
            }

            return [
                'mode' => 'by_area',
                'isSupervisorOnly' => false,
                'periodLabel' => $scope['periodLabel'],
                'areaLabel' => 'Semua Area Kerja',
                'rows' => $rows,
                'totals' => $totals,
            ];
        }

        // Mode SPV / Manajer Area / Area Terpilih: Ringkasan per Pegawai
        $empQuery = Employee::with(['position', 'workArea'])->orderBy('name');
        if ($isSupervisorOnly && $scope['employee']) {
            SppdApprovalResource::applySupervisorEmployeeFilter($empQuery, $scope['employee']);
        } elseif ($workAreaId) {
            $empQuery->where('work_area_id', $workAreaId);
        } elseif ($scope['employee']?->department_id) {
            $empQuery->where('department_id', $scope['employee']->department_id);
        }

        $employees = $empQuery->get();
        $tripRows = [];
        $overtimeRows = [];
        $totals = [
            'sppd_approved' => 0,
            'sppd_total' => 0,
            'sppd_cost' => 0.0,
            'travel_recap_count' => 0,
            'travel_recap_total' => 0.0,
            'transport_recap_count' => 0,
            'transport_recap_total' => 0.0,
            'ot_approved' => 0,
            'ot_total' => 0,
            'ot_hours' => 0.0,
            'ot_pay' => 0.0,
        ];

        if (! $isSupervisorOnly) {
            $travelQ = OfficialTravelRecap::query();
            $transportQ = TransportAccommodationRecap::query();
            if ($workAreaId) {
                $this->applyRecapWorkAreaFilter($travelQ, $workAreaId, hasJsonSppdIds: false);
                $this->applyRecapWorkAreaFilter($transportQ, $workAreaId, hasJsonSppdIds: true);
            } elseif ($scope['employee']?->department_id) {
                $travelQ->where('department_id', $scope['employee']->department_id);
                $transportQ->where('department_id', $scope['employee']->department_id);
            }
            $this->applyPeriodFilter($travelQ, 'created_at', $scope);
            $this->applyPeriodFilter($transportQ, 'created_at', $scope);

            $totals['travel_recap_count'] = (clone $travelQ)->count();
            $totals['travel_recap_total'] = (float) (clone $travelQ)->sum('grand_total');
            $totals['transport_recap_count'] = (clone $transportQ)->count();
            $totals['transport_recap_total'] = (float) (clone $transportQ)->sum('grand_total');
        }

        foreach ($employees as $emp) {
            $sppdQ = Sppd::where('employee_id', $emp->id);
            $this->applyPeriodFilter($sppdQ, 'created_at', $scope);
            $sppdTotal = (clone $sppdQ)->count();
            $sppdApproved = (clone $sppdQ)->where('status', 'approved')->count();

            $costQ = SppdCost::whereHas('sppd', fn (Builder $q) => $q->where('employee_id', $emp->id)->where('status', 'approved'));
            $this->applyPeriodFilter($costQ, 'created_at', $scope);
            $sppdCost = (float) $costQ->sum('total_cost');

            if ($sppdTotal > 0) {
                $tripRows[] = [
                    'nip' => $emp->identity_number,
                    'name' => $emp->name,
                    'position' => $emp->position?->name ?? '-',
                    'sppd_approved' => $sppdApproved,
                    'sppd_total' => $sppdTotal,
                    'sppd_cost' => $sppdCost,
                ];

                $totals['sppd_approved'] += $sppdApproved;
                $totals['sppd_total'] += $sppdTotal;
                $totals['sppd_cost'] += $sppdCost;
            }

            $otQ = OvertimeOrder::where('employee_id', $emp->id);
            $this->applyPeriodFilter($otQ, 'overtime_date', $scope);
            $otTotal = (clone $otQ)->count();
            $otApprovedQ = (clone $otQ)->where('status', 'approved');
            $otApproved = (clone $otApprovedQ)->count();
            $otHours = (float) (clone $otApprovedQ)->sum('actual_hours');
            $otPay = round((float) (clone $otApprovedQ)->sum('overtime_pay'), 0);

            if ($otTotal > 0) {
                $overtimeRows[] = [
                    'nip' => $emp->identity_number,
                    'name' => $emp->name,
                    'position' => $emp->position?->name ?? '-',
                    'ot_approved' => $otApproved,
                    'ot_total' => $otTotal,
                    'ot_hours' => $otHours,
                    'ot_pay' => $otPay,
                ];

                $totals['ot_approved'] += $otApproved;
                $totals['ot_total'] += $otTotal;
                $totals['ot_hours'] += $otHours;
                $totals['ot_pay'] += $otPay;
            }
        }

        return [
            'mode' => 'by_employee',
            'isSupervisorOnly' => $isSupervisorOnly,
            'periodLabel' => $scope['periodLabel'],
            'areaLabel' => $scope['workAreaName'] ? "Area {$scope['workAreaName']}" : 'Unit Kerja',
            'tripRows' => $tripRows,
            'overtimeRows' => $overtimeRows,
            'totals' => $totals,
        ];
    }

    protected function applyRecapWorkAreaFilter(Builder $query, string $workAreaId, bool $hasJsonSppdIds = false): void
    {
        $areaSppdIds = Sppd::whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId))
            ->pluck('id')
            ->all();

        $query->where(function (Builder $q) use ($workAreaId, $areaSppdIds, $hasJsonSppdIds): void {
            $q->whereHas('creator.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId))
                ->orWhereHas('items.sppd.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId))
                ->orWhereHas('businessTrip.sppds.employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));

            if ($hasJsonSppdIds && ! empty($areaSppdIds)) {
                $q->orWhereHas('items', function (Builder $iq) use ($areaSppdIds): void {
                    $iq->where(function (Builder $jq) use ($areaSppdIds): void {
                        foreach ($areaSppdIds as $sid) {
                            $jq->orWhereJsonContains('sppd_ids', (int) $sid)
                                ->orWhereJsonContains('sppd_ids', (string) $sid);
                        }
                    });
                });
            }
        });
    }
}
