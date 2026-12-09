<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Pages\SignatureSettingsPage;
use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Filament\Admin\Resources\SppdCostResource;
use App\Filament\Admin\Resources\SppdResource;
use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\OvertimeOrder;
use App\Models\Sppd;
use App\Models\SppdCost;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StaffOverviewWidget extends BaseWidget
{
    use AppliesDashboardFilters;

    protected static ?string $pollingInterval = '30s';
    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        return ! $user->hasAnyRole(['Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    protected function getStats(): array
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;

        if (! $employee) {
            return [];
        }

        $scope = $this->resolveDashboardScope();

        // 1. SPPD Saya
        $sppdQuery = Sppd::where('employee_id', $employee->id);
        $this->applyPeriodFilter($sppdQuery, 'created_at', $scope);
        $totalSppd = (clone $sppdQuery)->count();
        $approvedSppd = (clone $sppdQuery)->where('status', 'approved')->count();
        $draftSppd = (clone $sppdQuery)->where('status', 'draft')->count();
        $pendingSppd = (clone $sppdQuery)->where('status', 'pending')->count();

        // 2. Biaya SPPD Saya
        $costQuery = SppdCost::whereHas('sppd', fn ($q) => $q->where('employee_id', $employee->id));
        $this->applyPeriodFilter($costQuery, 'created_at', $scope);
        $totalCostDocs = (clone $costQuery)->count();
        $pendingCostDocs = (clone $costQuery)->where('status', 'pending')->count();
        $approvedCostAmount = (float) (clone $costQuery)->where('status', 'approved')->sum('total_cost');

        // 3. Lembur Saya (SPKL) & Klaim Lembur Saya
        $otQuery = OvertimeOrder::where('employee_id', $employee->id);
        $this->applyPeriodFilter($otQuery, 'overtime_date', $scope);
        $totalOvertime = (clone $otQuery)->count();
        $awaitingReportOt = (clone $otQuery)->where('status', 'command_approved')->count();
        $approvedOtQuery = (clone $otQuery)->where('status', 'approved');
        $approvedOvertimeCount = (clone $approvedOtQuery)->count();
        $approvedOvertimeHours = (float) (clone $approvedOtQuery)->sum('actual_hours');
        $approvedOvertimePay = (float) (clone $approvedOtQuery)->sum('overtime_pay');
        $pendingReportOt = (clone $otQuery)->where('status', 'report_pending')->count();

        // 4. Status Tanda Tangan
        $hasSignature = $user->hasConfiguredSignature();

        return [
            Stat::make('SPPD Saya', $totalSppd)
                ->description($draftSppd > 0
                    ? "{$draftSppd} Draf perlu dilengkapi • {$pendingSppd} Proses"
                    : "{$approvedSppd} Disetujui • {$pendingSppd} Proses")
                ->descriptionIcon($draftSppd > 0 ? 'heroicon-m-exclamation-circle' : 'heroicon-m-paper-airplane')
                ->color($draftSppd > 0 ? 'warning' : 'info')
                ->url(SppdResource::canViewAny() ? SppdResource::getUrl('index') : null),

            Stat::make('Biaya SPPD Saya', $totalCostDocs)
                ->description($pendingCostDocs > 0
                    ? "{$pendingCostDocs} Menunggu persetujuan Anda"
                    : 'Total disetujui: Rp ' . number_format($approvedCostAmount, 0, ',', '.'))
                ->descriptionIcon($pendingCostDocs > 0 ? 'heroicon-m-clock' : 'heroicon-m-banknotes')
                ->color($pendingCostDocs > 0 ? 'warning' : 'success')
                ->url(SppdCostResource::canViewAny() ? SppdCostResource::getUrl('index') : null),

            Stat::make('Kerja Lembur (SPKL)', $totalOvertime)
                ->description($awaitingReportOt > 0
                    ? "{$awaitingReportOt} Perlu isi pertanggungjawaban"
                    : 'Nilai disetujui: Rp ' . number_format(round($approvedOvertimePay, 0), 0, ',', '.'))
                ->descriptionIcon($awaitingReportOt > 0 ? 'heroicon-m-pencil-square' : 'heroicon-m-clock')
                ->color($awaitingReportOt > 0 ? 'warning' : 'primary')
                ->url(OvertimeOrderResource::canViewAny() ? OvertimeOrderResource::getUrl('index') : null),

            Stat::make('Klaim Lembur Saya', 'Rp ' . number_format(round($approvedOvertimePay, 0), 0, ',', '.'))
                ->description(
                    "{$approvedOvertimeCount} SPKL disetujui • "
                    . number_format($approvedOvertimeHours, 1)
                    . ' jam'
                    . ($pendingReportOt > 0 ? " • {$pendingReportOt} menunggu acc" : '')
                    . " ({$scope['periodLabel']})"
                )
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success')
                ->url(OvertimeOrderResource::canViewAny() ? OvertimeOrderResource::getUrl('index') : null),

            Stat::make('Tanda Tangan Digital', $hasSignature ? 'Aktif' : 'Belum Diatur')
                ->description($hasSignature
                    ? 'Metode: ' . $user->getSignatureMethodLabel()
                    : 'Klik untuk mengatur tanda tangan digital')
                ->descriptionIcon($hasSignature ? 'heroicon-m-check-badge' : 'heroicon-m-identification')
                ->color($hasSignature ? 'success' : 'danger')
                ->url(SignatureSettingsPage::canAccess() ? SignatureSettingsPage::getUrl() : null),
        ];
    }
}
