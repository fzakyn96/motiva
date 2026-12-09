<?php

namespace App\Http\Controllers;

use App\Models\OvertimeRecap;
use App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver;
use App\Services\Approval\Resolvers\DivisionHeadAuthorityResolver;
use App\Services\Approval\Resolvers\ManagerAuthorityResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class OvertimeRecapPrintController extends Controller
{
    public function show(OvertimeRecap $recap): Response
    {
        $recap->loadMissing(['items.employee.position', 'department']);
        $signatories = $recap->resolveSignatories();
        $approvalFlags = $this->resolveApprovalFlags($recap);

        $periodLabel = $recap->period_label;

        $pdf = Pdf::loadView('overtimes.recap-print', [
            'recap' => $recap,
            'periodLabel' => $periodLabel,
            'signatories' => $signatories,
            'step0Approved' => $approvalFlags['step0Approved'],
            'step1Approved' => $approvalFlags['step1Approved'],
            'step2Approved' => $approvalFlags['step2Approved'],
            'approvedManagerIds' => $approvalFlags['approvedManagerIds'],
        ])->setPaper('a4', 'landscape');

        $safeFileName = str_replace(['/', '\\'], '-', (string) ($recap->recap_number ?: 'rekap-lembur-' . $recap->id));

        return $pdf->stream("{$safeFileName}.pdf");
    }

    /**
     * @return array{step0Approved: bool, step1Approved: bool, step2Approved: bool, approvedManagerIds: list<string>}
     */
    protected function resolveApprovalFlags(OvertimeRecap $recap): array
    {
        $req = $recap->approvalRequests()->with('steps.policyStep')->latest('id')->first();
        if (! $req) {
            return ['step0Approved' => false, 'step1Approved' => false, 'step2Approved' => false, 'approvedManagerIds' => []];
        }

        $hasBdhStep = $req->steps->contains(fn ($s) => $s->policyStep?->resolver_class === BusinessDivisionHeadAuthorityResolver::class);
        $step0Approved = $hasBdhStep
            ? $req->steps->contains(fn ($s) => $s->status === 'approved' && $s->policyStep?->resolver_class === BusinessDivisionHeadAuthorityResolver::class)
            : true;

        $managerSteps = $req->steps->filter(fn ($s) => $s->policyStep?->resolver_class === ManagerAuthorityResolver::class);
        $step1Approved = $managerSteps->isNotEmpty() && $managerSteps->every(fn ($s) => $s->status === 'approved');
        $approvedManagerIds = $managerSteps
            ->where('status', 'approved')
            ->pluck('approver_employee_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $step2Approved = $req->steps->contains(fn ($s) => $s->status === 'approved' && $s->policyStep?->resolver_class === DivisionHeadAuthorityResolver::class);

        return compact('step0Approved', 'step1Approved', 'step2Approved', 'approvedManagerIds');
    }
}
