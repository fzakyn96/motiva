<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class OvertimeRecap extends Model
{
    use UsesUuid;

    protected $fillable = [
        'recap_number',
        'period_month',
        'period_year',
        'title',
        'department_id',
        'creator_id',
        'total_shift_amount',
        'total_non_shift_amount',
        'grand_total',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'total_shift_amount' => 'float',
            'total_non_shift_amount' => 'float',
            'grand_total' => 'float',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OvertimeRecapItem::class)->orderBy('id');
    }

    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'document');
    }

    public function getPeriodLabelAttribute(): string
    {
        if (! $this->period_month || ! $this->period_year) {
            return '-';
        }

        return \Carbon\Carbon::create($this->period_year, $this->period_month, 1)
            ->locale('id')
            ->translatedFormat('F Y');
    }

    public function getWorkNameAttribute(): string
    {
        return $this->title ?: ('Pekerjaan ' . ($this->department?->name ?? 'Semua Departemen'));
    }

    /**
     * @return array{prepared_by: ?Employee, checked_by: \Illuminate\Support\Collection<int, Employee>, approved_by: ?Employee}
     */
    public function resolveSignatories(): array
    {
        $this->loadMissing(['items.employee.workArea.coordinator.position', 'items.employee.manager.position', 'department']);

        $baseSig = BusinessTrip::resolveSignatoriesForTrips([], $this->department_id);
        $checkedBy = collect();

        $areaIds = $this->items
            ->pluck('employee.work_area_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! empty($areaIds) && \Illuminate\Support\Facades\Schema::hasTable('work_areas')) {
            $areas = WorkArea::with(['coordinator.position', 'coordinator.department', 'coordinator.user'])
                ->whereIn('id', $areaIds)
                ->orderBy('id')
                ->get();

            foreach ($areas as $area) {
                $coord = $area->coordinator;
                if ($coord && ! $coord->isBusinessDivisionHead() && ! $checkedBy->contains('id', $coord->id)) {
                    $checkedBy->push($coord);
                }
            }
        }

        if ($checkedBy->isEmpty()) {
            foreach ($this->items as $item) {
                $mgr = $item->employee?->manager;
                if ($mgr && ! $mgr->isBusinessDivisionHead() && ! $checkedBy->contains('id', $mgr->id)) {
                    $checkedBy->push($mgr);
                }
            }
        }

        if ($checkedBy->isEmpty()) {
            $checkedBy = $baseSig['checked_by'];
        }

        return [
            'prepared_by' => $baseSig['prepared_by'],
            'checked_by' => $checkedBy,
            'approved_by' => $baseSig['approved_by'],
        ];
    }

    public function ensureApprovalRequestExists(?Employee $requester = null): ApprovalRequest
    {
        $existing = $this->approvalRequests()
            ->whereIn('status', ['pending', 'approved'])
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing->fresh(['steps.policyStep']);
        }

        $request = BusinessTrip::createRecapApprovalFor($this, $requester, $this->department_id);

        if ($this->status !== 'pending') {
            $this->update(['status' => 'pending']);
        }

        app(\App\Services\Approval\ApprovalNotificationService::class)->notifyPendingApprovers($request);

        return $request;
    }

    public static function generateRecapNumber(int $month, int $year): string
    {
        $mm = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $seq = static::where('period_year', $year)->count() + 1;

        do {
            $next = str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $candidate = "{$next}/REKAP-LEMBUR/MESI/{$mm}/{$year}";
            $seq++;
        } while (static::where('recap_number', $candidate)->exists());

        return $candidate;
    }

    public function recalculateFromOrders(): self
    {
        $query = OvertimeOrder::query()
            ->whereYear('overtime_date', $this->period_year)
            ->whereMonth('overtime_date', $this->period_month)
            ->where('report_status', 'approved')
            ->with('employee');

        if ($this->department_id) {
            $deptId = $this->department_id;
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $deptId));
        }

        $orders = $query->get();

        $grouped = [];
        foreach ($orders as $order) {
            $empId = (string) $order->employee_id;
            if (! isset($grouped[$empId])) {
                $grouped[$empId] = [
                    'shift_hours' => 0.0,
                    'shift_amount' => 0.0,
                    'non_shift_hours' => 0.0,
                    'non_shift_amount' => 0.0,
                ];
            }

            $hours = (float) ($order->actual_hours ?? 0);
            $pay = (float) ($order->overtime_pay ?? 0);

            if (($order->work_mode ?? 'non_shift') === 'shift') {
                $grouped[$empId]['shift_hours'] += $hours;
                $grouped[$empId]['shift_amount'] += $pay;
            } else {
                $grouped[$empId]['non_shift_hours'] += $hours;
                $grouped[$empId]['non_shift_amount'] += $pay;
            }
        }

        $this->items()->delete();

        $totalShift = 0.0;
        $totalNonShift = 0.0;

        $calculator = app(\App\Services\Overtime\OvertimeCalculatorService::class);

        foreach ($grouped as $empId => $totals) {
            // Per-employee monthly rounding follows OvertimeSetting::rounding_mode
            $shiftAmt = $calculator->roundAmount($totals['shift_amount']);
            $nonShiftAmt = $calculator->roundAmount($totals['non_shift_amount']);
            $lineTotal = $shiftAmt + $nonShiftAmt;

            $this->items()->create([
                'employee_id' => $empId,
                'shift_hours' => round($totals['shift_hours'], 2),
                'shift_amount' => $shiftAmt,
                'non_shift_hours' => round($totals['non_shift_hours'], 2),
                'non_shift_amount' => $nonShiftAmt,
                'total_amount' => $lineTotal,
            ]);

            $totalShift += $shiftAmt;
            $totalNonShift += $nonShiftAmt;
        }

        $this->update([
            'total_shift_amount' => $totalShift,
            'total_non_shift_amount' => $totalNonShift,
            'grand_total' => $totalShift + $totalNonShift,
        ]);

        return $this->refresh();
    }

    public static function syncForMonth(int $month, int $year, ?string $creatorId = null, ?string $workAreaId = null): ?self
    {
        $ordersQuery = OvertimeOrder::query()
            ->whereYear('overtime_date', $year)
            ->whereMonth('overtime_date', $month)
            ->where('report_status', 'approved')
            ->when($workAreaId, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('work_area_id', $workAreaId)));

        $firstOrder = (clone $ordersQuery)->with('employee')->orderBy('id')->first();
        if (! $firstOrder) {
            return null;
        }

        $departmentId = $firstOrder->employee?->department_id
            ?? Department::where('code', 'MESI')->value('id')
            ?? Department::value('id');
        $deptName = $departmentId ? Department::whereKey($departmentId)->value('name') : null;
        $periodLabel = \Carbon\Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y');

        $recap = static::where('period_year', $year)
            ->where('period_month', $month)
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->latest('id')
            ->first();

        if ($recap && ($recap->status === 'approved' || $recap->approvalRequests()->whereIn('status', ['pending', 'approved'])->exists())) {
            return $recap;
        }

        if (! $recap) {
            $recap = static::create([
                'recap_number' => static::generateRecapNumber($month, $year),
                'period_month' => $month,
                'period_year' => $year,
                'title' => 'Rekapitulasi Biaya Reimbursement Lembur ' . ($deptName ? "Pekerjaan {$deptName}" : "Periode {$periodLabel}"),
                'department_id' => $departmentId,
                'creator_id' => $creatorId ?? auth()->id(),
                'status' => 'draft',
            ]);
        }

        return $recap->recalculateFromOrders();
    }

    /**
     * @return array{months: int, items: int}
     */
    public static function syncAllMissingMonths(?string $creatorId = null, ?string $workAreaId = null): array
    {
        $approvedOrders = OvertimeOrder::query()
            ->where('report_status', 'approved')
            ->whereNotNull('overtime_date')
            ->when($workAreaId, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('work_area_id', $workAreaId)))
            ->get(['id', 'overtime_date']);

        if ($approvedOrders->isEmpty()) {
            return ['months' => 0, 'items' => 0];
        }

        $periods = $approvedOrders
            ->map(function (OvertimeOrder $order): array {
                $dt = \Carbon\Carbon::parse($order->overtime_date);

                return [(int) $dt->year, (int) $dt->month];
            })
            ->unique(fn (array $pair) => sprintf('%04d-%02d', $pair[0], $pair[1]))
            ->values();

        $syncedMonths = 0;
        $syncedItems = 0;

        foreach ($periods as [$year, $month]) {
            $recap = static::syncForMonth($month, $year, $creatorId, $workAreaId);
            if ($recap) {
                $syncedMonths++;
                $syncedItems += $recap->items()->count();
            }
        }

        return ['months' => $syncedMonths, 'items' => $syncedItems];
    }
}
