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
            ->columns([
                Tables\Columns\TextColumn::make('overtime_number')
                    ->label('Nomor SPKL')
                    ->badge()
                    ->color('info')
                    ->placeholder('Menunggu Persetujuan'),
                Tables\Columns\TextColumn::make('employee.name')
                    ->label('Pegawai')
                    ->weight('bold')
                    ->description(fn (OvertimeOrder $record): string => ($record->employee?->workArea?->name ?? '-') . ' • ' . ($record->employee?->position?->name ?? '-')),
                Tables\Columns\TextColumn::make('overtime_date')
                    ->label('Tanggal')
                    ->date('d M Y'),
                Tables\Columns\TextColumn::make('work_mode')
                    ->label('Pola')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'shift' ? 'Shift' : 'Non-Shift'),
                Tables\Columns\TextColumn::make('actual_hours')
                    ->label('Durasi')
                    ->formatStateUsing(fn ($state): string => $state !== null ? number_format((float) $state, 1) . ' jam' : '-'),
                Tables\Columns\TextColumn::make('overtime_pay')
                    ->label('Nilai Lembur')
                    ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format(round((float) $state, 0), 0, ',', '.') : '-'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'command_pending' => 'Menunggu Perintah Manajer',
                        'command_approved' => 'Menunggu Pertanggungjawaban',
                        'report_pending' => 'Menunggu Pengesahan Manajer',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'command_pending', 'report_pending' => 'warning',
                        'command_approved' => 'info',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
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
