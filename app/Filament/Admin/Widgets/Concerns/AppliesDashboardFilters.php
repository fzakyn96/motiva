<?php

namespace App\Filament\Admin\Widgets\Concerns;

use App\Models\Employee;
use App\Models\WorkArea;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Database\Eloquent\Builder;

trait AppliesDashboardFilters
{
    use InteractsWithPageFilters;

    /**
     * @return array{
     *     user: ?\App\Models\User,
     *     employee: ?Employee,
     *     isAllAccess: bool,
     *     isHrOrAdmin: bool,
     *     isDivisionHeadOnly: bool,
     *     isSupervisorOnly: bool,
     *     isManager: bool,
     *     workAreaId: ?int,
     *     workAreaName: ?string,
     *     periodScope: string,
     *     periodMonth: int,
     *     periodYear: int,
     *     periodLabel: string
     * }
     */
    protected function resolveDashboardScope(): array
    {
        /** @var \App\Models\User|null $user */
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;
        $isBusinessDivisionHead = (bool) $employee?->isBusinessDivisionHead();
        $isHrOrAdmin = $user && $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
        $isAllAccess = ! $user
            || $user->hasAnyRole(['Superadmin', 'Admin', 'Division Head'])
            || $isBusinessDivisionHead
            || ($user->hasRole('HR') && ! $employee?->work_area_id);
        $isDivisionHeadOnly = (($user?->hasRole('Division Head') ?? false) || $isBusinessDivisionHead) && ! $isHrOrAdmin;
        $isSupervisorOnly = ($user?->hasRole('Supervisor') ?? false) && ! $user?->hasAnyRole(['Manager', 'Division Head', 'Superadmin', 'Admin', 'HR']);
        $isManager = ($user?->hasRole('Manager') ?? false) && ! $isBusinessDivisionHead;

        $filters = is_array($this->filters ?? null) ? $this->filters : [];
        $periodScope = in_array($filters['period_scope'] ?? 'all', ['all', 'month', 'year'], true)
            ? (string) ($filters['period_scope'] ?? 'all')
            : 'all';
        $periodMonth = max(1, min(12, (int) ($filters['period_month'] ?? now()->month)));
        $periodYear = max(2020, min(2040, (int) ($filters['period_year'] ?? now()->year)));

        $selectedWorkAreaId = $isAllAccess && ! empty($filters['work_area_id'])
            ? (string) $filters['work_area_id']
            : (! $isAllAccess && $employee?->work_area_id ? (string) $employee->work_area_id : null);

        $workAreaName = $selectedWorkAreaId ? WorkArea::where('id', $selectedWorkAreaId)->value('name') : null;

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $periodLabel = match ($periodScope) {
            'month' => ($months[$periodMonth] ?? $periodMonth) . ' ' . $periodYear,
            'year' => 'Tahun ' . $periodYear,
            default => 'Semua Periode',
        };

        return [
            'user' => $user,
            'employee' => $employee,
            'isAllAccess' => $isAllAccess,
            'isHrOrAdmin' => (bool) $isHrOrAdmin,
            'isDivisionHeadOnly' => $isDivisionHeadOnly,
            'isSupervisorOnly' => $isSupervisorOnly,
            'isManager' => $isManager,
            'workAreaId' => $selectedWorkAreaId,
            'workAreaName' => $workAreaName,
            'periodScope' => $periodScope,
            'periodMonth' => $periodMonth,
            'periodYear' => $periodYear,
            'periodLabel' => $periodLabel,
        ];
    }

    protected function applyPeriodFilter(Builder $query, string $column, array $scope): Builder
    {
        if ($scope['periodScope'] === 'month') {
            return $query->whereYear($column, $scope['periodYear'])
                ->whereMonth($column, $scope['periodMonth']);
        }

        if ($scope['periodScope'] === 'year') {
            return $query->whereYear($column, $scope['periodYear']);
        }

        return $query;
    }

    /**
     * Bucket items into period labels & summed values matching the active dashboard period filter.
     *
     * @param  iterable<int, mixed>  $items
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    protected function buildPeriodSeries(array $scope, iterable $items, callable $dateResolver, callable $amountResolver): array
    {
        $buckets = [];
        $year = $scope['periodScope'] !== 'all' ? $scope['periodYear'] : (int) now()->year;

        if ($scope['periodScope'] === 'month') {
            for ($w = 1; $w <= 5; $w++) {
                $buckets[(string) $w] = [
                    'label' => "Minggu {$w}",
                    'value' => 0.0,
                ];
            }
        } elseif ($scope['periodScope'] === 'year') {
            for ($m = 1; $m <= 12; $m++) {
                $key = sprintf('%04d-%02d', $year, $m);
                $buckets[$key] = [
                    'label' => \Carbon\Carbon::createFromDate($year, $m, 1)->translatedFormat('M Y'),
                    'value' => 0.0,
                ];
            }
        } else {
            for ($i = 5; $i >= 0; $i--) {
                $date = \Carbon\Carbon::now()->subMonths($i);
                $key = $date->format('Y-m');
                $buckets[$key] = [
                    'label' => $date->translatedFormat('M Y'),
                    'value' => 0.0,
                ];
            }
        }

        foreach ($items as $item) {
            $rawDate = $dateResolver($item);
            if (! $rawDate) {
                continue;
            }
            $dt = $rawDate instanceof \Carbon\Carbon ? $rawDate : \Carbon\Carbon::parse($rawDate);
            $k = $scope['periodScope'] === 'month'
                ? (string) min(5, (int) ceil($dt->day / 7))
                : $dt->format('Y-m');
            if (isset($buckets[$k])) {
                $buckets[$k]['value'] += (float) $amountResolver($item);
            }
        }

        return [
            'labels' => array_values(array_map(fn (array $b): string => $b['label'], $buckets)),
            'values' => array_values(array_map(fn (array $b): float => $b['value'], $buckets)),
        ];
    }
}
