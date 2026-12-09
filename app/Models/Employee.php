<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use UsesUuid;

    protected $fillable = [
        'user_id',
        'organization_id',
        'department_id',
        'work_area_id',
        'position_id',
        'manager_id',
        'name',
        'identity_number',
        'base_salary',
        'position_allowance',
        'overtime_work_mode',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'float',
            'position_allowance' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Employee $employee) {
            // 0. Lepaskan relasi koordinator area kerja
            if (\Illuminate\Support\Facades\Schema::hasTable('work_areas')) {
                \App\Models\WorkArea::where('coordinator_employee_id', $employee->id)->update(['coordinator_employee_id' => null]);
            }

            // 1. Lepaskan relasi atasan (manager_id) pada bawahan
            static::where('manager_id', $employee->id)->update(['manager_id' => null]);

            // 2. Set null approver_employee_id pada approval_steps yang pernah diperiksa
            \App\Models\ApprovalStep::where('approver_employee_id', $employee->id)
                ->update(['approver_employee_id' => null]);

            // 3. Hapus approval requests yang diajukan oleh pegawai ini beserta step-nya
            \App\Models\ApprovalRequest::where('requester_employee_id', $employee->id)->each(function ($req) {
                \App\Models\ApprovalStep::where('approval_request_id', $req->id)->delete();
                $req->delete();
            });

            // 4. Hapus SPPD milik pegawai ini
            \App\Models\Sppd::where('employee_id', $employee->id)->delete();

            // 5. Hapus Reimbursement milik pegawai ini (beserta expenses)
            \App\Models\Reimbursement::where('employee_id', $employee->id)->each(function ($reimb) {
                \App\Models\Expense::where('reimbursement_id', $reimb->id)->delete();
                $reimb->delete();
            });

            // 6. Hapus Memo yang dibuat oleh pegawai ini
            \App\Models\Memo::where('creator_employee_id', $employee->id)->each(function ($memo) {
                \App\Models\BusinessTrip::where('memo_id', $memo->id)->each(function ($trip) {
                    \App\Models\Sppd::where('business_trip_id', $trip->id)->delete();
                    $trip->delete();
                });
                $memo->delete();
            });
        });

        static::updated(function (Employee $employee): void {
            if (! $employee->wasChanged(['base_salary', 'position_allowance', 'overtime_work_mode'])) {
                return;
            }

            $calculator = app(\App\Services\Overtime\OvertimeCalculatorService::class);
            \App\Models\OvertimeOrder::where('employee_id', $employee->id)
                ->where('status', '!=', 'approved')
                ->where('report_status', '!=', 'not_submitted')
                ->get()
                ->each(function (\App\Models\OvertimeOrder $order) use ($calculator, $employee): void {
                    $calc = $calculator->calculateOrder($order, $employee);
                    $order->update([
                        'day_type' => $calc['day_type'],
                        'actual_hours' => $calc['actual_hours'],
                        'hourly_tariff' => $calc['hourly_tariff'],
                        'multiplier' => $calc['multiplier'],
                        'overtime_pay' => $calc['overtime_pay'],
                    ]);
                });
        });

        static::deleted(function (Employee $employee) {
            // Hapus akun user terkait setelah employee terhapus (kecuali jika user Superadmin)
            if ($employee->user_id) {
                $user = \App\Models\User::find($employee->user_id);
                if ($user && ! $user->hasRole('Superadmin')) {
                    $user->delete();
                }
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function workArea()
    {
        return $this->belongsTo(WorkArea::class, 'work_area_id');
    }

    public function position()
    {
        return $this->belongsTo(Position::class);
    }

    public function isBusinessDivisionHead(): bool
    {
        $this->loadMissing('position');
        if (! $this->position) {
            return false;
        }

        $code = strtoupper((string) $this->position->code);
        $name = strtoupper((string) $this->position->name);

        return in_array($code, ['BDH', 'BDH-PKJ'], true) || str_contains($name, 'BUSINESS DIVISION HEAD');
    }

    public function isContractManager(): bool
    {
        $this->loadMissing('position');
        if (! $this->position) {
            return false;
        }

        $code = strtoupper((string) $this->position->code);
        $name = strtoupper((string) $this->position->name);

        return in_array($code, ['MGR-KTR'], true)
            || str_contains($name, 'MANAJER KONTRAK')
            || str_contains($name, 'CONTRACT MANAGER');
    }

    public function isSameWorkAreaAsRequest(ApprovalRequest $request): bool
    {
        if (! $this->work_area_id) {
            return true;
        }

        $areaIds = [];
        $request->loadMissing(['requester', 'document']);
        $doc = $request->document;

        if ($doc instanceof Memo) {
            $doc->loadMissing('creator');
            if ($doc->creator?->work_area_id) {
                $areaIds[] = (string) $doc->creator->work_area_id;
            }
            if (! empty($doc->participants) && is_array($doc->participants)) {
                $participantAreas = static::whereIn('id', $doc->participants)
                    ->whereNotNull('work_area_id')
                    ->pluck('work_area_id')
                    ->map(fn ($id) => strtolower((string) $id))
                    ->all();
                $areaIds = array_merge($areaIds, $participantAreas);
            }
        } elseif ($doc instanceof Sppd) {
            $doc->loadMissing('employee');
            if ($doc->employee?->work_area_id) {
                $areaIds[] = (string) $doc->employee->work_area_id;
            }
        } elseif ($doc instanceof SppdCost) {
            $doc->loadMissing('sppd.employee');
            if ($doc->sppd?->employee?->work_area_id) {
                $areaIds[] = (string) $doc->sppd->employee->work_area_id;
            }
        } elseif ($doc instanceof TransportAccommodationRecap || $doc instanceof OfficialTravelRecap) {
            $areaIds = BusinessTrip::resolveInvolvedWorkAreaIdsForRecap($doc);
        } elseif ($doc instanceof OvertimeOrder) {
            $doc->loadMissing('employee');
            if ($doc->employee?->work_area_id) {
                $areaIds[] = strtolower((string) $doc->employee->work_area_id);
            }
        } elseif ($doc instanceof OvertimeRecap) {
            $doc->loadMissing('items.employee');
            $areaIds = $doc->items
                ->map(fn ($item) => $item->employee?->work_area_id)
                ->filter()
                ->map(fn ($id) => strtolower((string) $id))
                ->unique()
                ->values()
                ->all();
        }

        if (empty($areaIds) && $request->requester?->work_area_id) {
            $areaIds[] = strtolower((string) $request->requester->work_area_id);
        }

        $areaIds = array_values(array_unique(array_filter(array_map(fn ($id) => strtolower((string) $id), $areaIds))));

        if (empty($areaIds)) {
            return true;
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('work_areas')) {
            $managedAreaIds = WorkArea::where('coordinator_employee_id', $this->id)
                ->pluck('id')
                ->map(fn ($id) => strtolower((string) $id))
                ->all();
            if (! empty(array_intersect($managedAreaIds, $areaIds))) {
                return true;
            }
        }

        return in_array(strtolower((string) $this->work_area_id), $areaIds, true);
    }

    public function manager()
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function subordinates()
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }
}
