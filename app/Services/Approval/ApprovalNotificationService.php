<?php

namespace App\Services\Approval;

use App\Filament\Admin\Resources\MemoApprovalResource;
use App\Filament\Admin\Resources\MemoResource;
use App\Filament\Admin\Resources\OfficialTravelApprovalResource;
use App\Filament\Admin\Resources\OvertimeRecapApprovalResource;
use App\Filament\Admin\Resources\SppdApprovalResource;
use App\Filament\Admin\Resources\SppdCostApprovalResource;
use App\Filament\Admin\Resources\SppdCostResource;
use App\Filament\Admin\Resources\SppdResource;
use App\Filament\Admin\Resources\TransportAccommodationApprovalResource;
use App\Models\ApprovalRequest;
use App\Models\Employee;
use App\Models\Memo;
use App\Models\OfficialTravelRecap;
use App\Models\OvertimeOrder;
use App\Models\OvertimeRecap;
use App\Models\Reimbursement;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\SppdLog;
use App\Models\TransportAccommodationRecap;
use App\Models\User;
use App\Notifications\ApprovalStatusNotification;
use App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver;
use App\Services\Approval\Resolvers\ManagerAuthorityResolver;
use App\Services\Approval\Resolvers\SupervisorAuthorityResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ApprovalNotificationService
{
    /**
     * Queue formal email notifications to active authorized approvers (excluding Contract Manager / BDH).
     */
    public function notifyPendingApprovers(ApprovalRequest $request): void
    {
        try {
            $request->refresh();
            $currentStep = $request->currentStep();

            if ($request->status !== 'pending' || ! $currentStep) {
                return;
            }

            $stepOrder = $currentStep->policyStep?->step_order ? (int) $currentStep->policyStep->step_order : null;
            $stepResolverClass = $currentStep->policyStep?->resolver_class;
            $requesterName = $this->resolvePendingRequesterName($request, $stepOrder);
            $resolver = new ApprovalResolver();

            $candidates = Employee::with('user')
                ->whereNotNull('user_id')
                ->get();

            $notifiedUserIds = [];

            foreach ($candidates as $employee) {
                if ($employee->isContractManager()) {
                    continue;
                }

                $user = $employee->user;
                if (! $this->isNotifiableUser($user, $notifiedUserIds)) {
                    continue;
                }

                // Skip Superadmin/Admin who are not actual structural approvers for the current step
                if ($user->hasAnyRole(['Superadmin', 'Admin']) && ! $user->hasAnyRole(['Supervisor', 'Manager', 'Division Head'])) {
                    continue;
                }

                if (! $resolver->canApprove($request, $employee)) {
                    continue;
                }

                // Ringkas menjadi 1 email per Memo untuk SPPD & Biaya SPPD pada business_trip_id yang sama
                $tripId = $this->resolveBusinessTripId($request);
                if ($tripId !== null) {
                    $dedupKey = "notif:memo-group:{$request->document_type}:trip:{$tripId}:step:{$stepOrder}:user:{$user->id}:submitted";
                    if (! Cache::add($dedupKey, true, now()->addSeconds(15))) {
                        continue;
                    }
                }

                [$typeLabel, $title, $actionUrl, $details] = $this->resolveDocumentSummary(
                    $request,
                    'submitted',
                    $employee,
                    $stepResolverClass
                );

                $notifiedUserIds[] = $user->id;
                $user->notify(new ApprovalStatusNotification(
                    event: 'submitted',
                    documentTypeLabel: $typeLabel,
                    documentTitle: $title,
                    requesterName: $requesterName,
                    notes: null,
                    actionUrl: $actionUrl,
                    details: $details,
                ));
            }

            // Jika Biaya SPPD diajukan, kirim juga notifikasi email ke pegawai yang ditugaskan untuk menyetujui biaya SPPD
            $doc = $request->document;
            if ($doc instanceof SppdCost) {
                $doc->loadMissing('sppd.employee.user', 'sppd.businessTrip.memo');
                $assignedEmployee = $doc->sppd?->employee;
                $assignedUser = $assignedEmployee?->user;

                if ($assignedEmployee && ! $this->hasEmployeeApprovedSppdCost($doc) && ! $assignedEmployee->isBusinessDivisionHead() && ! $assignedEmployee->isContractManager() && $this->isNotifiableUser($assignedUser, $notifiedUserIds)) {
                    $baseUrl = rtrim((string) config('app.url'), '/');
                    $costViewUrl = $this->safeResourceUrl(
                        fn () => SppdCostResource::getUrl('view', ['record' => $doc->sppd_id], panel: 'admin'),
                        $baseUrl . '/admin/sppd-costs'
                    );
                    $memo = $doc->sppd?->businessTrip?->memo;
                    $sppd = $doc->sppd;
                    $dateRange = ($sppd?->departure_date && $sppd?->return_date)
                        ? $sppd->departure_date->format('d/m/Y') . ' s.d. ' . $sppd->return_date->format('d/m/Y')
                        : null;

                    $notifiedUserIds[] = $assignedUser->id;
                    $assignedUser->notify(new ApprovalStatusNotification(
                        event: 'cost_approval_requested',
                        documentTypeLabel: 'Biaya SPPD',
                        documentTitle: (string) ($sppd?->sppd_number ?? ''),
                        requesterName: $requesterName,
                        notes: null,
                        actionUrl: $costViewUrl,
                        details: array_filter([
                            'Agenda' => $memo?->agenda ?: ($memo?->title ?: $sppd?->businessTrip?->activity_name),
                            'Tujuan Perjalanan' => $sppd?->destination_location,
                            'Jadwal Perjalanan' => $dateRange,
                            'Total Biaya' => 'Rp ' . number_format((float) ($doc->grand_total ?: $doc->total_cost ?: 0), 0, ',', '.'),
                        ]),
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to queue approval pending notification: ' . $e->getMessage(), [
                'approval_request_id' => $request->id,
            ]);
        }
    }

    /**
     * Queue formal email notifications only to the requester and assigned employees on approval/rejection.
     */
    public function notifyRequesterResult(ApprovalRequest $request, string $event, ?string $notes = null): void
    {
        try {
            [$typeLabel, $title, $actionUrl, $details] = $this->resolveDocumentSummary($request, $event);
            $doc = $request->document;
            $baseUrl = rtrim((string) config('app.url'), '/');

            if ($doc instanceof Sppd && $event === 'approved') {
                $doc->loadMissing('businessTrip.memo.creator.user', 'employee');
                $memoCreatorUser = $doc->businessTrip?->memo?->creator?->user;
                $submitLogUser = SppdLog::with('deletedByUser.employee')
                    ->where('sppd_id', $doc->id)
                    ->where('action', 'submitted')
                    ->latest('id')
                    ->first()
                    ?->deletedByUser;

                $recipientUser = $memoCreatorUser ?? $submitLogUser ?? $request->requester?->user;
                $recipientName = $doc->businessTrip?->memo?->creator?->name
                    ?? ($submitLogUser?->employee?->name ?? $submitLogUser?->name)
                    ?? ($request->requester?->name ?? 'Pemohon');
                $sppdCostUrl = $this->safeResourceUrl(fn () => SppdCostResource::getUrl('index', panel: 'admin'), $baseUrl . '/admin/sppd-costs');
                $sppdReviewUrl = $this->safeResourceUrl(fn () => SppdResource::getUrl('review', ['record' => $doc], panel: 'admin'), $baseUrl . '/admin/sppds');

                $sppdAgenda = $doc->assignment_purpose ?: ($doc->businessTrip?->memo?->agenda ?: ($doc->businessTrip?->memo?->title ?: $doc->businessTrip?->activity_name));

                $notifiedUserIds = [];
                if ($this->isNotifiableUser($recipientUser, $notifiedUserIds)) {
                    $notifiedUserIds[] = $recipientUser->id;
                    $recipientUser->notify(new ApprovalStatusNotification(
                        event: 'approved',
                        documentTypeLabel: 'SPPD',
                        documentTitle: (string) ($doc->sppd_number ?? ''),
                        requesterName: $recipientName,
                        notes: $notes,
                        actionUrl: $sppdReviewUrl,
                        details: array_filter([
                            'Agenda' => $sppdAgenda,
                            'Nama Pegawai' => $doc->employee?->name,
                            'Tujuan Perjalanan' => $doc->destination_location,
                            'Jadwal Perjalanan' => ($doc->departure_date && $doc->return_date)
                                ? $doc->departure_date->format('d/m/Y') . ' s.d. ' . $doc->return_date->format('d/m/Y')
                                : null,
                        ]),
                        secondaryActionText: 'Sesuaikan Biaya SPPD',
                        secondaryActionUrl: $sppdCostUrl,
                    ));
                }

                return;
            }

            $requesterEmployee = $request->requester;
            $requesterName = $requesterEmployee?->name ?? 'Pemohon';
            $notifiedUserIds = [];

            $isAssignedEmployeeAlreadyApprovedCost = $doc instanceof SppdCost
                && $requesterEmployee
                && (string) $requesterEmployee->id === (string) $doc->sppd?->employee_id
                && $this->hasEmployeeApprovedSppdCost($doc);

            if ($requesterEmployee && ! $isAssignedEmployeeAlreadyApprovedCost && ! $requesterEmployee->isBusinessDivisionHead() && ! $requesterEmployee->isContractManager()) {
                $requesterUser = $requesterEmployee->user;
                if ($this->isNotifiableUser($requesterUser, $notifiedUserIds)) {
                    $notifiedUserIds[] = $requesterUser->id;
                    $sppdFormUrl = ($event === 'approved' && $request->document instanceof Memo)
                        ? $this->safeResourceUrl(fn () => SppdResource::getUrl('index', panel: 'admin'), $baseUrl . '/admin/sppds')
                        : null;

                    $requesterUser->notify(new ApprovalStatusNotification(
                        event: $event,
                        documentTypeLabel: $typeLabel,
                        documentTitle: $title,
                        requesterName: $requesterName,
                        notes: $notes,
                        actionUrl: $actionUrl,
                        details: $details,
                        secondaryActionText: $sppdFormUrl ? 'Lengkapi Formulir' : null,
                        secondaryActionUrl: $sppdFormUrl,
                    ));
                }
            }

            if ($event === 'approved') {
                foreach ($this->resolveAssignedUsers($request) as $assignedUser) {
                    if (! $this->isNotifiableUser($assignedUser, $notifiedUserIds)) {
                        continue;
                    }

                    $notifiedUserIds[] = $assignedUser->id;
                    $assignedUser->notify(new ApprovalStatusNotification(
                        event: 'assigned',
                        documentTypeLabel: $typeLabel,
                        documentTitle: $title,
                        requesterName: $requesterName,
                        notes: null,
                        actionUrl: $actionUrl,
                        details: $details,
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to queue approval result notification: ' . $e->getMessage(), [
                'approval_request_id' => $request->id,
                'event' => $event,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $notifiedUserIds
     */
    protected function isNotifiableUser(?User $user, array $notifiedUserIds): bool
    {
        if (! $user || in_array($user->id, $notifiedUserIds, true)) {
            return false;
        }

        return (bool) filter_var($user->email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Resolve employees directly assigned to the document on the approval flow.
     *
     * @return array<int, User>
     */
    protected function resolveAssignedUsers(ApprovalRequest $request): array
    {
        $doc = $request->document;
        $users = [];

        if ($doc instanceof SppdCost) {
            if ($this->hasEmployeeApprovedSppdCost($doc)) {
                return $users;
            }
            $employee = $doc->sppd?->employee;
            if ($employee && ! $employee->isBusinessDivisionHead() && ! $employee->isContractManager() && $employee->user) {
                $users[] = $employee->user;
            }
        }

        return $users;
    }

    protected function hasEmployeeApprovedSppdCost(SppdCost $cost): bool
    {
        return \App\Models\DocumentSignature::where('document_type', SppdCost::class)
            ->where('document_id', $cost->id)
            ->where('role_type', 'requester')
            ->exists();
    }

    /**
     * @return array{0: string, 1: string, 2: ?string, 3: array<string, string>}
     */
    protected function resolveDocumentSummary(
        ApprovalRequest $request,
        string $event = 'submitted',
        ?Employee $approverEmployee = null,
        ?string $stepResolverClass = null,
    ): array {
        $doc = $request->document;
        $baseUrl = rtrim((string) config('app.url'), '/');

        if ($doc instanceof Memo) {
            $participantCount = is_array($doc->participants) ? count($doc->participants) : 0;
            $memoUrl = $event === 'approved'
                ? $this->safeResourceUrl(fn () => route('memos.print', $doc), $baseUrl)
                : $this->safeResourceUrl(fn () => MemoResource::getUrl('review', ['record' => $doc, 'from' => 'approvals'], panel: 'admin'), $baseUrl);

            return [
                'Memo',
                (string) ($doc->nomor_memo ?? ''),
                $memoUrl,
                array_filter([
                    'Agenda' => $doc->agenda ?: $doc->title,
                    'Tanggal Memo' => $doc->date?->format('d/m/Y'),
                    'Jumlah Peserta' => $participantCount > 0 ? "{$participantCount} orang" : null,
                ]),
            ];
        }

        if ($doc instanceof Sppd) {
            $doc->loadMissing('businessTrip.memo');
            $sppdGroup = $doc->business_trip_id
                ? Sppd::with(['employee.manager', 'employee.user'])->where('business_trip_id', $doc->business_trip_id)->get()
                : collect([$doc->loadMissing(['employee.manager', 'employee.user'])]);

            if ($event === 'submitted' && $approverEmployee) {
                $resolver = new ApprovalResolver();
                $scopeResolver = match ($stepResolverClass) {
                    SupervisorAuthorityResolver::class => new SupervisorAuthorityResolver(),
                    ManagerAuthorityResolver::class => new ManagerAuthorityResolver(),
                    default => null,
                };

                $sppdGroup = $sppdGroup->filter(function (Sppd $item) use ($resolver, $scopeResolver, $approverEmployee, $stepResolverClass): bool {
                    $itemRequest = $item->approvalRequests()
                        ->with(['requester', 'document', 'steps.policyStep'])
                        ->latest('id')
                        ->first();

                    if ($itemRequest) {
                        if ($itemRequest->status !== 'pending') {
                            return false;
                        }

                        if ($stepResolverClass && $itemRequest->currentStep()?->policyStep?->resolver_class !== $stepResolverClass) {
                            return false;
                        }

                        return $resolver->canApprove($itemRequest, $approverEmployee);
                    }

                    if (! $scopeResolver || ! $item->employee) {
                        return false;
                    }

                    $probe = new ApprovalRequest([
                        'document_type' => Sppd::class,
                        'document_id' => $item->id,
                        'requester_employee_id' => $item->employee_id,
                    ]);
                    $probe->setRelation('requester', $item->employee);
                    $probe->setRelation('document', $item);

                    return $scopeResolver->hasAuthority($probe, $approverEmployee);
                })->values();
            }

            $employeeNames = $sppdGroup
                ->map(fn (Sppd $item) => $item->employee?->name)
                ->filter()
                ->unique()
                ->values();

            $dateRange = ($doc->departure_date && $doc->return_date)
                ? $doc->departure_date->format('d/m/Y') . ' s.d. ' . $doc->return_date->format('d/m/Y')
                : null;

            $sppdAgenda = $doc->assignment_purpose ?: ($doc->businessTrip?->memo?->agenda ?: ($doc->businessTrip?->memo?->title ?: $doc->businessTrip?->activity_name));

            return [
                'SPPD',
                (string) ($doc->sppd_number ?? ''),
                $this->safeResourceUrl(fn () => SppdApprovalResource::getUrl('index'), $baseUrl),
                array_filter([
                    'Agenda' => $sppdAgenda,
                    'Tujuan Perjalanan' => $doc->destination_location,
                    'Jadwal Perjalanan' => $dateRange,
                    'Jumlah Pegawai' => $employeeNames->count() . ' orang',
                    'Nama Pegawai' => $employeeNames->implode(', '),
                ]),
            ];
        }

        if ($doc instanceof SppdCost) {
            $doc->loadMissing('sppd.employee', 'sppd.businessTrip.memo');
            $sppd = $doc->sppd;
            $memo = $sppd?->businessTrip?->memo;
            $agenda = $memo?->agenda ?: ($memo?->title ?: $sppd?->businessTrip?->activity_name);
            $dateRange = ($sppd?->departure_date && $sppd?->return_date)
                ? $sppd->departure_date->format('d/m/Y') . ' s.d. ' . $sppd->return_date->format('d/m/Y')
                : null;

            $costGroup = ($sppd?->business_trip_id && $event === 'submitted')
                ? SppdCost::with('sppd.employee')
                    ->whereHas('sppd', fn ($q) => $q->where('business_trip_id', $sppd->business_trip_id))
                    ->get()
                : collect([$doc]);

            $employeeSummaries = $costGroup->map(function (SppdCost $c): ?string {
                $empName = $c->sppd?->employee?->name;
                if (! $empName) {
                    return null;
                }

                return $empName . ' (Rp ' . number_format((float) ($c->grand_total ?: $c->total_cost), 0, ',', '.') . ')';
            })->filter()->values();

            $totalCombined = $costGroup->sum(fn (SppdCost $c): float => (float) ($c->grand_total ?: $c->total_cost));

            $assignedUrl = $sppd
                ? $this->safeResourceUrl(fn () => \App\Filament\Admin\Resources\SppdCostResource::getUrl('view', ['record' => $sppd], panel: 'admin'), $baseUrl)
                : $this->safeResourceUrl(fn () => SppdCostApprovalResource::getUrl('index', panel: 'admin'), $baseUrl);

            return [
                'Biaya SPPD',
                (string) ($sppd?->sppd_number ?? ''),
                $event === 'assigned'
                    ? $assignedUrl
                    : $this->safeResourceUrl(fn () => SppdCostApprovalResource::getUrl('index', panel: 'admin'), $baseUrl),
                array_filter([
                    'Agenda' => $agenda,
                    'Jumlah Pegawai' => $employeeSummaries->count() > 1 ? $employeeSummaries->count() . ' orang' : null,
                    'Pegawai' => $employeeSummaries->count() > 1
                        ? $employeeSummaries->implode(', ')
                        : $sppd?->employee?->name,
                    'Tujuan Perjalanan' => $sppd?->destination_location,
                    'Jadwal Perjalanan' => $dateRange,
                    'Total Biaya' => 'Rp ' . number_format($totalCombined, 0, ',', '.'),
                ]),
            ];
        }

        if ($doc instanceof TransportAccommodationRecap) {
            return [
                'Rekap Tiket & Akomodasi',
                (string) ($doc->recap_number ?? ''),
                $this->safeResourceUrl(fn () => TransportAccommodationApprovalResource::getUrl('index'), $baseUrl),
                array_filter([
                    'Nama Pekerjaan' => $doc->work_name,
                    'Total Tagihan' => 'Rp ' . number_format((float) $doc->total_amount, 0, ',', '.'),
                ]),
            ];
        }

        if ($doc instanceof OfficialTravelRecap) {
            return [
                'Rekap Perjalanan Dinas',
                (string) ($doc->recap_number ?? ''),
                $this->safeResourceUrl(fn () => OfficialTravelApprovalResource::getUrl('index'), $baseUrl),
                array_filter([
                    'Nama Pekerjaan' => $doc->work_name,
                    'Total Tagihan' => 'Rp ' . number_format((float) ($doc->grand_total ?: $doc->total_work_cost), 0, ',', '.'),
                ]),
            ];
        }

        if ($doc instanceof OvertimeRecap) {
            return [
                'Rekap Biaya Lembur',
                (string) ($doc->recap_number ?? ''),
                $this->safeResourceUrl(fn () => OvertimeRecapApprovalResource::getUrl('index'), $baseUrl),
                array_filter([
                    'Nama Pekerjaan' => $doc->work_name,
                    'Periode' => $doc->period_label,
                    'Total Tagihan' => 'Rp ' . number_format((float) $doc->grand_total, 0, ',', '.'),
                ]),
            ];
        }

        if ($doc instanceof Reimbursement) {
            return [
                'Reimbursement',
                (string) ($doc->reimbursement_number ?? ''),
                $baseUrl ?: null,
                [],
            ];
        }

        if ($doc instanceof OvertimeOrder) {
            $doc->loadMissing('employee');
            $isReportStage = $doc->status === 'report_pending' || $doc->report_status === 'pending' || $doc->report_status === 'approved';
            $stageLabel = $isReportStage ? 'Pertanggungjawaban Kerja Lembur' : 'Surat Perintah Kerja Lembur';

            return [
                $stageLabel,
                (string) ($doc->overtime_number ?? ''),
                $event === 'approved'
                    ? $this->safeResourceUrl(fn () => route('overtimes.print', $doc), $baseUrl)
                    : $this->safeResourceUrl(fn () => \App\Filament\Admin\Resources\OvertimeOrderResource::getUrl('view', ['record' => $doc, 'from' => 'approvals'], panel: 'admin'), $baseUrl),
                array_filter([
                    'Pegawai' => $doc->employee?->name,
                    'Satuan Kerja' => $doc->satuan_kerja,
                    'Tanggal Lembur' => $doc->overtime_date?->format('d/m/Y'),
                    'Jam Lembur' => ($doc->start_time && $doc->end_time) ? "{$doc->start_time} s/d {$doc->end_time}" : null,
                    'Jenis Kerja Lembur' => $doc->overtime_type,
                    'Uraian / Hasil' => $isReportStage ? ($doc->actual_result ?: $doc->work_description) : $doc->work_description,
                ]),
            ];
        }

        return [
            'Dokumen',
            "#{$request->document_id}",
            $baseUrl ?: null,
            [],
        ];
    }

    protected function resolveBusinessTripId(ApprovalRequest $request): ?string
    {
        $doc = $request->document;

        if ($doc instanceof Sppd) {
            return $doc->business_trip_id ? (string) $doc->business_trip_id : null;
        }

        if ($doc instanceof SppdCost) {
            $doc->loadMissing('sppd');

            return $doc->sppd?->business_trip_id ? (string) $doc->sppd->business_trip_id : null;
        }

        return null;
    }

    protected function resolvePendingRequesterName(ApprovalRequest $request, ?int $stepOrder): string
    {
        $doc = $request->document;

        if ($doc instanceof Sppd) {
            if ($stepOrder === 1 && auth()->check()) {
                $authUser = auth()->user();

                return $authUser->employee?->name ?? $authUser->name ?? 'Pemohon';
            }

            $submitLog = SppdLog::with('deletedByUser.employee')
                ->where('sppd_id', $doc->id)
                ->where('action', 'submitted')
                ->latest('id')
                ->first();

            if ($submitLog?->deletedByUser) {
                return $submitLog->deletedByUser->employee?->name ?? $submitLog->deletedByUser->name ?? 'Pemohon';
            }

            $doc->loadMissing('businessTrip.memo.creator');
            if ($doc->businessTrip?->memo?->creator) {
                return $doc->businessTrip->memo->creator->name;
            }
        }

        return $request->requester?->name ?? 'Pemohon';
    }

    protected function safeResourceUrl(callable $resolver, string $fallback): ?string
    {
        try {
            return $resolver();
        } catch (\Throwable) {
            return $fallback ?: null;
        }
    }
}
