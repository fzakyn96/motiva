<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\MemoApprovalResource;
use App\Filament\Admin\Resources\OfficialTravelApprovalResource;
use App\Filament\Admin\Resources\OfficialTravelRecapResource;
use App\Filament\Admin\Resources\OvertimeApprovalResource;
use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Filament\Admin\Resources\OvertimeRecapResource;
use App\Filament\Admin\Resources\SppdApprovalResource;
use App\Filament\Admin\Resources\SppdCostApprovalResource;
use App\Filament\Admin\Resources\SppdCostResource;
use App\Filament\Admin\Resources\SppdResource;
use App\Filament\Admin\Resources\TransportAccommodationApprovalResource;
use App\Filament\Admin\Resources\TransportAccommodationRecapResource;
use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\ApprovalRequest;
use App\Models\Memo;
use App\Models\OfficialTravelRecap;
use App\Models\OvertimeOrder;
use App\Models\OvertimeRecap;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\TransportAccommodationRecap;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveOverviewWidget extends Widget
{
    use AppliesDashboardFilters;

    protected static string $view = 'filament.widgets.executive-overview-widget';

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) return false;
        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    public function getCards(): array
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;
        $isBusinessDivisionHead = (bool) $employee?->isBusinessDivisionHead();
        $isAllAccess = ! $user || $user->hasRole(['Superadmin', 'Admin', 'Division Head']) || $isBusinessDivisionHead || ($user->hasRole('HR') && ! $employee?->work_area_id);
        $isHrOrAdmin = $user && $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
        $isHrOnly = $user && $user->hasRole('HR') && ! $user->hasAnyRole(['Superadmin', 'Admin']);
        $isDivisionHeadOnly = (($user?->hasRole('Division Head') ?? false) || $isBusinessDivisionHead) && ! $user?->hasAnyRole(['Superadmin', 'Admin', 'HR']);
        $isSupervisorOnly = $user?->hasRole('Supervisor') && ! $user->hasAnyRole(['Manager', 'Division Head', 'Superadmin', 'Admin', 'HR']);
        $isManager = $user?->hasRole('Manager') ?? false;
        $isManagerOnly = $isManager && ! $user?->hasAnyRole(['Superadmin', 'Admin', 'HR']);

        // 1. Pending Approvals
        $pendingMemo = ApprovalRequest::where('document_type', Memo::class)->where('status', 'pending');
        $pendingSppd = SppdApprovalResource::applyActionablePendingScope(
            ApprovalRequest::where('document_type', Sppd::class),
            $user
        );
        $pendingSppdCost = ApprovalRequest::where('document_type', SppdCost::class)->where('status', 'pending');
        $pendingTransport = ApprovalRequest::where('document_type', TransportAccommodationRecap::class)->where('status', 'pending');
        $pendingTravel = ApprovalRequest::where('document_type', OfficialTravelRecap::class)->where('status', 'pending');

        if (! $isAllAccess && $employee) {
            if ($employee->work_area_id) {
                $pendingMemo->where(function (Builder $q) use ($employee) {
                    $q->whereHas('requester', fn (Builder $rq) => $rq->where('work_area_id', $employee->work_area_id))
                        ->orWhereHasMorph('document', [Memo::class], fn (Builder $mq) => $mq->whereHas('creator', fn (Builder $cq) => $cq->where('work_area_id', $employee->work_area_id)));
                });

                if ($isSupervisorOnly) {
                    SppdApprovalResource::applySupervisorSubordinateScope($pendingSppd, $employee);
                } else {
                    $pendingSppd->whereHasMorph('document', [Sppd::class], function (Builder $q) use ($employee) {
                        $q->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $employee->work_area_id));
                    });
                }

                $pendingSppdCost->whereHasMorph('document', [SppdCost::class], function (Builder $q) use ($employee) {
                    $q->whereHas('sppd.employee', fn (Builder $eq) => $eq->where('work_area_id', $employee->work_area_id));
                });

                if (! $isManager) {
                    $pendingTransport->where(function (Builder $q) use ($employee) {
                        $q->whereHas('requester', fn (Builder $rq) => $rq->where('work_area_id', $employee->work_area_id))
                            ->orWhereHasMorph('document', [TransportAccommodationRecap::class], fn (Builder $dq) => $dq->whereHas('businessTrip.sppds.employee', fn (Builder $eq) => $eq->where('work_area_id', $employee->work_area_id)));
                    });

                    $pendingTravel->where(function (Builder $q) use ($employee) {
                        $q->whereHas('requester', fn (Builder $rq) => $rq->where('work_area_id', $employee->work_area_id))
                            ->orWhereHasMorph('document', [OfficialTravelRecap::class], fn (Builder $dq) => $dq->whereHas('businessTrip.sppds.employee', fn (Builder $eq) => $eq->where('work_area_id', $employee->work_area_id)));
                    });
                }
            } else {
                $filterByEmp = function (Builder $query, string $docClass) use ($employee) {
                    $query->whereHasMorph('document', [$docClass], function (Builder $q) use ($employee) {
                        $q->whereHas('employee', function (Builder $eq) use ($employee) {
                            $eq->where('department_id', $employee->department_id)
                                ->orWhere('manager_id', $employee->id)
                                ->orWhere('id', $employee->id);
                        });
                    });
                };

                $filterMemoByEmp = function (Builder $query) use ($employee) {
                    $query->whereHasMorph('document', [Memo::class], function (Builder $q) use ($employee) {
                        $q->where('department_id', $employee->department_id)
                            ->orWhere('creator_employee_id', $employee->id)
                            ->orWhereHas('creator', function (Builder $cq) use ($employee) {
                                $cq->where('manager_id', $employee->id);
                            });
                    });
                };

                $filterMemoByEmp($pendingMemo);
                if ($isSupervisorOnly) {
                    SppdApprovalResource::applySupervisorSubordinateScope($pendingSppd, $employee);
                } else {
                    $filterByEmp($pendingSppd, Sppd::class);
                }

                $pendingSppdCost->whereHasMorph('document', [SppdCost::class], function (Builder $q) use ($employee) {
                    $q->whereHas('sppd.employee', function (Builder $eq) use ($employee) {
                        $eq->where('department_id', $employee->department_id)
                            ->orWhere('manager_id', $employee->id)
                            ->orWhere('id', $employee->id);
                    });
                });

                if ($employee->department_id) {
                    $pendingTransport->whereHasMorph('document', [TransportAccommodationRecap::class], fn (Builder $q) => $q->where('department_id', $employee->department_id));
                    $pendingTravel->whereHasMorph('document', [OfficialTravelRecap::class], fn (Builder $q) => $q->where('department_id', $employee->department_id));
                }
            }
        }

        $cntPendingMemo = $pendingMemo->count();
        $cntPendingSppd = $pendingSppd->count();
        $cntPendingSppdCost = $pendingSppdCost->count();
        $cntPendingTransport = \App\Filament\Admin\Support\RecapTableSupport::countActionablePending($pendingTransport, $user);
        $cntPendingTravel = \App\Filament\Admin\Support\RecapTableSupport::countActionablePending($pendingTravel, $user);
        $cntPendingOvertime = OvertimeApprovalResource::canViewAny()
            ? OvertimeApprovalResource::getEloquentQuery()->where('status', 'pending')->count()
            : 0;
        $cntPendingOvertimeRecap = \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny()
            ? \App\Filament\Admin\Support\RecapTableSupport::countActionablePending(
                \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getEloquentQuery(),
                $user
            )
            : 0;
        $cntPendingRecap = $cntPendingTransport + $cntPendingTravel + $cntPendingOvertimeRecap;

        $totalPending = match (true) {
            $isSupervisorOnly => $cntPendingSppd,
            $isDivisionHeadOnly => $cntPendingRecap,
            default => $cntPendingMemo + $cntPendingSppd + $cntPendingSppdCost + $cntPendingRecap + $cntPendingOvertime,
        };

        $scope = $this->resolveDashboardScope();
        $filterWorkAreaId = $scope['workAreaId'];

        // 2. SPPD Stats (respecting Dashboard period & work area filter)
        $sppdQuery = Sppd::query();
        if ($isSupervisorOnly && $employee) {
            $sppdQuery->whereHas('employee', fn (Builder $q) => SppdApprovalResource::applySupervisorEmployeeFilter($q, $employee));
        } elseif ($filterWorkAreaId) {
            $sppdQuery->whereHas('employee', fn (Builder $q) => $q->where('work_area_id', $filterWorkAreaId));
        } elseif (! $isAllAccess && $employee) {
            $sppdQuery->whereHas('employee', function (Builder $q) use ($employee) {
                $q->where('department_id', $employee->department_id)
                    ->orWhere('manager_id', $employee->id)
                    ->orWhere('id', $employee->id);
            });
        }
        $this->applyPeriodFilter($sppdQuery, 'created_at', $scope);
        $approvedSppdCount = (clone $sppdQuery)->where('status', 'approved')->count();
        $pendingSppdDocCount = (clone $sppdQuery)->where('status', 'pending')->count();
        $uncalculatedSppdCount = (clone $sppdQuery)->where('status', 'approved')->doesntHave('cost')->count();
        $totalSppdCount = (clone $sppdQuery)->count();

        // 3. Biaya SPPD
        $sppdCostQuery = SppdCost::whereHas('sppd', function (Builder $q) use ($isAllAccess, $filterWorkAreaId, $employee) {
            $q->where('status', 'approved');
            if ($filterWorkAreaId) {
                $q->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $filterWorkAreaId));
            } elseif (! $isAllAccess && $employee) {
                $q->whereHas('employee', function (Builder $eq) use ($employee) {
                    $eq->where('department_id', $employee->department_id)
                        ->orWhere('manager_id', $employee->id)
                        ->orWhere('id', $employee->id);
                });
            }
        });
        $this->applyPeriodFilter($sppdCostQuery, 'created_at', $scope);
        $totalSppdCost = (float) $sppdCostQuery->sum('total_cost');

        // 4. Rekap Tiket & Akomodasi vs Rekap Perjalanan Dinas (terpisah)
        $transportQuery = TransportAccommodationRecap::query();
        $travelQuery = OfficialTravelRecap::query();
        if ($filterWorkAreaId) {
            $this->applyRecapWorkAreaFilter($transportQuery, $filterWorkAreaId, hasJsonSppdIds: true);
            $this->applyRecapWorkAreaFilter($travelQuery, $filterWorkAreaId, hasJsonSppdIds: false);
        } elseif (! $isAllAccess && $employee?->department_id) {
            $transportQuery->where('department_id', $employee->department_id);
            $travelQuery->where('department_id', $employee->department_id);
        }
        $this->applyPeriodFilter($transportQuery, 'created_at', $scope);
        $this->applyPeriodFilter($travelQuery, 'created_at', $scope);
        $totalTransportAmount = (float) $transportQuery->sum('grand_total');
        $totalTransportCount = $transportQuery->count();
        $totalTravelAmount = (float) $travelQuery->sum('grand_total');
        $totalTravelCount = $travelQuery->count();

        // 5. Lembur (SPKL) & Rekap Bulanan Lembur
        if ($isHrOnly) {
            $myOvertimeQuery = $employee
                ? OvertimeOrder::query()->where('employee_id', $employee->id)
                : OvertimeOrder::query()->whereRaw('1 = 0');
            $this->applyPeriodFilter($myOvertimeQuery, 'overtime_date', $scope);
            $approvedOvertimeCount = (clone $myOvertimeQuery)->where('status', 'approved')->count();
            $activeOvertimeCount = (clone $myOvertimeQuery)->whereIn('status', ['draft', 'command_pending', 'command_approved', 'report_pending'])->count();
            $totalOvertimePay = (float) (clone $myOvertimeQuery)->where('status', 'approved')->sum('overtime_pay');
            $overtimeApprovedQuery = (clone $myOvertimeQuery)->where('status', 'approved');
        } else {
            $overtimeQuery = ($user && $user->hasAnyRole(['Superadmin', 'Admin', 'HR', 'Division Head', 'Manager', 'Supervisor']))
                ? OvertimeOrderResource::getEloquentQuery()
                : OvertimeOrder::query()->whereRaw('1 = 0');
            if ($filterWorkAreaId) {
                $overtimeQuery->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $filterWorkAreaId));
            }
            $this->applyPeriodFilter($overtimeQuery, 'overtime_date', $scope);
            $approvedOvertimeCount = (clone $overtimeQuery)->where('status', 'approved')->count();
            $activeOvertimeCount = (clone $overtimeQuery)->whereIn('status', ['command_pending', 'command_approved', 'report_pending'])->count();
            $totalOvertimePay = (float) (clone $overtimeQuery)->where('status', 'approved')->sum('overtime_pay');
            $overtimeApprovedQuery = (clone $overtimeQuery)->where('status', 'approved');
        }

        $overtimeRecapQuery = OvertimeRecapResource::canViewAny()
            ? OvertimeRecapResource::getEloquentQuery()
            : OvertimeRecap::query()->whereRaw('1 = 0');
        if ($filterWorkAreaId) {
            $overtimeRecapQuery->whereHas('items.employee', fn (Builder $eq) => $eq->where('work_area_id', $filterWorkAreaId));
        }
        if ($scope['periodScope'] === 'month') {
            $overtimeRecapQuery->where('period_year', $scope['periodYear'])->where('period_month', $scope['periodMonth']);
        } elseif ($scope['periodScope'] === 'year') {
            $overtimeRecapQuery->where('period_year', $scope['periodYear']);
        }
        $totalOvertimeRecapCount = (clone $overtimeRecapQuery)->count();
        $totalOvertimeRecapAmount = (float) (clone $overtimeRecapQuery)->sum('grand_total');

        // Target URLs berdasarkan peran (selalu cek canViewAny agar bebas 403 Forbidden)
        $approvalUrl = match (true) {
            $isSupervisorOnly && SppdApprovalResource::canViewAny() => SppdApprovalResource::getUrl('index'),
            $isDivisionHeadOnly && $cntPendingTransport > 0 && TransportAccommodationApprovalResource::canViewAny() => TransportAccommodationApprovalResource::getUrl('index'),
            $isDivisionHeadOnly && $cntPendingTravel > 0 && OfficialTravelApprovalResource::canViewAny() => OfficialTravelApprovalResource::getUrl('index'),
            $isDivisionHeadOnly && $cntPendingOvertimeRecap > 0 && \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny() => \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getUrl('index'),
            $isDivisionHeadOnly && OfficialTravelApprovalResource::canViewAny() => OfficialTravelApprovalResource::getUrl('index'),
            $cntPendingMemo > 0 && MemoApprovalResource::canViewAny() => MemoApprovalResource::getUrl('index'),
            $cntPendingSppd > 0 && SppdApprovalResource::canViewAny() => SppdApprovalResource::getUrl('index'),
            $cntPendingSppdCost > 0 && SppdCostApprovalResource::canViewAny() => SppdCostApprovalResource::getUrl('index'),
            $cntPendingOvertime > 0 && OvertimeApprovalResource::canViewAny() => OvertimeApprovalResource::getUrl('index'),
            $cntPendingTransport > 0 && TransportAccommodationApprovalResource::canViewAny() => TransportAccommodationApprovalResource::getUrl('index'),
            $cntPendingTravel > 0 && OfficialTravelApprovalResource::canViewAny() => OfficialTravelApprovalResource::getUrl('index'),
            $cntPendingOvertimeRecap > 0 && \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny() => \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getUrl('index'),
            $isHrOrAdmin && MemoApprovalResource::canViewAny() => MemoApprovalResource::getUrl('index'),
            OvertimeApprovalResource::canViewAny() => OvertimeApprovalResource::getUrl('index'),
            SppdApprovalResource::canViewAny() => SppdApprovalResource::getUrl('index'),
            default => null,
        };

        $sppdUrl = $isDivisionHeadOnly
            ? null
            : ($isHrOrAdmin && SppdResource::canViewAny()
                ? SppdResource::getUrl('index')
                : (SppdApprovalResource::canViewAny() ? SppdApprovalResource::getUrl('index') : null));

        $costUrl = ($isDivisionHeadOnly || $isSupervisorOnly)
            ? null
            : ($isHrOrAdmin && SppdCostResource::canViewAny()
                ? SppdCostResource::getUrl('index')
                : (SppdCostApprovalResource::canViewAny() ? SppdCostApprovalResource::getUrl('index') : null));

        $transportUrl = $isSupervisorOnly
            ? null
            : ($isHrOrAdmin && TransportAccommodationRecapResource::canViewAny()
                ? TransportAccommodationRecapResource::getUrl('index')
                : (TransportAccommodationApprovalResource::canViewAny() ? TransportAccommodationApprovalResource::getUrl('index') : null));

        $travelUrl = $isSupervisorOnly
            ? null
            : ($isHrOrAdmin && OfficialTravelRecapResource::canViewAny()
                ? OfficialTravelRecapResource::getUrl('index')
                : (OfficialTravelApprovalResource::canViewAny() ? OfficialTravelApprovalResource::getUrl('index') : null));

        $overtimeUrl = match (true) {
            $cntPendingOvertime > 0 && OvertimeApprovalResource::canViewAny() => OvertimeApprovalResource::getUrl('index'),
            OvertimeOrderResource::canViewAny() => OvertimeOrderResource::getUrl('index'),
            OvertimeApprovalResource::canViewAny() => OvertimeApprovalResource::getUrl('index'),
            default => null,
        };

        $overtimeRecapUrl = $isSupervisorOnly
            ? null
            : ($isHrOrAdmin && OvertimeRecapResource::canViewAny()
                ? OvertimeRecapResource::getUrl('index')
                : (\App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny()
                    ? \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getUrl('index')
                    : (OvertimeRecapResource::canViewAny() ? OvertimeRecapResource::getUrl('index') : null)));

        $pendingParts = array_values(array_filter([
            $cntPendingMemo > 0 ? "{$cntPendingMemo} Memo" : null,
            $cntPendingSppd > 0 ? "{$cntPendingSppd} SPPD" : null,
            $cntPendingSppdCost > 0 ? "{$cntPendingSppdCost} Biaya" : null,
            $cntPendingOvertime > 0 ? "{$cntPendingOvertime} Lembur" : null,
            $cntPendingRecap > 0 ? "{$cntPendingRecap} Rekap" : null,
        ]));

        $approvalSub = match (true) {
            $isSupervisorOnly => $totalPending > 0 ? "{$cntPendingSppd} SPPD menunggu" : 'Semua terverifikasi',
            $isDivisionHeadOnly => $totalPending > 0
                ? implode(' • ', array_filter([
                    $cntPendingTransport > 0 ? "{$cntPendingTransport} Tiket" : null,
                    $cntPendingTravel > 0 ? "{$cntPendingTravel} Dinas" : null,
                    $cntPendingOvertimeRecap > 0 ? "{$cntPendingOvertimeRecap} Lembur" : null,
                ]))
                : 'Semua disetujui',
            default => ! empty($pendingParts) ? implode(' • ', $pendingParts) : 'Semua sudah ditinjau',
        };

        $sppdApprovedQuery = (clone $sppdQuery)->where('status', 'approved');

        $sparkApproval = $this->buildSparklineFromCounts($scope, [
            $cntPendingMemo,
            $cntPendingSppd,
            $cntPendingSppdCost,
            $cntPendingOvertime,
            $cntPendingTransport,
            $cntPendingTravel,
        ]);
        $sparkSppd = $this->buildSparkline($sppdApprovedQuery, 'created_at', null, $scope);
        $sparkCost = $this->buildSparkline($sppdCostQuery, 'created_at', 'total_cost', $scope);
        $sparkOvertime = $this->buildSparkline($overtimeApprovedQuery, 'overtime_date', 'overtime_pay', $scope);
        $sparkTransport = $this->buildSparkline($transportQuery, 'created_at', 'grand_total', $scope);
        $sparkTravel = $this->buildSparkline($travelQuery, 'created_at', 'grand_total', $scope);
        $sparkOvertimeRecap = $this->buildSparkline($overtimeRecapQuery, 'created_at', 'grand_total', $scope);

        $approvalCard = [
            'label' => 'Antrian Persetujuan',
            'value' => number_format($totalPending, 0, ',', '.'),
            'sub' => $approvalSub,
            'badge' => $totalPending > 0 ? 'Perlu Aksi' : 'Selesai',
            'badgeTone' => $totalPending > 0 ? 'amber' : 'emerald',
            'icon' => $totalPending > 0 ? 'heroicon-o-clock' : 'heroicon-o-check-badge',
            'tone' => $totalPending > 0 ? 'amber' : 'emerald',
            'url' => $approvalUrl,
            'spark' => $sparkApproval,
        ];

        $sppdSub = "{$totalSppdCount} total SPPD";
        $sppdBadge = $pendingSppdDocCount > 0 ? "{$pendingSppdDocCount} Proses" : null;

        $costSub = 'Total biaya disetujui';
        $costBadge = ($uncalculatedSppdCount > 0 && $costUrl) ? "{$uncalculatedSppdCount} Belum Hitung" : null;

        $overtimeSub = "{$approvedOvertimeCount} SPKL disetujui";
        $overtimeBadge = $isHrOnly
            ? ($activeOvertimeCount > 0 ? "{$activeOvertimeCount} Proses" : null)
            : ($cntPendingOvertime > 0
                ? "{$cntPendingOvertime} Antrean"
                : ($activeOvertimeCount > 0 ? "{$activeOvertimeCount} Proses" : null));

        $transportSub = "{$totalTransportCount} dokumen";
        $transportBadge = $cntPendingTransport > 0 ? "{$cntPendingTransport} Pending" : null;

        $travelSub = "{$totalTravelCount} dokumen";
        $travelBadge = $cntPendingTravel > 0 ? "{$cntPendingTravel} Pending" : null;

        $overtimeCard = [
            'label' => $isHrOnly ? 'Klaim Lembur Saya' : 'Klaim Lembur (SPKL)',
            'value' => 'Rp ' . number_format(round($totalOvertimePay, 0), 0, ',', '.'),
            'sub' => $overtimeSub,
            'badge' => $overtimeBadge,
            'badgeTone' => 'amber',
            'icon' => 'heroicon-o-clock',
            'tone' => ($isHrOnly ? $activeOvertimeCount > 0 : $cntPendingOvertime > 0) ? 'amber' : 'indigo',
            'url' => $overtimeUrl,
            'spark' => $sparkOvertime,
        ];

        if ($isSupervisorOnly) {
            return [
                $approvalCard,
                [
                    'label' => 'Perjalanan Dinas (SPPD)',
                    'value' => number_format($approvedSppdCount, 0, ',', '.'),
                    'sub' => $sppdSub,
                    'badge' => $sppdBadge,
                    'badgeTone' => 'amber',
                    'icon' => 'heroicon-o-paper-airplane',
                    'tone' => 'blue',
                    'url' => $sppdUrl,
                    'spark' => $sparkSppd,
                ],
                $overtimeCard,
            ];
        }

        if ($isDivisionHeadOnly) {
            return [
                $approvalCard,
                [
                    'label' => 'Rekap Tiket & Akomodasi',
                    'value' => 'Rp ' . number_format($totalTransportAmount, 0, ',', '.'),
                    'sub' => $transportSub,
                    'badge' => $transportBadge,
                    'badgeTone' => 'amber',
                    'icon' => 'heroicon-o-ticket',
                    'tone' => 'blue',
                    'url' => $transportUrl,
                    'spark' => $sparkTransport,
                ],
                [
                    'label' => 'Rekap Perjalanan Dinas',
                    'value' => 'Rp ' . number_format($totalTravelAmount, 0, ',', '.'),
                    'sub' => $travelSub,
                    'badge' => $travelBadge,
                    'badgeTone' => 'amber',
                    'icon' => 'heroicon-o-document-chart-bar',
                    'tone' => 'emerald',
                    'url' => $travelUrl,
                    'spark' => $sparkTravel,
                ],
                [
                    'label' => 'Rekap Biaya Lembur',
                    'value' => 'Rp ' . number_format($totalOvertimeRecapAmount, 0, ',', '.'),
                    'sub' => "{$totalOvertimeRecapCount} rekap bulanan",
                    'badge' => $cntPendingOvertimeRecap > 0 ? "{$cntPendingOvertimeRecap} Menunggu" : null,
                    'badgeTone' => 'amber',
                    'icon' => 'heroicon-o-calculator',
                    'tone' => $cntPendingOvertimeRecap > 0 ? 'amber' : 'indigo',
                    'url' => $overtimeRecapUrl,
                    'spark' => $sparkOvertimeRecap,
                ],
            ];
        }

        return array_values(array_filter([
            $approvalCard,
            [
                'label' => 'Perjalanan Dinas (SPPD)',
                'value' => number_format($approvedSppdCount, 0, ',', '.'),
                'sub' => $sppdSub,
                'badge' => $sppdBadge,
                'badgeTone' => 'amber',
                'icon' => 'heroicon-o-paper-airplane',
                'tone' => 'blue',
                'url' => $sppdUrl,
                'spark' => $sparkSppd,
            ],
            [
                'label' => 'Realisasi Biaya SPPD',
                'value' => 'Rp ' . number_format($totalSppdCost, 0, ',', '.'),
                'sub' => $costSub,
                'badge' => $costBadge,
                'badgeTone' => 'amber',
                'icon' => 'heroicon-o-banknotes',
                'tone' => ($uncalculatedSppdCount > 0 && $isHrOrAdmin) ? 'amber' : 'emerald',
                'url' => $costUrl,
                'spark' => $sparkCost,
            ],
            $isManagerOnly ? null : $overtimeCard,
            [
                'label' => 'Rekap Tiket & Akomodasi',
                'value' => 'Rp ' . number_format($totalTransportAmount, 0, ',', '.'),
                'sub' => $transportSub,
                'badge' => $transportBadge,
                'badgeTone' => 'amber',
                'icon' => 'heroicon-o-ticket',
                'tone' => $cntPendingTransport > 0 ? 'amber' : 'blue',
                'url' => $transportUrl,
                'spark' => $sparkTransport,
            ],
            [
                'label' => 'Rekap Perjalanan Dinas',
                'value' => 'Rp ' . number_format($totalTravelAmount, 0, ',', '.'),
                'sub' => $travelSub,
                'badge' => $travelBadge,
                'badgeTone' => 'amber',
                'icon' => 'heroicon-o-document-chart-bar',
                'tone' => $cntPendingTravel > 0 ? 'amber' : 'emerald',
                'url' => $travelUrl,
                'spark' => $sparkTravel,
            ],
            [
                'label' => 'Rekap Biaya Lembur',
                'value' => 'Rp ' . number_format($totalOvertimeRecapAmount, 0, ',', '.'),
                'sub' => "{$totalOvertimeRecapCount} rekap bulanan",
                'badge' => $cntPendingOvertimeRecap > 0 ? "{$cntPendingOvertimeRecap} Menunggu" : null,
                'badgeTone' => 'amber',
                'icon' => 'heroicon-o-calculator',
                'tone' => $cntPendingOvertimeRecap > 0 ? 'amber' : 'indigo',
                'url' => $overtimeRecapUrl,
                'spark' => $sparkOvertimeRecap,
            ],
        ]));
    }

    /**
     * Build a data-driven SVG sparkline path respecting the active dashboard period filter.
     *
     * @return array{line: string, area: string, points: array<int, float>}
     */
    protected function buildSparkline(Builder $query, string $dateColumn, ?string $sumColumn, array $scope): array
    {
        $cols = $sumColumn ? [$dateColumn, $sumColumn] : [$dateColumn];
        $rows = (clone $query)->get($cols);

        if ($scope['periodScope'] === 'month') {
            $daysInMonth = \Carbon\Carbon::create($scope['periodYear'], $scope['periodMonth'], 1)->daysInMonth;
            $buckets = array_fill(0, 6, 0.0);
            foreach ($rows as $row) {
                $raw = $row->{$dateColumn};
                if (! $raw) {
                    continue;
                }
                $day = \Carbon\Carbon::parse($raw)->day;
                $idx = min(5, (int) floor(($day - 1) * 6 / max(1, $daysInMonth)));
                $buckets[$idx] += $sumColumn ? (float) ($row->{$sumColumn} ?? 0) : 1.0;
            }

            return $this->pointsToSvgPaths($buckets);
        }

        if ($scope['periodScope'] === 'year') {
            $buckets = array_fill(0, 12, 0.0);
            foreach ($rows as $row) {
                $raw = $row->{$dateColumn};
                if (! $raw) {
                    continue;
                }
                $monthIdx = max(0, min(11, \Carbon\Carbon::parse($raw)->month - 1));
                $buckets[$monthIdx] += $sumColumn ? (float) ($row->{$sumColumn} ?? 0) : 1.0;
            }

            return $this->pointsToSvgPaths($buckets);
        }

        // 'all' scope: bucket across 6 chronological monthly slots ending at latest month (or current month)
        $endMonth = now()->startOfMonth();
        $maxDate = $rows->pluck($dateColumn)->filter()->max();
        if ($maxDate) {
            $parsedMax = \Carbon\Carbon::parse($maxDate)->startOfMonth();
            if ($parsedMax->greaterThan($endMonth)) {
                $endMonth = $parsedMax;
            }
        }

        $monthKeys = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthKeys[$endMonth->copy()->subMonths($i)->format('Y-m')] = 0.0;
        }

        foreach ($rows as $row) {
            $raw = $row->{$dateColumn};
            if (! $raw) {
                continue;
            }
            $key = \Carbon\Carbon::parse($raw)->format('Y-m');
            if (array_key_exists($key, $monthKeys)) {
                $monthKeys[$key] += $sumColumn ? (float) ($row->{$sumColumn} ?? 0) : 1.0;
            }
        }

        return $this->pointsToSvgPaths(array_values($monthKeys));
    }

    /**
     * @param  array<int, int|float>  $values
     * @return array{line: string, area: string, points: array<int, float>}
     */
    protected function buildSparklineFromCounts(array $scope, array $values): array
    {
        return $this->pointsToSvgPaths(array_map('floatval', $values));
    }

    /**
     * @param  array<int, float>  $points
     * @return array{line: string, area: string, points: array<int, float>}
     */
    protected function pointsToSvgPaths(array $points): array
    {
        $count = count($points);
        if ($count < 2) {
            return [
                'line' => 'M0,32 L140,32',
                'area' => 'M0,32 L140,32 L140,36 L0,36 Z',
                'points' => $points,
            ];
        }

        $max = max($points);
        if ($max <= 0) {
            return [
                'line' => 'M0,32 L140,32',
                'area' => 'M0,32 L140,32 L140,36 L0,36 Z',
                'points' => $points,
            ];
        }

        $coords = [];
        $stepX = 140 / ($count - 1);
        foreach ($points as $i => $val) {
            $x = round($i * $stepX, 2);
            $y = round(32 - (($val / $max) * 26), 2);
            $coords[] = [$x, $y];
        }

        $line = "M{$coords[0][0]},{$coords[0][1]}";
        for ($i = 0; $i < $count - 1; $i++) {
            $midX = round(($coords[$i][0] + $coords[$i + 1][0]) / 2, 2);
            $line .= " C{$midX},{$coords[$i][1]} {$midX},{$coords[$i + 1][1]} {$coords[$i + 1][0]},{$coords[$i + 1][1]}";
        }

        $area = $line . " L140,36 L0,36 Z";

        return [
            'line' => $line,
            'area' => $area,
            'points' => $points,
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
