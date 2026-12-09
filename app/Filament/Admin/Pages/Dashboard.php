<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\DashboardWelcomeBannerWidget;
use App\Filament\Admin\Widgets\ExecutiveCostSummaryWidget;
use App\Filament\Admin\Widgets\ExecutiveOverviewWidget;
use App\Filament\Admin\Widgets\ExecutivePendingApprovalsWidget;
use App\Filament\Admin\Widgets\ExecutiveRecentOvertimesWidget;
use App\Filament\Admin\Widgets\ExecutiveRecentTripsWidget;
use App\Filament\Admin\Widgets\ExecutiveTransportRecapChartWidget;
use App\Filament\Admin\Widgets\ExecutiveTravelRecapChartWidget;
use App\Filament\Admin\Widgets\StaffOverviewWidget;
use App\Filament\Admin\Widgets\StaffRecentTripsWidget;
use App\Filament\Admin\Widgets\WorkAreaSummaryWidget;
use App\Models\WorkArea;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard';
    protected static ?string $navigationLabel = 'Dashboard';
    protected static ?string $navigationIcon = 'heroicon-o-home';

    public function filtersForm(Form $form): Form
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;

        $isAllAccess = (bool) ($user && (
            $user->hasAnyRole(['Superadmin', 'Admin', 'Division Head'])
            || (bool) $employee?->isBusinessDivisionHead()
            || ($user->hasRole('HR') && ! $employee?->work_area_id)
        ));

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $currentYear = (int) now()->year;
        $years = [];
        for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++) {
            $years[$y] = (string) $y;
        }

        $colSpanFn = [
            'default' => 1,
            'lg' => function (Get $get) use ($isAllAccess): int {
                return match ($get('period_scope') ?? 'all') {
                    'month' => $isAllAccess ? 3 : 4,
                    'year' => $isAllAccess ? 4 : 6,
                    default => $isAllAccess ? 6 : 12,
                };
            },
        ];

        $schema = [
            Select::make('period_scope')
                ->label('Periode')
                ->options([
                    'all' => 'Semua Periode',
                    'month' => 'Bulan Tertentu',
                    'year' => 'Tahun Tertentu',
                ])
                ->default('all')
                ->native(false)
                ->live()
                ->columnSpan($colSpanFn),

            Select::make('period_month')
                ->label('Bulan')
                ->options($months)
                ->default((int) now()->month)
                ->visible(fn (Get $get): bool => ($get('period_scope') ?? 'all') === 'month')
                ->native(false)
                ->columnSpan($colSpanFn),

            Select::make('period_year')
                ->label('Tahun')
                ->options($years)
                ->default($currentYear)
                ->visible(fn (Get $get): bool => ($get('period_scope') ?? 'all') !== 'all')
                ->native(false)
                ->columnSpan($colSpanFn),
        ];

        if ($isAllAccess) {
            $schema[] = Select::make('work_area_id')
                ->label('Area Kerja')
                ->options(WorkArea::orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Semua Area Kerja')
                ->searchable()
                ->preload()
                ->columnSpan($colSpanFn);
        }

        return $form
            ->schema([
                Grid::make(['default' => 1, 'lg' => 12])->schema($schema),
            ])
            ->columns(1);
    }

    public function getSubheading(): ?string
    {
        return 'Pusat pemantauan aktivitas, status persetujuan, dan ringkasan.';
    }

    public function getColumns(): int | string | array
    {
        return [
            'default' => 1,
            'sm' => 1,
            'md' => 2,
            'lg' => 3,
            'xl' => 3,
        ];
    }

    public function getWidgets(): array
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();

        if ($user && $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR'])) {
            return [
                DashboardWelcomeBannerWidget::class,
                ExecutiveOverviewWidget::class,
                WorkAreaSummaryWidget::class,
                ExecutiveCostSummaryWidget::class,
                ExecutiveTravelRecapChartWidget::class,
                ExecutiveTransportRecapChartWidget::class,
                ExecutivePendingApprovalsWidget::class,
                ExecutiveRecentTripsWidget::class,
                ExecutiveRecentOvertimesWidget::class,
            ];
        }

        return [
            DashboardWelcomeBannerWidget::class,
            StaffOverviewWidget::class,
            StaffRecentTripsWidget::class,
        ];
    }
}
