<?php

namespace App\Filament\Admin\Resources\EmployeeResource\Pages;

use App\Filament\Admin\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\MasterData\CsvImportExportService;
use Filament\Actions;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageEmployees extends ManageRecords
{
    protected static string $resource = EmployeeResource::class;

    protected static ?string $title = 'Data Pegawai';

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(function (CsvImportExportService $service) {
                    $rows = EmployeeResource::getEloquentQuery()
                        ->with(['organization', 'department', 'workArea', 'position', 'manager', 'user.roles'])
                        ->orderBy('name')
                        ->get()
                        ->map(fn (Employee $emp): array => [
                            $emp->identity_number,
                            $emp->name,
                            $emp->user?->username ?? '',
                            $emp->user?->email ?? '',
                            $emp->user?->roles?->pluck('name')->implode(', ') ?? '',
                            $emp->organization?->code ?? $emp->organization?->name ?? '',
                            $emp->department?->code ?? $emp->department?->name ?? '',
                            $emp->workArea?->name ?? '',
                            $emp->position?->name ?? $emp->position?->code ?? '',
                            $emp->manager?->name ?? $emp->manager?->identity_number ?? '',
                            (string) ($emp->base_salary ?? 0),
                            (string) ($emp->position_allowance ?? 0),
                            $emp->overtime_work_mode ?? 'non_shift',
                        ]);

                    return $service->streamXlsxDownload(
                        'data-pegawai-' . now()->format('Y-m-d') . '.xlsx',
                        ['nip', 'nama_pegawai', 'username', 'email', 'role', 'perusahaan', 'unit_kerja', 'area_kerja', 'jabatan', 'atasan_langsung', 'upah_dasar', 'tunjangan_posisi', 'pola_lembur'],
                        $rows,
                        'Data Pegawai'
                    );
                }),
            Actions\Action::make('import')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->modalHeading('Import Data Pegawai (Excel)')
                ->modalDescription('Tambahkan atau perbarui data pegawai sekaligus beserta akun login DIGIO (username & role) secara otomatis.')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Import Sekarang')
                ->modalSubmitAction(fn (Actions\StaticAction $action) => $action->icon('heroicon-o-check-circle')->color('primary'))
                ->modalCancelAction(fn (Actions\StaticAction $action) => $action->label('Batal')->icon('heroicon-o-x-mark')->color('gray'))
                ->form([
                    \Filament\Forms\Components\Section::make('Panduan Singkat')
                        ->icon('heroicon-o-information-circle')
                        ->iconColor('info')
                        ->compact()
                        ->schema([
                            \Filament\Forms\Components\Placeholder::make('import_guide')
                                ->hiddenLabel()
                                ->content(new \Illuminate\Support\HtmlString(
                                    '<ol style="margin: 0; padding-left: 1.25rem; font-size: 0.8125rem; line-height: 1.6;">'
                                    . '<li>Unduh template dinamis <strong>.xlsx</strong> — kolom <em>Role, Perusahaan, Unit Kerja, Area Kerja, Jabatan, Atasan</em> sudah memiliki <strong>dropdown otomatis</strong>.</li>'
                                    . '<li>Isi kolom <strong>username</strong> sesuai akun DIGIO agar pegawai langsung terhubung ke integrasi Redis SSO.</li>'
                                    . '<li>Jika data dengan <strong>NIP</strong> yang sama sudah ada, sistem otomatis memperbarui datanya.</li>'
                                    . '</ol>'
                                )),
                            \Filament\Forms\Components\Actions::make([
                                FormAction::make('download_template')
                                    ->label('Download Template Import Pegawai (.xlsx)')
                                    ->icon('heroicon-o-document-arrow-down')
                                    ->color('success')
                                    ->button()
                                    ->size('sm')
                                    ->action(fn (CsvImportExportService $service) => $service->streamEmployeeImportTemplateXls(EmployeeResource::getHrWorkAreaId())),
                            ])->fullWidth(),
                        ]),
                    FileUpload::make('file')
                        ->label('Unggah File Excel (.xlsx)')
                        ->disk('local')
                        ->directory('imports')
                        ->acceptedFileTypes([
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'text/xml',
                            'application/xml',
                            'text/csv',
                        ])
                        ->required(),
                ])
                ->action(function (array $data, CsvImportExportService $service): void {
                    $stats = $service->importEmployees($data['file'], EmployeeResource::getHrWorkAreaId());

                    Notification::make()
                        ->title('Import Data Pegawai Selesai')
                        ->body("Ditambahkan: {$stats['created']}, Diperbarui: {$stats['updated']}, Dilewati: {$stats['skipped']}")
                        ->success()
                        ->send();
                }),
            Actions\CreateAction::make()
                ->label('Tambah Pegawai')
                ->icon('heroicon-o-user-plus')
                ->color('primary')
                ->createAnother(false)
                ->modalHeading('Tambah Pegawai Baru')
                ->modalDescription('Daftarkan data pegawai sekaligus akun login DIGIO (username & role) dalam satu langkah.')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Simpan Pegawai')
                ->modalSubmitAction(fn (Actions\StaticAction $action) => $action->icon('heroicon-o-check-circle')->color('primary'))
                ->modalCancelAction(fn (Actions\StaticAction $action) => $action->label('Batal')->icon('heroicon-o-x-mark')->color('gray'))
                ->mutateFormDataUsing(fn (array $data): array => EmployeeResource::syncUserAccountFromForm($data)),
        ];
    }
}
