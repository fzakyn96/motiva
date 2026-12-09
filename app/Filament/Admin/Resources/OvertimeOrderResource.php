<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OvertimeOrderResource\Pages;
use App\Models\Employee;
use App\Models\OvertimeOrder;
use App\Models\OvertimeSetting;
use App\Services\Approval\ApprovalResolver;
use App\Services\Overtime\OvertimeWorkflowService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OvertimeOrderResource extends Resource
{
    protected static ?string $model = OvertimeOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Dokumen';

    protected static ?string $navigationLabel = 'Lembur';

    protected static ?string $slug = 'overtimes';

    protected static ?string $modelLabel = 'Lembur';

    protected static ?string $pluralModelLabel = 'Lembur';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Total Dokumen Lembur';
    }

    protected static function currentUser(): ?\App\Models\User
    {
        return (\Filament\Facades\Filament::getCurrentPanel() ? \Filament\Facades\Filament::auth()->user() : null) ?? auth()->user();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        $user = static::currentUser();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin'])) {
            return true;
        }

        if ($user->hasAnyRole(['HR', 'Manager', 'Supervisor', 'Division Head'])) {
            return OvertimeSetting::current()->canUserCreate($user);
        }

        return true;
    }

    public static function canView(Model $record): bool
    {
        $user = static::currentUser();
        if (! $user || ! $record instanceof OvertimeOrder) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin'])) {
            return true;
        }

        if ($user->hasAnyRole(['HR', 'Manager', 'Division Head']) || static::canViewAny()) {
            return static::getEloquentQuery()->whereKey($record->getKey())->exists();
        }

        return (string) $record->employee_id === (string) $user->employee?->id;
    }

    public static function canCreate(): bool
    {
        $user = static::currentUser();
        if (! $user) {
            return false;
        }

        return OvertimeSetting::current()->canUserCreate($user);
    }

    public static function canEdit(Model $record): bool
    {
        $user = static::currentUser();
        if (! $user || ! $record instanceof OvertimeOrder) {
            return false;
        }

        if (! in_array($record->status, ['draft', 'rejected'], true)) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin'])) {
            return true;
        }

        if (! static::canCreate()) {
            return false;
        }

        if ($user->hasRole('HR')) {
            $userAreaId = $user->employee?->work_area_id;

            return ! $userAreaId || (string) $record->employee?->work_area_id === (string) $userAreaId;
        }

        return (string) $record->creator_user_id === (string) $user->id;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['employee.position', 'employee.department', 'employee.workArea', 'creator', 'commandApprover', 'reportApprover'])
            ->latest('id');

        $user = static::currentUser();
        if (! $user || $user->hasAnyRole(['Superadmin', 'Admin', 'Division Head']) || $user->employee?->isBusinessDivisionHead()) {
            return $query;
        }

        $employee = $user->employee;
        if (! $employee) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['HR', 'Manager', 'Supervisor'])) {
            if ($employee->work_area_id) {
                return $query->whereHas('employee', fn (Builder $q) => $q->where('work_area_id', $employee->work_area_id));
            }

            return $query;
        }

        return $query->where('employee_id', $employee->id);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Surat Perintah Kerja Lembur (SPKL)')
                    ->icon('heroicon-o-document-text')
                    ->iconColor('primary')
                    ->schema([
                        Forms\Components\Select::make('employee_id')
                            ->label('Pegawai yang Ditugaskan')
                            ->options(function (): array {
                                $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
                                $query = Employee::query()->with(['position', 'workArea'])->orderBy('name');

                                if ($user && ! $user->hasAnyRole(['Superadmin', 'Admin']) && $user->employee?->work_area_id) {
                                    $query->where('work_area_id', $user->employee->work_area_id);
                                }

                                return $query->get()->mapWithKeys(function (Employee $emp): array {
                                    $pos = $emp->position?->name;
                                    $area = $emp->workArea?->code;
                                    $label = $emp->name . ($pos ? " — {$pos}" : '') . ($area ? " ({$area})" : '');

                                    return [$emp->id => $label];
                                })->all();
                            })
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Forms\Set $set): void {
                                if (! $state) {
                                    return;
                                }
                                $emp = Employee::with(['department', 'workArea'])->find($state);
                                if ($emp?->department?->name) {
                                    $set('satuan_kerja', $emp->department->name);
                                }
                                if ($emp?->workArea?->name) {
                                    $set('location_city', $emp->workArea->name);
                                }
                                if ($emp?->overtime_work_mode) {
                                    $set('work_mode', $emp->overtime_work_mode);
                                }
                            }),
                        Forms\Components\TextInput::make('satuan_kerja')
                            ->label('Satuan Kerja')
                            ->placeholder('Contoh: Operation and Maintenance Management Region III')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('location_city')
                            ->label('Kota / Lokasi Surat')
                            ->default(fn () => (auth()->user()?->employee?->workArea?->name) ?: 'Jakarta')
                            ->required()
                            ->maxLength(100),
                        Forms\Components\DatePicker::make('command_date')
                            ->label('Tanggal Surat Perintah')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d F Y')
                            ->required(),
                        Forms\Components\DatePicker::make('overtime_date')
                            ->label('Tanggal Pelaksanaan Lembur')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d F Y')
                            ->live()
                            ->required(),
                        Forms\Components\Radio::make('overtime_type')
                            ->label('Jenis Kerja Lembur')
                            ->options([
                                'Biasa' => 'Biasa',
                                'Emergency' => 'Emergency',
                            ])
                            ->default('Biasa')
                            ->inline()
                            ->required(),
                        Forms\Components\Select::make('work_mode')
                            ->label('Kategori Jadwal Lembur (Pos Rekap)')
                            ->options([
                                'non_shift' => 'Non-Shift (Lembur NO Non-Shift)',
                                'shift' => 'Shift (Lembur NO Shift)',
                            ])
                            // ->helperText('Otomatis mengikuti status pegawai. Pilih Non-Shift jika pegawai Shift ditugaskan lembur menggantikan jadwal/pegawai Non-Shift.')
                            ->default('non_shift')
                            ->live()
                            ->required(),
                        Forms\Components\Radio::make('day_type')
                            ->label('Hari Lembur')
                            ->options([
                                'N' => 'Normal (N)',
                                'L' => 'Libur (L)',
                            ])
                            // ->helperText('Pilih manual Normal (N) atau Libur (L) untuk kategori Shift maupun Non-Shift.')
                            ->default('N')
                            ->inline()
                            ->live()
                            ->required(),
                        Forms\Components\Placeholder::make('day_type_preview')
                            ->label('Rumus Pengali Tarif Lembur')
                            ->content(function (Forms\Get $get): \Illuminate\Support\HtmlString {
                                $date = $get('overtime_date');
                                $calculator = app(\App\Services\Overtime\OvertimeCalculatorService::class);
                                $dayType = in_array($get('day_type'), ['N', 'L'], true) ? (string) $get('day_type') : 'N';
                                $holiday = $date ? \App\Models\NationalHoliday::findActiveHoliday(\Carbon\Carbon::parse($date)) : null;
                                $setting = \App\Models\OvertimeSetting::current();

                                $hours = (float) ($get('planned_hours') ?? 0);
                                if ($hours <= 0 && $get('start_time') && $get('end_time')) {
                                    $hours = $calculator->calculateDurationHours((string) $get('start_time'), (string) $get('end_time'));
                                }
                                $multiplier = $hours > 0 ? $calculator->calculateMultiplier($hours, $dayType) : 0.0;

                                $holidayInfo = $holiday
                                    ? '<div style="margin-top:4px;font-size:11px;color:#b45309;">Info Kalender: Tanggal ini tercatat sebagai Hari Libur Nasional (<strong>' . e($holiday->name) . '</strong>).</div>'
                                    : '';

                                if ($dayType === 'L') {
                                    $t1Max = rtrim(rtrim(number_format((float) ($setting->holiday_tier1_max_hours ?: 8), 2, '.', ''), '0'), '.');
                                    $t1 = rtrim(rtrim(number_format((float) ($setting->holiday_tier1_multiplier ?: 2), 2, '.', ''), '0'), '.');
                                    $t2 = rtrim(rtrim(number_format((float) ($setting->holiday_tier2_multiplier ?: 3), 2, '.', ''), '0'), '.');
                                    $t3 = rtrim(rtrim(number_format((float) ($setting->holiday_tier3_multiplier ?: 4), 2, '.', ''), '0'), '.');
                                    $t2Hour = (int) ($setting->holiday_tier1_max_hours ?: 8) + 1;
                                    $t3Hour = $t2Hour + 1;

                                    $formula = "Rumus Pengali <strong>L</strong>: Jam 1–{$t1Max} = <strong>{$t1}×</strong> &bull; Jam {$t2Hour} = <strong>{$t2}×</strong> &bull; Jam {$t3Hour}+ = <strong>{$t3}×</strong>";
                                    $est = $hours > 0 ? '<div style="margin-top:4px;font-size:12px;">Estimasi koefisien untuk <strong>' . number_format($hours, 2) . ' jam</strong> = <strong>' . number_format($multiplier, 2) . '×</strong></div>' : '';

                                    return new \Illuminate\Support\HtmlString(
                                        '<div style="border:1px solid rgba(245,158,11,0.45);background:rgba(245,158,11,0.08);border-radius:8px;padding:10px 12px;font-size:13px;line-height:1.5;">'
                                        . '<div><span style="font-weight:700;color:#d97706;">L — Hari Libur</span></div>'
                                        . '<div style="margin-top:3px;font-size:12px;">' . $formula . '</div>'
                                        . $est
                                        . $holidayInfo
                                        . '</div>'
                                    );
                                }

                                $w1 = rtrim(rtrim(number_format((float) ($setting->weekday_first_hour_multiplier ?: 1.5), 2, '.', ''), '0'), '.');
                                $w2 = rtrim(rtrim(number_format((float) ($setting->weekday_next_hour_multiplier ?: 2), 2, '.', ''), '0'), '.');
                                $formula = "Rumus Pengali <strong>N</strong>: Jam ke-1 = <strong>{$w1}×</strong> &bull; Jam ke-2+ = <strong>{$w2}×</strong>";
                                $est = $hours > 0 ? '<div style="margin-top:4px;font-size:12px;">Estimasi koefisien untuk <strong>' . number_format($hours, 2) . ' jam</strong> = <strong>' . number_format($multiplier, 2) . '×</strong></div>' : '';

                                return new \Illuminate\Support\HtmlString(
                                    '<div style="border:1px solid rgba(59,130,246,0.35);background:rgba(59,130,246,0.06);border-radius:8px;padding:10px 12px;font-size:13px;line-height:1.5;">'
                                    . '<div><span style="font-weight:700;color:#2563eb;">N — Hari Kerja Normal</span></div>'
                                    . '<div style="margin-top:3px;font-size:12px;">' . $formula . '</div>'
                                    . $est
                                    . $holidayInfo
                                    . '</div>'
                                );
                            }),
                        Forms\Components\TimePicker::make('start_time')
                            ->label('Jam Mulai Lembur')
                            ->prefixIcon('heroicon-m-clock')
                            ->seconds(false)
                            ->default('18:00')
                            ->live()
                            ->required()
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => static::syncPlannedHours($set, $get)),
                        Forms\Components\TimePicker::make('end_time')
                            ->label('Jam Selesai Lembur')
                            ->prefixIcon('heroicon-m-clock')
                            ->seconds(false)
                            ->default('20:00')
                            ->live()
                            ->required()
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => static::syncPlannedHours($set, $get)),
                        Forms\Components\TextInput::make('planned_hours')
                            ->label('Estimasi Durasi Lembur (Jam)')
                            ->prefixIcon('heroicon-m-calculator')
                            ->numeric()
                            ->suffix('Jam')
                            ->default(2)
                            ->readOnly()
                            ->helperText('Terhitung otomatis dari Jam Mulai & Jam Selesai lembur (mendukung lintas hari / lewat tengah malam). Digunakan untuk validasi awal batas PP 35/2021.'),
                        Forms\Components\Textarea::make('work_description')
                            ->label('Uraian Kerja Lembur')
                            ->rows(3)
                            ->required()
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('compliance_override_reason')
                            ->label('Catatan Khusus (Jika Melebihi Batas Jam Lembur)')
                            ->placeholder('Isi alasan operasional/darurat jika estimasi lembur melebihi batas harian/mingguan.')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'sm' => 2]),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Status & Nomor Dokumen SPKL')
                    ->icon('heroicon-o-shield-check')
                    ->iconColor('primary')
                    ->schema([
                        Infolists\Components\TextEntry::make('overtime_number')
                            ->label('Nomor Dokumen')
                            ->badge()
                            ->color('info')
                            ->placeholder('Terbit setelah Perintah disetujui Manajer'),
                        Infolists\Components\TextEntry::make('status')
                            ->label('Status Keseluruhan')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'command_pending' => 'Tahap 1: Menunggu Persetujuan Perintah (Manajer)',
                                'command_approved' => 'Tahap 2: Menunggu Pertanggungjawaban Pegawai',
                                'report_pending' => 'Tahap 2: Menunggu Pengesahan Manajer',
                                'approved' => 'Disetujui Sepenuhnya',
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
                        Infolists\Components\TextEntry::make('creator.name')
                            ->label('Dibuat Oleh')
                            ->placeholder('-'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Infolists\Components\Section::make('A. Surat Perintah Kerja Lembur')
                    ->icon('heroicon-o-document-text')
                    ->iconColor('primary')
                    ->schema([
                        Infolists\Components\TextEntry::make('employee.name')
                            ->label('Pegawai yang Ditugaskan')
                            ->weight('bold'),
                        Infolists\Components\TextEntry::make('satuan_kerja')
                            ->label('Satuan Kerja'),
                        Infolists\Components\TextEntry::make('overtime_date')
                            ->label('Tanggal Lembur')
                            ->date('d F Y'),
                        Infolists\Components\TextEntry::make('overtime_type')
                            ->label('Jenis Kerja Lembur')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'Emergency' ? 'danger' : 'info'),
                        Infolists\Components\TextEntry::make('command_date')
                            ->label('Tanggal Perintah')
                            ->date('d F Y'),
                        Infolists\Components\TextEntry::make('commandApprover.name')
                            ->label('Pejabat yang Memerintahkan')
                            ->placeholder('Menunggu persetujuan Manajer'),
                        Infolists\Components\TextEntry::make('work_description')
                            ->label('Uraian Kerja Lembur')
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Infolists\Components\Section::make('B. Surat Pertanggung Jawaban Kerja Lembur')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->iconColor('success')
                    ->schema([
                        Infolists\Components\TextEntry::make('time_range')
                            ->label('Jam Pelaksanaan Lembur')
                            ->state(fn (OvertimeOrder $record): string => ($record->start_time && $record->end_time) ? "{$record->start_time} s/d {$record->end_time}" : '-'),
                        Infolists\Components\TextEntry::make('report_date')
                            ->label('Tanggal Pertanggungjawaban')
                            ->date('d F Y')
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('report_status')
                            ->label('Status Pertanggungjawaban')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'not_submitted' => 'Belum Diisi Pegawai',
                                'pending' => 'Menunggu Pengesahan Manajer',
                                'approved' => 'Disahkan Manajer',
                                'rejected' => 'Ditolak (Perlu Perbaikan)',
                                default => ucfirst($state),
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'not_submitted' => 'gray',
                                'pending' => 'warning',
                                'approved' => 'success',
                                'rejected' => 'danger',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('actual_result')
                            ->label('Hasil Kerja Lembur')
                            ->placeholder('Belum diisi oleh pegawai')
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Infolists\Components\Section::make('Perhitungan Upah Lembur & Kepatuhan (PP 35/2021)')
                    ->icon('heroicon-o-calculator')
                    ->iconColor('info')
                    ->schema([
                        Infolists\Components\TextEntry::make('work_mode')
                            ->label('Pola Kerja')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => $state === 'shift' ? 'Shift' : 'Non-Shift'),
                        Infolists\Components\TextEntry::make('day_type')
                            ->label('Klasifikasi Hari')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'L' => 'L — Hari Libur / Akhir Pekan',
                                'N' => 'N — Hari Kerja Normal',
                                default => '-',
                            })
                            ->color(fn (?string $state): string => $state === 'L' ? 'warning' : 'info'),
                        Infolists\Components\TextEntry::make('actual_hours')
                            ->label(fn (OvertimeOrder $record): string => $record->actual_hours !== null ? 'Durasi Aktual' : 'Estimasi Durasi')
                            ->state(function (OvertimeOrder $record): string {
                                if ($record->actual_hours !== null) {
                                    return number_format((float) $record->actual_hours, 2) . ' Jam';
                                }
                                if ($record->planned_hours !== null) {
                                    return number_format((float) $record->planned_hours, 2) . ' Jam (Estimasi)';
                                }

                                return '-';
                            }),
                        Infolists\Components\TextEntry::make('hourly_tariff')
                            ->label('Tarif Sejam (Valid)')
                            ->state(function (OvertimeOrder $record): string {
                                $val = $record->hourly_tariff;
                                if ($val === null || (float) $val <= 0) {
                                    $val = app(\App\Services\Overtime\OvertimeCalculatorService::class)->calculateOrder($record)['hourly_tariff'] ?? null;
                                }

                                return $val !== null ? 'Rp ' . number_format(round((float) $val, 0), 0, ',', '.') : '-';
                            }),
                        Infolists\Components\TextEntry::make('multiplier')
                            ->label('Koefisien Pengali')
                            ->state(function (OvertimeOrder $record): string {
                                $val = $record->multiplier;
                                if ($val === null || (float) $val <= 0) {
                                    $val = app(\App\Services\Overtime\OvertimeCalculatorService::class)->calculateOrder($record)['multiplier'] ?? null;
                                }

                                return $val !== null ? number_format((float) $val, 2) . '×' : '-';
                            }),
                        Infolists\Components\TextEntry::make('overtime_pay')
                            ->label('Estimasi Nilai Lembur')
                            ->weight('bold')
                            ->state(function (OvertimeOrder $record): string {
                                $val = $record->overtime_pay;
                                if ($val === null || (float) $val <= 0) {
                                    $val = app(\App\Services\Overtime\OvertimeCalculatorService::class)->calculateOrder($record)['overtime_pay'] ?? null;
                                }

                                return $val !== null ? 'Rp ' . number_format(round((float) $val, 0), 0, ',', '.') : '-';
                            }),
                        Infolists\Components\TextEntry::make('compliance_status')
                            ->label('Status Kepatuhan')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'ok' => 'Sesuai Aturan',
                                'warning' => 'Melebihi Batas (Dengan Catatan Khusus)',
                                'blocked' => 'Diblokir',
                                default => 'Sesuai Aturan',
                            })
                            ->color(fn (?string $state): string => match ($state) {
                                'ok' => 'success',
                                'warning' => 'warning',
                                'blocked' => 'danger',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('compliance_override_reason')
                            ->label('Catatan Khusus Kepatuhan')
                            ->placeholder('-')
                            ->columnSpan(2),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('employee.name')
                        ->label('Pegawai')
                        ->weight('bold')
                        ->searchable(),
                    Tables\Columns\TextColumn::make('overtime_type')
                        ->label('Jenis')
                        ->badge()
                        ->color(fn (string $state): string => $state === 'Emergency' ? 'danger' : 'info')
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
                            'approved' => 'Disetujui Sepenuhnya',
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
                            Tables\Columns\TextColumn::make('overtime_number')
                                ->description('Nomor SPKL', position: 'above')
                                ->badge()
                                ->color('info')
                                ->placeholder('Belum terbit'),
                            Tables\Columns\TextColumn::make('overtime_date')
                                ->description('Tanggal Lembur', position: 'above')
                                ->date('d M Y'),
                            Tables\Columns\TextColumn::make('work_mode')
                                ->description('Pola Kerja', position: 'above')
                                ->badge()
                                ->formatStateUsing(fn (?string $state): string => $state === 'shift' ? 'Shift' : 'Non-Shift'),
                            Tables\Columns\TextColumn::make('satuan_kerja')
                                ->description('Satuan Kerja', position: 'above'),
                            Tables\Columns\TextColumn::make('time_range')
                                ->description('Jam & Durasi Lembur', position: 'above')
                                ->state(function (OvertimeOrder $record): string {
                                    if (! $record->start_time || ! $record->end_time) {
                                        return 'Belum diisi';
                                    }
                                    $hoursText = $record->actual_hours > 0
                                        ? "{$record->actual_hours} jam"
                                        : ('Est. ' . ($record->planned_hours ?? 0) . ' jam');

                                    return "{$record->start_time} s/d {$record->end_time} ({$hoursText})";
                                }),
                            Tables\Columns\TextColumn::make('overtime_pay')
                                ->description('Nilai Lembur', position: 'above')
                                ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format(round((float) $state, 0), 0, ',', '.') : '-'),
                        ]),
                ])->collapsible(),
            ])
            ->filters([
                \App\Filament\Admin\Support\RecapTableSupport::monthYearFilter('overtime_date'),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draf (Belum Diajukan)',
                        'command_pending' => 'Menunggu Perintah Manajer',
                        'command_approved' => 'Menunggu Pertanggungjawaban',
                        'report_pending' => 'Menunggu Pengesahan Manajer',
                        'approved' => 'Disetujui Sepenuhnya',
                        'rejected' => 'Ditolak',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('submit_command')
                    ->label('Ajukan')
                    ->icon('heroicon-o-paper-airplane')
                    ->button()
                    ->size('sm')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Ajukan Perintah Kerja Lembur')
                    ->modalDescription('Surat Perintah Kerja Lembur akan diajukan ke Manajer dan notifikasi email akan dikirimkan.')
                    ->modalSubmitActionLabel('Ya, Ajukan')
                    ->visible(fn (OvertimeOrder $record): bool => in_array($record->status, ['draft', 'rejected'], true) && static::canEdit($record))
                    ->action(function (OvertimeOrder $record): void {
                        try {
                            app(\App\Services\Overtime\OvertimeWorkflowService::class)->submitCommand($record);
                            \Filament\Notifications\Notification::make()
                                ->title('Perintah Lembur Diajukan')
                                ->body('Pengajuan perintah lembur telah dikirim ke Manajer dan notifikasi email telah dikirim.')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            \Filament\Notifications\Notification::make()
                                ->title('Gagal Mengajukan Perintah Lembur')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Tables\Actions\EditAction::make()
                    ->label('Ubah')
                    ->icon('heroicon-o-pencil-square')
                    ->button()
                    ->size('sm')
                    ->color('warning'),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->icon('heroicon-o-trash')
                    ->button()
                    ->size('sm')
                    ->color('danger'),
                Tables\Actions\ViewAction::make()
                    ->label('Review')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('primary'),
                Tables\Actions\Action::make('print')
                    ->label('Cetak')
                    ->icon('heroicon-o-printer')
                    ->button()
                    ->size('sm')
                    ->color('info')
                    ->url(fn (OvertimeOrder $record): string => route('overtimes.print', $record))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function canUserApproveStage(OvertimeOrder $record, ?\App\Models\User $user = null): bool
    {
        $user = $user ?? (\Filament\Facades\Filament::auth()->user() ?? auth()->user());
        $employee = $user?->employee;
        if (! $employee) {
            return false;
        }

        $workflow = app(OvertimeWorkflowService::class);
        $pendingReq = $workflow->getPendingCommandRequest($record) ?? $workflow->getPendingReportRequest($record);

        return $pendingReq !== null && (new ApprovalResolver())->canApprove($pendingReq, $employee);
    }

    public static function prepareCalculatedOrderData(array $data, ?string $excludeOrderId = null, ?callable $onHalt = null): array
    {
        $calculator = app(\App\Services\Overtime\OvertimeCalculatorService::class);
        $complianceService = app(\App\Services\Overtime\OvertimeComplianceService::class);

        if (! empty($data['start_time']) && ! empty($data['end_time'])) {
            $data['start_time'] = substr((string) $data['start_time'], 0, 5);
            $data['end_time'] = substr((string) $data['end_time'], 0, 5);
            $data['planned_hours'] = $calculator->calculateDurationHours(
                $data['start_time'],
                $data['end_time']
            );
        }

        if (! empty($data['employee_id']) && ! empty($data['overtime_date']) && (float) ($data['planned_hours'] ?? 0) > 0) {
            $emp = Employee::find($data['employee_id']);
            if ($emp) {
                $workMode = $data['work_mode'] ?? ($emp->overtime_work_mode ?: 'non_shift');
                $isDayOff = (bool) ($data['is_shift_day_off'] ?? false);
                $dayType = in_array($data['day_type'] ?? null, ['N', 'L'], true)
                    ? $data['day_type']
                    : ($isDayOff ? 'L' : $calculator->resolveDayType($data['overtime_date'], $workMode, $isDayOff));
                $isDayOff = $dayType === 'L';
                $data['is_shift_day_off'] = $isDayOff;
                $compliance = $complianceService->evaluate(
                    $emp,
                    $data['overtime_date'],
                    (float) $data['planned_hours'],
                    $dayType,
                    $excludeOrderId
                );

                if ($compliance['status'] === 'blocked') {
                    \Filament\Notifications\Notification::make()
                        ->title('Pengajuan Diblokir Aturan Ketenagakerjaan')
                        ->body(implode(' ', $compliance['warnings']))
                        ->danger()
                        ->persistent()
                        ->send();
                    if ($onHalt) {
                        $onHalt();
                    }
                }

                if ($compliance['status'] === 'warning' && trim((string) ($data['compliance_override_reason'] ?? '')) === '') {
                    \Filament\Notifications\Notification::make()
                        ->title('Wajib Isi Catatan Khusus')
                        ->body(implode(' ', $compliance['warnings']) . ' Silakan isi Catatan Khusus sebelum mengirim.')
                        ->warning()
                        ->persistent()
                        ->send();
                    if ($onHalt) {
                        $onHalt();
                    }
                }

                $previewOrder = new OvertimeOrder([
                    'employee_id' => $emp->id,
                    'overtime_date' => $data['overtime_date'],
                    'start_time' => $data['start_time'] ?? null,
                    'end_time' => $data['end_time'] ?? null,
                    'planned_hours' => $data['planned_hours'],
                    'work_mode' => $workMode,
                    'day_type' => $dayType,
                    'is_shift_day_off' => $isDayOff,
                ]);
                $calc = $calculator->calculateOrder($previewOrder, $emp);

                $data['day_type'] = $calc['day_type'];
                $data['hourly_tariff'] = $calc['hourly_tariff'];
                $data['multiplier'] = $calc['multiplier'];
                $data['overtime_pay'] = $calc['overtime_pay'];
                $data['compliance_status'] = $compliance['status'];
                $data['compliance_warnings'] = ! empty($compliance['warnings']) ? $compliance['warnings'] : null;
            }
        }

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOvertimeOrders::route('/'),
            'create' => Pages\CreateOvertimeOrder::route('/create'),
            'view' => Pages\ViewOvertimeOrder::route('/{record}'),
            'edit' => Pages\EditOvertimeOrder::route('/{record}/edit'),
        ];
    }

    public static function syncPlannedHours(Forms\Set $set, Forms\Get $get): void
    {
        $start = $get('start_time');
        $end = $get('end_time');
        if (blank($start) || blank($end)) {
            return;
        }

        $startFormatted = substr((string) $start, 0, 5);
        $endFormatted = substr((string) $end, 0, 5);
        $hours = app(\App\Services\Overtime\OvertimeCalculatorService::class)->calculateDurationHours($startFormatted, $endFormatted);

        $set('planned_hours', $hours);
    }
}
