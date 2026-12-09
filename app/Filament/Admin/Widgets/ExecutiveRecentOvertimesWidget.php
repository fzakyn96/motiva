<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Filament\Admin\Widgets\Concerns\AppliesDashboardFilters;
use App\Models\OvertimeOrder;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutiveRecentOvertimesWidget extends BaseWidget
{
    use AppliesDashboardFilters;

    protected static ?string $heading = 'Daftar Kerja Lembur (SPKL) Terbaru';
    protected static ?int $sort = 7;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    public function table(Table $table): Table
    {
        $scope = $this->resolveDashboardScope();
        $workAreaId = $scope['workAreaId'];
        $isAllAccess = $scope['isAllAccess'];
        $employee = $scope['employee'];

        $query = OvertimeOrder::query()
            ->with(['employee.position', 'employee.workArea'])
            ->latest('overtime_date')
            ->latest('id');

        if ($workAreaId) {
            $query->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $workAreaId));
        } elseif (! $isAllAccess && $employee) {
            $query->whereHas('employee', fn (Builder $eq) => $eq->where('department_id', $employee->department_id)->orWhere('manager_id', $employee->id)->orWhere('id', $employee->id));
        }

        $this->applyPeriodFilter($query, 'overtime_date', $scope);

        return $table
            ->query($query)
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('employee.name')
                        ->label('Pegawai')
                        ->weight('bold')
                        ->description(fn (OvertimeOrder $record): string => ($record->employee?->workArea?->name ?? '-') . ' • ' . ($record->employee?->position?->name ?? '-')),
                    Tables\Columns\TextColumn::make('overtime_number')
                        ->label('Nomor SPKL')
                        ->badge()
                        ->color('info')
                        ->placeholder('Menunggu Persetujuan')
                        ->grow(false),
                    Tables\Columns\TextColumn::make('overtime_pay')
                        ->label('Nilai Lembur')
                        ->badge()
                        ->color('success')
                        ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format(round((float) $state, 0), 0, ',', '.') : '-')
                        ->grow(false),
                    Tables\Columns\TextColumn::make('status')
                        ->label('Status')
                        ->badge()
                        ->grow(false)
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'draft' => 'Draf (Belum Diajukan)',
                            'command_pending' => 'Menunggu Perintah Manajer',
                            'command_approved' => 'Menunggu Pertanggungjawaban',
                            'report_pending' => 'Menunggu Pengesahan Manajer',
                            'approved' => 'Disetujui',
                            'rejected' => 'Ditolak',
                            default => ucfirst($state),
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'draft' => 'gray',
                            'command_pending', 'report_pending' => 'warning',
                            'command_approved' => 'info',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'gray',
                        }),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2, 'md' => 3])
                        ->schema([
                            Tables\Columns\TextColumn::make('overtime_date')
                                ->description('Tanggal Lembur', position: 'above')
                                ->date('d M Y'),
                            Tables\Columns\TextColumn::make('work_mode')
                                ->description('Pola Kerja', position: 'above')
                                ->badge()
                                ->formatStateUsing(fn (?string $state): string => $state === 'shift' ? 'Shift' : 'Non-Shift'),
                            Tables\Columns\TextColumn::make('actual_hours')
                                ->description('Durasi Lembur', position: 'above')
                                ->state(function (OvertimeOrder $record): string {
                                    if ($record->actual_hours !== null && (float) $record->actual_hours > 0) {
                                        return number_format((float) $record->actual_hours, 1) . ' jam';
                                    }

                                    return $record->planned_hours !== null
                                        ? 'Est. ' . number_format((float) $record->planned_hours, 1) . ' jam'
                                        : '-';
                                }),
                        ]),
                ])->collapsible(),
            ])
            ->actions([
                Tables\Actions\Action::make('view')
                    ->label('Lihat')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->visible(fn (OvertimeOrder $record): bool => OvertimeOrderResource::canView($record))
                    ->url(fn (OvertimeOrder $record): string => OvertimeOrderResource::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('Belum Ada Data Kerja Lembur')
            ->emptyStateDescription('Tidak ada SPKL pada area kerja dan periode yang dipilih.')
            ->paginated([5, 10]);
    }
}
