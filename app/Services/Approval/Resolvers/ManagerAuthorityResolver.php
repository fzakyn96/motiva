<?php

namespace App\Services\Approval\Resolvers;

use App\Models\ApprovalRequest;
use App\Models\Employee;
use App\Services\Approval\AuthorityResolver;

class ManagerAuthorityResolver implements AuthorityResolver
{
    public function hasAuthority(ApprovalRequest $request, Employee $employee): bool
    {
        $requester = $request->requester;
        if (! $requester) {
            return false;
        }

        // An employee cannot approve their own request
        if ((string) $requester->id === (string) $employee->id) {
            return false;
        }

        // 1. Superadmin & Admin bypass
        if ($employee->user && ($employee->user->hasRole('Superadmin') || $employee->user->hasRole('Admin'))) {
            return true;
        }

        // Business Division Head (Perkasa) and Manajer Kontrak do not act as PGN Area Manager
        if ($employee->isBusinessDivisionHead() || $employee->isContractManager()) {
            return false;
        }

        // For multi-manager recaps, a manager who already approved an earlier manager step cannot approve a second manager step
        if (in_array($request->document_type, [\App\Models\TransportAccommodationRecap::class, \App\Models\OfficialTravelRecap::class, \App\Models\OvertimeRecap::class], true)) {
            $alreadyApprovedByThisManager = $request->steps()
                ->where('status', 'approved')
                ->where('approver_employee_id', $employee->id)
                ->whereHas('policyStep', fn ($q) => $q->where('resolver_class', self::class))
                ->exists();

            if ($alreadyApprovedByThisManager) {
                return false;
            }
        }

        // Manager / Koordinator hanya berwenang mengambil keputusan pada area kerja yang sama
        if (! $employee->isSameWorkAreaAsRequest($request)) {
            return false;
        }

        // 2. Koordinator Area Kerja (setara Manajer)
        if (\Illuminate\Support\Facades\Schema::hasTable('work_areas')
            && \App\Models\WorkArea::where('coordinator_employee_id', $employee->id)->exists()) {
            return true;
        }

        // 3. User has Manager role
        if ($employee->user && $employee->user->hasRole('Manager')) {
            return true;
        }

        // 4. Employee position is Manager (Level 1 or code/name)
        if ($employee->position && ((int) $employee->position->level === 1 || str_contains(strtoupper($employee->position->name), 'MANAJER') || str_contains(strtoupper($employee->position->name), 'MANAGER') || str_contains(strtoupper($employee->position->code), 'KOORDINATOR') || strtoupper($employee->position->code) === 'MGR')) {
            return true;
        }

        // 4. Check hierarchy
        $requester = $request->requester;
        if (! $requester) {
            return false;
        }

        // Grand-manager (Manager of the Supervisor)
        if ($requester->manager && (string) $requester->manager->manager_id === (string) $employee->id) {
            return true;
        }

        // Direct manager is allowed ONLY IF they are not a Supervisor (level 2 or Supervisor role without Manager role)
        $isSupervisor = ($employee->position && (int) $employee->position->level === 2)
            || ($employee->user && $employee->user->hasRole('Supervisor') && ! $employee->user->hasRole('Manager'));

        if (! $isSupervisor && (string) $requester->manager_id === (string) $employee->id) {
            return true;
        }

        return false;
    }

    public function resolveApprovers(ApprovalRequest $request): mixed
    {
        return static::resolveManagerForEmployee(
            $request->requester,
            $request->requester?->department_id
        )?->id;
    }

    public static function isManagerEmployee(?Employee $candidate): bool
    {
        if (! $candidate) {
            return false;
        }

        $candidate->loadMissing(['position', 'user.roles']);

        if ($candidate->isBusinessDivisionHead()) {
            return false;
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('work_areas')
            && \App\Models\WorkArea::where('coordinator_employee_id', $candidate->id)->exists()) {
            return true;
        }

        if ($candidate->user && $candidate->user->hasRole('Manager')) {
            return true;
        }

        $isSupervisorOnly = ($candidate->position && (int) $candidate->position->level === 2)
            || ($candidate->user && $candidate->user->hasRole('Supervisor') && ! $candidate->user->hasRole('Manager'));
        if ($isSupervisorOnly) {
            return false;
        }

        if ($candidate->position) {
            $posName = strtoupper((string) $candidate->position->name);
            $posCode = strtoupper((string) $candidate->position->code);
            if ((int) $candidate->position->level === 1 || str_contains($posName, 'MANAGER') || str_contains($posName, 'MANAJER') || $posCode === 'MGR') {
                return true;
            }
        }

        return false;
    }

    public static function resolveManagerForEmployee(?Employee $employee, ?string $departmentId = null): ?Employee
    {
        if ($employee && \Illuminate\Support\Facades\Schema::hasTable('work_areas')) {
            $employee->loadMissing('workArea.coordinator');
            $coordinator = $employee->workArea?->coordinator;
            if ($coordinator && ! $coordinator->isBusinessDivisionHead()) {
                return $coordinator;
            }
        }

        $visited = [];
        $current = $employee?->manager;
        $depth = 0;

        while ($current && $depth < 5 && ! in_array($current->id, $visited, true)) {
            $visited[] = $current->id;
            if (static::isManagerEmployee($current)) {
                return $current;
            }
            $current = $current->manager;
            $depth++;
        }

        $deptId = $departmentId ?? $employee?->department_id;
        $managerQuery = fn () => Employee::with(['position', 'user.roles'])
            ->whereDoesntHave('position', fn ($pq) => $pq->where('code', 'BDH')->orWhere('name', 'like', '%Business Division Head%'))
            ->where(function ($q) {
                $q->whereHas('user.roles', fn ($rq) => $rq->where('name', 'Manager'))
                    ->orWhereHas('position', fn ($pq) => $pq->where('level', 1)
                        ->orWhere('name', 'like', '%Manager%')
                        ->orWhere('name', 'like', '%Manajer%')
                        ->orWhere('code', 'MGR'));
            });

        if ($deptId) {
            $deptManager = $managerQuery()->where('department_id', $deptId)->first();
            if ($deptManager) {
                return $deptManager;
            }
        }

        $globalManager = $managerQuery()->first();
        if ($globalManager) {
            return $globalManager;
        }

        return $employee?->manager;
    }
}
