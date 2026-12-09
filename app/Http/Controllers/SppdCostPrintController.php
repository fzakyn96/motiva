<?php

namespace App\Http\Controllers;

use App\Models\SppdCost;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class SppdCostPrintController extends Controller
{
    public function __invoke(SppdCost $sppdCost, bool $bypassAuth = false)
    {
        $cost = $sppdCost;
        $cost->load([
            'sppd.employee.position',
            'sppd.employee.department',
            'sppd.employee.manager.position',
            'sppd.businessTrip.memo.creator.manager.position',
            'sppd.businessTrip.memo.creator.position',
        ]);

        $sppd = $cost->sppd;

        if (! $bypassAuth) {
            $user = auth()->user();
            if (! $user) {
                abort(401);
            }
            if (! $user->hasRole(['Superadmin', 'Admin', 'HR', 'Manager', 'Division Head']) && (string) $sppd?->employee?->user_id !== (string) $user->id) {
                abort(403, 'Akses formulir biaya SPPD tidak diizinkan.');
            }
            if ($user->hasRole('HR') && ! $user->hasAnyRole(['Superadmin', 'Admin']) && $user->employee?->work_area_id) {
                if ($sppd?->employee?->work_area_id && (string) $sppd->employee->work_area_id !== (string) $user->employee->work_area_id) {
                    abort(403, 'Akses formulir biaya SPPD area kerja lain tidak diizinkan.');
                }
            }
        }

        // Pejabat yang memberi perintah selalu Manajer
        $signer = $sppd?->resolveAuthorizingManager();

        $signerName = $signer?->name ?? '____________________';
        $signerPosition = $signer?->position?->name ?? 'Manajer';

        $sigService = app(\App\Services\Signature\SignatureService::class);
        $hasCostSignature = \App\Models\DocumentSignature::where('document_type', SppdCost::class)
            ->where('document_id', $cost->id)
            ->where('role_type', 'manager')
            ->exists();
        $signerSignatureRender = $sigService->resolveRenderData(
            $cost,
            $signer,
            'manager',
            $hasCostSignature || $cost->status === 'approved'
        );
        $hasEmployeeCostSignature = \App\Models\DocumentSignature::where('document_type', SppdCost::class)
            ->where('document_id', $cost->id)
            ->where('role_type', 'requester')
            ->exists();
        $employeeSignatureRender = $sigService->resolveRenderData(
            $cost,
            $sppd?->employee,
            'requester',
            $hasEmployeeCostSignature
        );

        $evidenceItems = [];
        $evidenceSummary = [];
        $evidenceGroups = [];

        $componentEvidences = is_array($cost->component_evidences) ? $cost->component_evidences : [];
        foreach (\App\Models\SppdCost::evidenceComponents() as $key => $meta) {
            $paths = $componentEvidences[$key] ?? [];
            if (! is_array($paths)) {
                continue;
            }
            $validPaths = array_values(array_filter($paths, fn ($p): bool => is_string($p) && $p !== ''));
            if (empty($validPaths)) {
                continue;
            }
            $groupLabel = "{$meta['group']} — {$meta['label']}";
            $evidenceGroups[$groupLabel] = $validPaths;
            $evidenceSummary[] = [
                'group' => $meta['group'],
                'label' => $meta['label'],
                'count' => count($validPaths),
                'filenames' => array_map(fn ($p): string => basename($p), $validPaths),
            ];
        }

        foreach ([
            'Biaya Umum SPPD (Legacy)' => $cost->general_evidence ?? [],
            'Biaya Transportasi (Legacy)' => $cost->transport_evidence ?? [],
            'Biaya Harian / Hotel (Legacy)' => $cost->per_diem_evidence ?? [],
            'Biaya Lain-Lain (Legacy)' => $cost->other_evidence ?? [],
        ] as $legacyLabel => $legacyPaths) {
            if (! is_array($legacyPaths)) {
                continue;
            }
            $validLegacy = array_values(array_filter($legacyPaths, fn ($p): bool => is_string($p) && $p !== ''));
            if (empty($validLegacy)) {
                continue;
            }
            $evidenceGroups[$legacyLabel] = $validLegacy;
            $evidenceSummary[] = [
                'group' => 'Lampiran Legacy',
                'label' => $legacyLabel,
                'count' => count($validLegacy),
                'filenames' => array_map(fn ($p): string => basename($p), $validLegacy),
            ];
        }

        $disk = Storage::disk('public');
        foreach ($evidenceGroups as $groupLabel => $paths) {
            if (! is_array($paths)) {
                continue;
            }
            foreach ($paths as $path) {
                if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
                    continue;
                }
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $filename = basename($path);
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $mime = match ($ext) {
                        'png' => 'image/png',
                        'webp' => 'image/webp',
                        default => 'image/jpeg',
                    };
                    $dataUri = 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
                    $evidenceItems[] = [
                        'type' => 'image',
                        'group' => $groupLabel,
                        'filename' => $filename,
                        'data_uri' => $dataUri,
                    ];
                } else {
                    $pdfPages = $this->renderPdfPagesToDataUris($disk->path($path));
                    if (! empty($pdfPages)) {
                        $totalPages = count($pdfPages);
                        foreach ($pdfPages as $index => $dataUri) {
                            $pageNumber = $index + 1;
                            $evidenceItems[] = [
                                'type' => 'image',
                                'group' => $groupLabel,
                                'filename' => $filename,
                                'page_label' => $totalPages > 1 ? "Halaman {$pageNumber}/{$totalPages}" : null,
                                'data_uri' => $dataUri,
                            ];
                        }
                    } else {
                        $evidenceItems[] = [
                            'type' => 'pdf',
                            'group' => $groupLabel,
                            'filename' => $filename,
                            'size_kb' => round($disk->size($path) / 1024, 1),
                        ];
                    }
                }
            }
        }

        $pdf = Pdf::loadView('sppd-costs.print', compact(
            'cost',
            'sppd',
            'signer',
            'signerName',
            'signerPosition',
            'signerSignatureRender',
            'employeeSignatureRender',
            'evidenceSummary',
            'evidenceItems'
        ));
        $pdf->setPaper('a4', 'portrait');

        $cleanNumber = str_replace(['/', '\\'], '-', $sppd->sppd_number ?? (string) $cost->id);
        $filename = "Biaya-SPPD-{$cleanNumber}.pdf";

        return $pdf->stream($filename);
    }

    /**
     * Render each page of a PDF file into PNG data URIs using pdftoppm.
     *
     * @return list<string>
     */
    protected function renderPdfPagesToDataUris(string $pdfPath): array
    {
        if (! is_file($pdfPath)) {
            return [];
        }

        $tempDir = sys_get_temp_dir() . '/motiva_pdf_' . bin2hex(random_bytes(8));
        if (! @mkdir($tempDir, 0755, true) && ! is_dir($tempDir)) {
            return [];
        }

        try {
            $outputPrefix = $tempDir . '/page';
            $process = new Process(['pdftoppm', '-png', '-r', '150', $pdfPath, $outputPrefix]);
            $process->setTimeout(30);
            $process->run();

            if (! $process->isSuccessful()) {
                return [];
            }

            $files = glob($outputPrefix . '-*.png') ?: [];
            natsort($files);

            $dataUris = [];
            foreach ($files as $file) {
                $content = @file_get_contents($file);
                if ($content !== false && $content !== '') {
                    $dataUris[] = 'data:image/png;base64,' . base64_encode($content);
                }
            }

            return $dataUris;
        } catch (\Throwable) {
            return [];
        } finally {
            foreach (glob($tempDir . '/*') ?: [] as $tmpFile) {
                @unlink($tmpFile);
            }
            @rmdir($tempDir);
        }
    }
}
