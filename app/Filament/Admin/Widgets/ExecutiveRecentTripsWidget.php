<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\SppdApprovalResource;
use App\Filament\Admin\Resources\SppdCostResource;
use App\Filament\Admin\Resources\SppdResource;
use App\Models\Sppd;
use Carbon\Carbon;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveRecentTripsWidget extends BaseWidget
{
    protected static ?string $heading = 'Monitoring Penugasan Perjalanan Dinas Terkini';
    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) return false;
        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    public function table(Table $table): Table
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;
        $isAllAccess = ! $user || $user->hasRole(['Superadmin', 'Admin', 'Division Head']) || (bool) $employee?->isBusinessDivisionHead() || ($user->hasRole('HR') && ! $employee?->work_area_id);
        $canCalculateCost = $user && $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);

        $query = Sppd::query()
            ->with(['employee.position', 'employee.workArea', 'employee.department', 'businessTrip', 'cost'])
            ->latest('id');

        if (SppdApprovalResource::isSupervisorOnly($user) && $employee) {
            $query->whereHas('employee', fn (Builder $q) => SppdApprovalResource::applySupervisorEmployeeFilter($q, $employee));
        } elseif (! $isAllAccess && $employee) {
            $query->whereHas('employee', function (Builder $q) use ($employee) {
                if ($employee->work_area_id) {
                    $q->where('work_area_id', $employee->work_area_id);
                } else {
                    $q->where('department_id', $employee->department_id)
                        ->orWhere('manager_id', $employee->id)
                        ->orWhere('id', $employee->id);
                }
            });
        }

        return $table
            ->query($query)
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('employee.name')
                        ->label('Pegawai')
                        ->weight('bold')
                        ->description(function (Sppd $record) {
                            $pos = $record->employee?->position?->name;
                            $area = $record->employee?->workArea?->name
                                ? ('Area ' . $record->employee->workArea->name)
                                : ($record->employee?->department?->code ?? $record->employee?->department?->name);
                            $parts = array_filter([$pos, $area]);
                            return ! empty($parts) ? implode(' • ', $parts) : '-';
                        }),

                    Tables\Columns\TextColumn::make('destination')
                        ->label('Tujuan Dinas')
                        ->state(fn (Sppd $record) => $record->businessTrip?->destination ?? ($record->destination_location ?? '-'))
                        ->icon('heroicon-o-map-pin'),

                    Tables\Columns\TextColumn::make('cost.total_cost')
                        ->label('Biaya SPPD')
                        ->formatStateUsing(fn ($state) => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : 'Belum dihitung')
                        ->badge()
                        ->color(fn ($state) => $state !== null ? 'success' : 'warning')
                        ->placeholder('Belum dihitung')
                        ->grow(false),

                    Tables\Columns\TextColumn::make('status')
                        ->label('Status')
                        ->badge()
                        ->grow(false)
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'draft' => 'Draf',
                            'pending' => 'Menunggu',
                            'approved' => 'Disetujui',
                            'rejected' => 'Ditolak',
                            default => ucfirst($state),
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'draft' => 'gray',
                            'pending' => 'warning',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2])
                        ->schema([
                            Tables\Columns\TextColumn::make('sppd_number')
                                ->description('Nomor SPPD', position: 'above')
                                ->weight('bold')
                                ->color('primary')
                                ->copyable()
                                ->placeholder('Draf'),

                            Tables\Columns\TextColumn::make('period')
                                ->description('Jadwal Dinas', position: 'above')
                                ->state(function (Sppd $record) {
                                    $start = $record->departure_date ?? ($record->businessTrip?->start_date);
                                    $end = $record->return_date ?? ($record->businessTrip?->end_date);
                                    $startF = $start ? Carbon::parse($start)->format('d/m/Y') : '-';
                                    $endF = $end ? Carbon::parse($end)->format('d/m/Y') : '-';
                                    $days = $record->total_days ?: ($start && $end ? Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1 : 0);
                                    return "{$startF} - {$endF}" . ($days ? " ({$days} Hari)" : '');
                                })
                                ->color('gray'),
                        ]),
                ])->collapsible(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status SPPD')
                    ->options([
                        'draft' => 'Draf',
                        'pending' => 'Menunggu Persetujuan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('calculate_cost')
                    ->label('Hitung Biaya')
                    ->icon('heroicon-o-calculator')
                    ->button()
                    ->size('sm')
                    ->color('warning')
                    ->visible(fn (Sppd $record) => $canCalculateCost && $record->status === 'approved' && ! $record->cost)
                    ->url(fn (Sppd $record) => SppdCostResource::getUrl('calculate', ['record' => $record])),

                Tables\Actions\Action::make('print_sppd')
                    ->label('Cetak')
                    ->icon('heroicon-o-printer')
                    ->button()
                    ->size('sm')
                    ->color('info')
                    ->visible(fn (Sppd $record) => $record->status === 'approved')
                    ->url(fn (Sppd $record) => route('sppds.print', $record))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('view_sppd')
                    ->label('Review')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->url(fn (Sppd $record) => SppdResource::getUrl('review', ['record' => $record])),
            ])
            ->paginated([5, 10]);
    }
}
