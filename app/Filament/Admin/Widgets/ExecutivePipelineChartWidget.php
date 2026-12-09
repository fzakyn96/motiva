<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\Memo;
use App\Models\OvertimeOrder;
use App\Models\Sppd;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutivePipelineChartWidget extends ChartWidget
{
    use AppliesDashboardFilters;

    protected static ?string $heading = 'Pipeline Penyelesaian Perjalanan Dinas & Lembur';
    protected static ?string $description = 'Distribusi progres dokumen Memo, SPPD, Biaya SPPD, SPKL Perintah (Bag. A), dan SPKL Selesai (Bag. B)';
    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = [
        'default' => 'full',
        'md' => 1,
    ];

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

        // 1. Memo Query
        $memoQuery = Memo::query();
        if ($workAreaId) {
            $memoQuery->whereHas('creator', fn (Builder $cq) => $cq->where('work_area_id', $workAreaId));
        } elseif (! $isAllAccess && $employee) {
            $memoQuery->where(function (Builder $q) use ($employee) {
                $q->where('department_id', $employee->department_id)
                    ->orWhere('creator_employee_id', $employee->id)
                    ->orWhereHas('creator', fn (Builder $cq) => $cq->where('manager_id', $employee->id));
            });
        }
        $this->applyPeriodFilter($memoQuery, 'created_at', $scope);

        $memoApproved = (clone $memoQuery)->where('status', 'approved')->count();
        $memoPending = (clone $memoQuery)->where('status', 'pending')->count();
        $memoOther = (clone $memoQuery)->whereIn('status', ['draft', 'rejected'])->count();

        // 2. SPPD Query
        $sppdQuery = Sppd::query();
        $user = $scope['user'] ?? (\Filament\Facades\Filament::auth()->user() ?? auth()->user());
        if (\App\Filament\Admin\Resources\SppdApprovalResource::isSupervisorOnly($user) && $employee) {
            $sppdQuery->whereHas('employee', fn (Builder $eq) => \App\Filament\Admin\Resources\SppdApprovalResource::applySupervisorEmployeeFilter($eq, $employee));
        } elseif ($workAreaId) {
            $sppdQuery->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
        } elseif (! $isAllAccess && $employee) {
            $sppdQuery->whereHas('employee', function (Builder $q) use ($employee) {
                $q->where('department_id', $employee->department_id)
                    ->orWhere('manager_id', $employee->id)
                    ->orWhere('id', $employee->id);
            });
        }
        $this->applyPeriodFilter($sppdQuery, 'created_at', $scope);

        $sppdApproved = (clone $sppdQuery)->where('status', 'approved')->count();
        $sppdPending = (clone $sppdQuery)->where('status', 'pending')->count();
        $sppdOther = (clone $sppdQuery)->whereIn('status', ['draft', 'rejected'])->count();

        // 3. Biaya SPPD
        $costCalculated = (clone $sppdQuery)->where('status', 'approved')->has('cost')->count();
        $costUncalculated = (clone $sppdQuery)->where('status', 'approved')->doesntHave('cost')->count();

        // 4. SPKL Lembur (Bagian A & Bagian B)
        $otQuery = OvertimeOrder::query();
        if ($workAreaId) {
            $otQuery->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
        } elseif (! $isAllAccess && $employee) {
            $otQuery->whereHas('employee', function (Builder $q) use ($employee) {
                $q->where('department_id', $employee->department_id)
                    ->orWhere('manager_id', $employee->id)
                    ->orWhere('id', $employee->id);
            });
        }
        $this->applyPeriodFilter($otQuery, 'overtime_date', $scope);

        $otCmdApproved = (clone $otQuery)->where('command_status', 'approved')->count();
        $otCmdPending = (clone $otQuery)->where('command_status', 'pending')->count();
        $otCmdRejected = (clone $otQuery)->where('command_status', 'rejected')->count();

        $otRptApproved = (clone $otQuery)->where('report_status', 'approved')->count();
        $otRptPending = (clone $otQuery)->whereIn('status', ['command_approved', 'report_pending'])->count();
        $otRptRejected = (clone $otQuery)->where('report_status', 'rejected')->count();

        return [
            'datasets' => [
                [
                    'label' => 'Disetujui / Terhitung',
                    'data' => [$memoApproved, $sppdApproved, $costCalculated, $otCmdApproved, $otRptApproved],
                    'backgroundColor' => '#10b981',
                    'borderColor' => '#059669',
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                ],
                [
                    'label' => 'Menunggu Proses / Hitung',
                    'data' => [$memoPending, $sppdPending, $costUncalculated, $otCmdPending, $otRptPending],
                    'backgroundColor' => '#f59e0b',
                    'borderColor' => '#d97706',
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                ],
                [
                    'label' => 'Draf / Ditolak',
                    'data' => [$memoOther, $sppdOther, 0, $otCmdRejected, $otRptRejected],
                    'backgroundColor' => '#94a3b8',
                    'borderColor' => '#64748b',
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                ],
            ],
            'labels' => ['Memo Dinas', 'SPPD', 'Biaya SPPD', 'SPKL Perintah', 'SPKL Selesai'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
