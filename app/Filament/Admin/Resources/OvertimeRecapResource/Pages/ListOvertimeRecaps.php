<?php

namespace App\Filament\Admin\Resources\OvertimeRecapResource\Pages;

use App\Filament\Admin\Resources\OvertimeRecapResource;
use App\Models\OvertimeRecap;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListOvertimeRecaps extends ListRecords
{
    protected static string $resource = OvertimeRecapResource::class;

    protected function getHeaderActions(): array
    {
        $months = collect(range(1, 12))->mapWithKeys(fn (int $m) => [
            $m => Carbon::create(2026, $m, 1)->locale('id')->translatedFormat('F'),
        ])->toArray();

        $currentYear = (int) now()->year;
        $years = collect(range($currentYear - 1, $currentYear + 1))->mapWithKeys(fn (int $y) => [$y => (string) $y])->toArray();

        return [
            Actions\Action::make('sync_monthly_recap')
                ->label('Sinkronkan Rekap Lembur')
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->visible(fn (): bool => OvertimeRecapResource::canManageRecap())
                ->modalHeading('Sinkronkan Rekap Lembur Bulanan')
                ->modalDescription('Mengumpulkan otomatis seluruh SPKL yang laporan realisasinya sudah disetujui Manajer pada periode bulan terpilih.')
                ->form([
                    Toggle::make('sync_all_months')
                        ->label('Sinkronkan semua bulan ke belakang yang belum terekap')
                        ->default(false)
                        ->live(),
                    Select::make('month')
                        ->label('Bulan')
                        ->options($months)
                        ->default((int) now()->month)
                        ->visible(fn (Get $get): bool => ! $get('sync_all_months'))
                        ->required(fn (Get $get): bool => ! $get('sync_all_months')),
                    Select::make('year')
                        ->label('Tahun')
                        ->options($years)
                        ->default($currentYear)
                        ->visible(fn (Get $get): bool => ! $get('sync_all_months'))
                        ->required(fn (Get $get): bool => ! $get('sync_all_months')),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $hrAreaId = ($user && $user->hasRole('HR') && ! $user->hasAnyRole(['Superadmin', 'Admin']))
                        ? ($user->employee?->work_area_id ? (string) $user->employee->work_area_id : null)
                        : null;

                    if (! empty($data['sync_all_months'])) {
                        $result = OvertimeRecap::syncAllMissingMonths(auth()->id(), $hrAreaId);
                        if ($result['months'] === 0) {
                            Notification::make()
                                ->title('Semua Bulan Sudah Tersinkron')
                                ->body('Tidak ada SPKL yang disetujui Manajer dari bulan sebelumnya yang tertinggal.')
                                ->info()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Sinkronisasi Multi-Bulan Berhasil')
                            ->body("{$result['months']} periode bulan ({$result['items']} pegawai) berhasil disinkronkan.")
                            ->success()
                            ->send();

                        return;
                    }

                    $recap = OvertimeRecap::syncForMonth((int) $data['month'], (int) $data['year'], auth()->id(), $hrAreaId);

                    if (! $recap) {
                        Notification::make()
                            ->title('Belum Ada SPKL Disetujui')
                            ->body('Tidak ditemukan SPKL yang laporan realisasinya sudah disetujui Manajer pada bulan tersebut.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $periodLabel = Carbon::create((int) $data['year'], (int) $data['month'], 1)->locale('id')->translatedFormat('F Y');
                    Notification::make()
                        ->title('Rekap Lembur Tersinkron')
                        ->body("{$recap->items()->count()} pegawai berhasil disinkronkan ke Rekap {$periodLabel}.")
                        ->success()
                        ->send();
                }),
        ];
    }
}
