<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\TransportAccommodationRecapResource\Pages;
use App\Filament\Admin\Support\RecapTableSupport;
use App\Models\BusinessTrip;
use App\Models\ReimbursementSetting;
use App\Models\Sppd;
use App\Models\TransportAccommodationRecap;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TransportAccommodationRecapResource extends Resource
{
    protected static ?string $model = TransportAccommodationRecap::class;

    protected static ?string $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Rekap Tiket & Akomodasi';

    protected static ?string $slug = 'transport-accommodation-recaps';

    protected static ?string $modelLabel = 'Rekap Tiket & Akomodasi';

    protected static ?string $pluralModelLabel = 'Rekap Biaya Tiket & Akomodasi';

    protected static ?int $navigationSort = 4;

    public static function shouldRegisterNavigation(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();

        return (bool) $user?->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }

    public static function canViewAny(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();

        return (bool) $user?->hasAnyRole(['Superadmin', 'Admin', 'HR', 'Manager', 'Division Head', 'Supervisor']);
    }

    public static function getHrWorkAreaId(): ?string
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user || ! $user->hasRole('HR') || $user->hasAnyRole(['Superadmin', 'Admin', 'Manager', 'Division Head'])) {
            return null;
        }

        return $user->employee?->work_area_id ? (string) $user->employee->work_area_id : null;
    }

    public static function canView(Model $record): bool
    {
        if (! static::canViewAny()) {
            return false;
        }

        $hrAreaId = static::getHrWorkAreaId();
        if ($hrAreaId) {
            return static::getEloquentQuery()->whereKey($record->getKey())->exists();
        }

        return true;
    }

    public static function canCreate(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();

        return (bool) $user?->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }

    public static function canEdit(Model $record): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user || ! $user->hasAnyRole(['Superadmin', 'Admin', 'HR'])) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin'])) {
            return true;
        }

        return static::canView($record) && RecapTableSupport::latestApproval($record)?->status !== 'approved';
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = parent::getEloquentQuery();
        $hrAreaId = static::getHrWorkAreaId();
        if ($hrAreaId) {
            $userId = (\Filament\Facades\Filament::auth()->user() ?? auth()->user())?->id;
            $areaSppdIds = Sppd::whereHas('employee', fn (\Illuminate\Database\Eloquent\Builder $eq) => $eq->where('work_area_id', $hrAreaId))->pluck('id')->all();

            $query->where(function (\Illuminate\Database\Eloquent\Builder $q) use ($hrAreaId, $userId, $areaSppdIds) {
                if ($userId) {
                    $q->where('creator_id', $userId);
                }
                $q->orWhereHas('businessTrip.sppds.employee', fn (\Illuminate\Database\Eloquent\Builder $eq) => $eq->where('work_area_id', $hrAreaId))
                    ->orWhereHas('items.sppd.employee', fn (\Illuminate\Database\Eloquent\Builder $eq) => $eq->where('work_area_id', $hrAreaId));

                if (! empty($areaSppdIds)) {
                    $q->orWhereHas('items', function (\Illuminate\Database\Eloquent\Builder $iq) use ($areaSppdIds) {
                        $iq->where(function (\Illuminate\Database\Eloquent\Builder $jq) use ($areaSppdIds) {
                            foreach ($areaSppdIds as $sid) {
                                $jq->orWhereJsonContains('sppd_ids', strtolower((string) $sid));
                            }
                        });
                    });
                }
            });
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        $setting = ReimbursementSetting::current();

        return $form
            ->schema([
                Forms\Components\Section::make('Sumber Data SPPD & Informasi Rekap')
                    ->icon('heroicon-o-document-text')
                    ->iconColor('primary')
                    ->description('Pilih dokumen/kegiatan SPPD dan mode pengelompokan (Per Pegawai atau Gabungan 1 Invoice) untuk mengisi rincian otomatis.')
                    ->schema([
                        Forms\Components\Select::make('business_trip_ids')
                            ->label('Pilih Kegiatan / Dokumen SPPD dalam Periode Ini (Bisa pilih > 1)')
                            ->multiple()
                            ->options(function () {
                                $hrAreaId = static::getHrWorkAreaId();

                                return BusinessTrip::with(['memo.department', 'sppds.cost'])
                                    ->whereHas('sppds', function ($q) use ($hrAreaId) {
                                        $q->whereHas('cost');
                                        if ($hrAreaId) {
                                            $q->whereHas('employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId));
                                        }
                                    })
                                    ->orderByDesc('id')
                                    ->get()
                                    ->mapWithKeys(fn (BusinessTrip $t) => [
                                        $t->id => ($t->memo?->nomor_memo ? "{$t->memo->nomor_memo} — " : '') . $t->activity_name . ' (' . $t->sppds->count() . ' Pegawai)',
                                    ])
                                    ->toArray();
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::populateFromBusinessTrip($state, $get('grouping_mode') ?? 'per_employee', $set, $setting))
                            ->columnSpanFull(),
                        Forms\Components\Radio::make('grouping_mode')
                            ->label('Mode Pengelompokan Baris Invoice')
                            ->options([
                                'per_employee' => 'Per Pegawai (1 baris per pegawai)',
                                'combined' => 'Gabungan / Akumulasi 1 Invoice (1 baris untuk semua pegawai dalam SPPD)',
                            ])
                            ->default('per_employee')
                            ->inline()
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::populateFromBusinessTrip($get('business_trip_ids'), $state ?? 'per_employee', $set, $setting))
                            ->helperText('Pilih "Gabungan / Akumulasi 1 Invoice" jika kwitansi hotel atau tiket beberapa pegawai digabung dalam 1 dokumen invoice.')
                            ->columnSpanFull(),
                        Forms\Components\Select::make('department_id')
                            ->label('Unit Kerja')
                            ->relationship('department', 'name')
                            ->searchable()
                            ->preload(),
                        Forms\Components\TextInput::make('period_month')
                            ->label('Bulan & Tahun Periode')
                            ->placeholder('Contoh: November 2026')
                            ->default(fn () => Carbon::now()->locale('id')->translatedFormat('F Y'))
                            ->required()
                            ->maxLength(50),
                        Forms\Components\TextInput::make('manfee_percent')
                            ->label('Persentase Management Fee (%)')
                            ->numeric()
                            ->step('0.01')
                            ->suffix('%')
                            ->default(fn () => (float) ReimbursementSetting::current()->transport_manfee_percent)
                            ->minValue(0)
                            ->maxValue(fn () => (float) ReimbursementSetting::current()->transport_manfee_percent)
                            ->helperText(fn () => 'Maksimal ' . rtrim(rtrim(number_format((float) ReimbursementSetting::current()->transport_manfee_percent, 2, ',', '.'), '0'), ',') . '% sesuai pengaturan Management Fee.')
                            ->validationMessages([
                                'max' => 'Persentase Management Fee tidak boleh melebihi batas maksimal pengaturan (:max%).',
                                'min' => 'Persentase Management Fee tidak boleh kurang dari 0%.',
                            ])
                            ->required(),
                    ])
                    ->columns(['default' => 1, 'md' => 2]),

                Forms\Components\Section::make('Rincian Biaya Transportasi & Akomodasi')
                    ->icon('heroicon-o-list-bullet')
                    ->iconColor('info')
                    ->description('Anda dapat memilih satu atau beberapa pegawai sekaligus pada tiap baris bila tagihan digabung dalam 1 invoice.')
                    ->schema([
                        Forms\Components\Repeater::make('items')
                            ->relationship(
                                'items',
                                modifyQueryUsing: function (\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder {
                                    $hrAreaId = static::getHrWorkAreaId();
                                    if ($hrAreaId) {
                                        $areaSppdIds = Sppd::whereHas('employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId))->pluck('id')->all();
                                        $query->where(function (\Illuminate\Database\Eloquent\Builder $q) use ($hrAreaId, $areaSppdIds) {
                                            $q->where(fn ($nq) => $nq->whereNull('sppd_id')->whereNull('sppd_ids'))
                                                ->orWhereHas('sppd.employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId));
                                            foreach ($areaSppdIds as $sid) {
                                                $q->orWhereJsonContains('sppd_ids', strtolower((string) $sid));
                                            }
                                        });
                                    }

                                    return $query;
                                }
                            )
                            ->label('Daftar Item Transportasi / Hotel')
                            ->addActionLabel('Tambah Item')
                            ->addable(fn (Forms\Get $get): bool => ($get('grouping_mode') ?? 'per_employee') !== 'combined')
                            ->reorderableWithButtons()
                            ->orderColumn('sort_order')
                            ->schema([
                                Forms\Components\Select::make('sppd_ids')
                                    ->label('Pegawai / SPPD Terkait (Bisa pilih > 1 untuk invoice gabungan)')
                                    ->multiple()
                                    ->default(function (Forms\Get $get): array {
                                        if (($get('../../grouping_mode') ?? 'per_employee') !== 'combined') {
                                            return [];
                                        }

                                        return static::resolveTripSppdIds($get('../../business_trip_ids'));
                                    })
                                    ->options(function () {
                                        $hrAreaId = static::getHrWorkAreaId();

                                        return Sppd::with('employee')
                                            ->when($hrAreaId, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId)))
                                            ->orderByDesc('id')
                                            ->get()
                                            ->mapWithKeys(fn (Sppd $s) => [
                                                $s->id => ($s->sppd_number ?: 'Draf') . ' - ' . ($s->employee?->name ?? '-'),
                                            ])->toArray();
                                    })
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::populateItemFromSppds($state, $get('item_category') ?? 'transport', $set, $get, $setting))
                                    ->columnSpan(['default' => 1, 'md' => 2]),
                                Forms\Components\Select::make('item_category')
                                    ->label('Kategori Item')
                                    ->options([
                                        'transport' => 'Tiket / Transportasi',
                                        'hotel' => 'Hotel / Akomodasi',
                                    ])
                                    ->default('transport')
                                    ->dehydrated(false)
                                    ->afterStateHydrated(function (Forms\Components\Select $component, $state, Forms\Get $get): void {
                                        if (! empty($state)) {
                                            return;
                                        }
                                        $desc = strtolower((string) ($get('description') ?? ''));
                                        $component->state((str_contains($desc, 'hotel') || str_contains($desc, 'akomodasi')) ? 'hotel' : 'transport');
                                    })
                                    ->live()
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::populateItemFromSppds($get('sppd_ids'), $state ?? 'transport', $set, $get, $setting))
                                    ->columnSpan(1),
                                Forms\Components\Textarea::make('description')
                                    ->label('Keterangan')
                                    ->placeholder('Contoh: Tiket Pesawat Dewi Fitriana - Mita Septiana dari CGK-BTH tanggal 17 Februari 2026')
                                    ->default(function (Forms\Get $get): ?string {
                                        if (($get('../../grouping_mode') ?? 'per_employee') !== 'combined') {
                                            return null;
                                        }

                                        $sppdIds = static::resolveTripSppdIds($get('../../business_trip_ids'));

                                        return ! empty($sppdIds)
                                            ? static::buildItemDescriptionFromSppds($sppdIds, $get('item_category') ?? 'transport')
                                            : null;
                                    })
                                    ->rows(2)
                                    ->required()
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('amount')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->integer()
                                    ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? (int) round((float) $state) : $state)
                                    ->prefix('Rp')
                                    ->placeholder('Masukkan nominal sesuai invoice')
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) use ($setting): void {
                                        $amount = (int) round((float) ($state ?? 0));
                                        $hasInvoice = ! empty($get('evidence_files'));
                                        $serviceFeePercent = (float) $setting->transport_service_fee_percent;
                                        $serviceFee = ($hasInvoice && $serviceFeePercent > 0)
                                            ? (int) round($amount * ($serviceFeePercent / 100))
                                            : (int) round((float) ($get('service_fee') ?? 0));
                                        if ($hasInvoice && $serviceFeePercent > 0) {
                                            $set('service_fee', $serviceFee);
                                        }
                                        $set('total_amount', $amount + $serviceFee);
                                    }),
                                Forms\Components\TextInput::make('service_fee')
                                    ->label('Service Fee')
                                    ->numeric()
                                    ->integer()
                                    ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? (int) round((float) $state) : $state)
                                    ->prefix('Rp')
                                    ->default(0)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get): void {
                                        $amount = (int) round((float) ($get('amount') ?? 0));
                                        $serviceFee = (int) round((float) ($state ?? 0));
                                        $set('total_amount', $amount + $serviceFee);
                                    }),
                                Forms\Components\TextInput::make('total_amount')
                                    ->label('Total Biaya')
                                    ->numeric()
                                    ->integer()
                                    ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? (int) round((float) $state) : $state)
                                    ->prefix('Rp')
                                    ->disabled()
                                    ->dehydrated()
                                    ->default(0),
                                Forms\Components\FileUpload::make('evidence_files')
                                    ->label('Invoice / Bukti Tiket atau Akomodasi (Foto atau PDF)')
                                    ->multiple()
                                    ->disk('public')
                                    ->directory(fn (): string => 'recap-evidences/' . now()->format('Y/m') . '/transport')
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                                    ->openable()
                                    ->downloadable()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) use ($setting): void {
                                        $amount = (int) round((float) ($get('amount') ?? 0));
                                        $serviceFeePercent = (float) $setting->transport_service_fee_percent;
                                        if (! empty($state) && $serviceFeePercent > 0) {
                                            $fee = (int) round($amount * ($serviceFeePercent / 100));
                                            $set('service_fee', $fee);
                                            $set('total_amount', $amount + $fee);
                                        }
                                    })
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'md' => 3])
                            ->defaultItems(1)
                            ->required(),
                    ]),
            ]);
    }

    public static function populateFromBusinessTrip(mixed $tripIds, string $mode, Forms\Set $set, ReimbursementSetting $setting): void
    {
        $ids = is_array($tripIds) ? array_values(array_filter(array_map('strval', $tripIds))) : ($tripIds ? [(string) $tripIds] : []);
        if (empty($ids)) {
            return;
        }

        $trips = BusinessTrip::with(['memo.department', 'sppds.employee.department', 'sppds.cost'])->whereIn('id', $ids)->get();
        if ($trips->isEmpty()) {
            return;
        }

        $firstTrip = $trips->first();
        $hrAreaId = static::getHrWorkAreaId();
        $allSppds = $trips->flatMap->sppds;
        if ($hrAreaId) {
            $allSppds = $allSppds->filter(fn ($s) => (string) ($s->employee?->work_area_id ?? '') === $hrAreaId)->values();
        }
        $deptId = $allSppds->first()?->employee?->department_id ?? $firstTrip->memo?->department_id;
        $rawDate = $allSppds->pluck('departure_date')->filter()->sort()->first() ?? $firstTrip->start_date ?? now();
        $periodDate = Carbon::parse($rawDate)->locale('id');

        $set('department_id', $deptId);
        $set('period_month', $periodDate->translatedFormat('F Y'));

        $autoItems = [];
        if ($mode === 'combined') {
            $transportSppdIds = [];
            $transportNames = [];
            $transportTotal = 0.0;

            $hotelSppdIds = [];
            $hotelNames = [];
            $hotelTotal = 0.0;

            foreach ($allSppds as $sppd) {
                $cost = $sppd->cost;
                if (! $cost) {
                    continue;
                }
                $empName = $sppd->employee?->name ?? '-';
                $tAmt = (float) $cost->transport_terminal_total + (float) $cost->transport_ticket_total + (float) $cost->transport_local_total + (float) $cost->overseas_transport;
                $hAmt = (float) $cost->hotel_total + (float) $cost->overseas_hotel_meal;

                if ($tAmt > 0) {
                    $transportSppdIds[] = $sppd->id;
                    $transportNames[] = $empName;
                    $transportTotal += $tAmt;
                }
                if ($hAmt > 0) {
                    $hotelSppdIds[] = $sppd->id;
                    $hotelNames[] = $empName;
                    $hotelTotal += $hAmt;
                }
            }

            $dest = $trips->pluck('destination')->filter()->unique()->implode(', ') ?: '-';
            $dateText = $periodDate->translatedFormat('F Y');

            if ($transportTotal > 0 || ! empty($transportNames)) {
                $autoItems[] = [
                    'sppd_ids' => $transportSppdIds,
                    'item_category' => 'transport',
                    'description' => 'Tiket / Transportasi ' . implode(' - ', array_unique($transportNames)) . " tujuan {$dest} periode {$dateText}",
                    'amount' => null,
                    'service_fee' => 0,
                    'total_amount' => 0,
                    'evidence_files' => [],
                ];
            }

            if ($hotelTotal > 0 || ! empty($hotelNames)) {
                $autoItems[] = [
                    'sppd_ids' => $hotelSppdIds,
                    'item_category' => 'hotel',
                    'description' => 'Hotel / Akomodasi ' . implode(' - ', array_unique($hotelNames)) . " tujuan {$dest} periode {$dateText}",
                    'amount' => null,
                    'service_fee' => 0,
                    'total_amount' => 0,
                    'evidence_files' => [],
                ];
            }

            if (empty($autoItems) && $allSppds->isNotEmpty()) {
                $allIds = $allSppds->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
                $allNames = $allSppds->map(fn ($s) => $s->employee?->name)->filter()->unique()->values()->all();
                $autoItems[] = [
                    'sppd_ids' => $allIds,
                    'item_category' => 'transport',
                    'description' => 'Tiket / Transportasi ' . implode(' - ', $allNames) . " tujuan {$dest} periode {$dateText}",
                    'amount' => null,
                    'service_fee' => 0,
                    'total_amount' => 0,
                    'evidence_files' => [],
                ];
            }
        } else {
            foreach ($trips as $trip) {
                foreach ($trip->sppds as $sppd) {
                    if ($hrAreaId && (string) ($sppd->employee?->work_area_id ?? '') !== $hrAreaId) {
                        continue;
                    }
                    $cost = $sppd->cost;
                    if (! $cost) {
                        continue;
                    }
                    $empName = $sppd->employee?->name ?? '-';
                    $dest = $sppd->destination_location ?: ($trip->destination ?? '-');
                    $itemDateText = Carbon::parse($sppd->departure_date ?? $trip->start_date ?? now())->locale('id')->translatedFormat('F Y');
                    $tAmt = (float) $cost->transport_terminal_total + (float) $cost->transport_ticket_total + (float) $cost->transport_local_total + (float) $cost->overseas_transport;
                    $hAmt = (float) $cost->hotel_total + (float) $cost->overseas_hotel_meal;

                    if ($tAmt > 0) {
                        $autoItems[] = [
                            'sppd_ids' => [$sppd->id],
                            'item_category' => 'transport',
                            'description' => "Tiket / Transportasi {$empName} tujuan {$dest} periode {$itemDateText}",
                            'amount' => null,
                            'service_fee' => 0,
                            'total_amount' => 0,
                            'evidence_files' => [],
                        ];
                    }
                    if ($hAmt > 0) {
                        $autoItems[] = [
                            'sppd_ids' => [$sppd->id],
                            'item_category' => 'hotel',
                            'description' => "Hotel / Akomodasi {$empName} tujuan {$dest} periode {$itemDateText}",
                            'amount' => null,
                            'service_fee' => 0,
                            'total_amount' => 0,
                            'evidence_files' => [],
                        ];
                    }
                }
            }
        }

        if (! empty($autoItems)) {
            $set('items', $autoItems);
        }
    }

    /**
     * @return list<int>
     */
    public static function resolveTripSppdIds(mixed $tripIds): array
    {
        $ids = is_array($tripIds) ? array_values(array_filter(array_map('strval', $tripIds))) : ($tripIds ? [(string) $tripIds] : []);
        if (empty($ids)) {
            return [];
        }

        $hrAreaId = static::getHrWorkAreaId();

        return Sppd::query()
            ->whereIn('business_trip_id', $ids)
            ->when($hrAreaId, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId)))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    public static function buildItemDescriptionFromSppds(array $sppdIds, string $category): ?string
    {
        if (empty($sppdIds)) {
            return null;
        }

        $sppds = Sppd::with(['employee', 'businessTrip'])->whereIn('id', $sppdIds)->get();
        if ($sppds->isEmpty()) {
            return null;
        }

        $names = implode(' - ', array_unique($sppds->map(fn ($s) => $s->employee?->name ?? '-')->values()->all()));
        $first = $sppds->first();
        $dest = $sppds->pluck('destination_location')->filter()->unique()->implode(', ')
            ?: ($first->businessTrip?->destination ?? '-');
        $rawDate = $sppds->pluck('departure_date')->filter()->sort()->first()
            ?? $first->businessTrip?->start_date
            ?? now();
        $dateText = Carbon::parse($rawDate)->locale('id')->translatedFormat('F Y');

        return $category === 'hotel'
            ? "Hotel / Akomodasi {$names} tujuan {$dest} periode {$dateText}"
            : "Tiket / Transportasi {$names} tujuan {$dest} periode {$dateText}";
    }

    public static function populateItemFromSppds(mixed $sppdIds, string $category, Forms\Set $set, Forms\Get $get, ReimbursementSetting $setting): void
    {
        $ids = is_array($sppdIds) ? array_filter($sppdIds) : [];
        if (empty($ids)) {
            return;
        }

        $sppds = Sppd::with(['employee', 'cost', 'businessTrip'])->whereIn('id', $ids)->get();
        if ($sppds->isEmpty()) {
            return;
        }

        $names = $sppds->map(fn ($s) => $s->employee?->name ?? '-')->values()->all();
        $first = $sppds->first();
        $origin = $first->origin_location ?: 'Jakarta';
        $dest = $first->destination_location ?: ($first->businessTrip?->destination ?? '-');

        $totalAmount = 0.0;
        foreach ($sppds as $sppd) {
            if (! $sppd->cost) {
                continue;
            }
            $totalAmount += $category === 'hotel'
                ? (float) $sppd->cost->hotel_total + (float) $sppd->cost->overseas_hotel_meal
                : (float) $sppd->cost->transport_terminal_total + (float) $sppd->cost->transport_ticket_total + (float) $sppd->cost->transport_local_total + (float) $sppd->cost->overseas_transport;
        }

        $desc = $category === 'hotel'
            ? 'Hotel / Akomodasi an ' . implode(', ', $names) . " di {$dest}"
            : 'Tiket / Transportasi ' . implode(' - ', $names) . " ({$origin} - {$dest})";

        $hasInvoice = ! empty($get('evidence_files'));
        $serviceFeePercent = (float) $setting->transport_service_fee_percent;
        $fee = ($hasInvoice && $serviceFeePercent > 0)
            ? round($totalAmount * ($serviceFeePercent / 100), 0)
            : (float) ($get('service_fee') ?? 0);

        $set('description', $desc);
        $amount = (float) ($get('amount') ?? 0);
        $set('total_amount', $amount + $fee);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('period_label')
                        ->label('Periode')
                        ->searchable()
                        ->sortable()
                        ->weight('bold'),
                    Tables\Columns\TextColumn::make('work_name')
                        ->label('Pekerjaan')
                        ->searchable()
                        ->limit(55),
                    Tables\Columns\TextColumn::make('grand_total')
                        ->label('Total Biaya + Manfee')
                        ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-')
                        ->badge()
                        ->color('success')
                        ->grow(false),
                    RecapTableSupport::statusColumn()->grow(false),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2, 'md' => 4])
                        ->schema([
                            Tables\Columns\TextColumn::make('items_count')
                                ->description('Jumlah Item', position: 'above')
                                ->counts('items')
                                ->badge()
                                ->color('info'),
                            Tables\Columns\TextColumn::make('total_cost')
                                ->description('Total Biaya', position: 'above')
                                ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                            Tables\Columns\TextColumn::make('manfee_amount')
                                ->description('Manfee', position: 'above')
                                ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                            Tables\Columns\TextColumn::make('created_at')
                                ->description('Dibuat Pada', position: 'above')
                                ->dateTime('d/m/Y H:i'),
                        ]),
                ])->collapsible(),
            ])
            ->filters([
                RecapTableSupport::monthYearFilter('created_at', 'period_month'),
            ])
            ->actions(RecapTableSupport::actions('recaps.transport.print'))
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Ringkasan Rekap Tiket & Akomodasi')
                    ->icon('heroicon-o-document-text')
                    ->iconColor('primary')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        Infolists\Components\TextEntry::make('work_name')->label('Pekerjaan'),
                        Infolists\Components\TextEntry::make('period_month')->label('Periode'),
                        Infolists\Components\TextEntry::make('approval_status')
                            ->label('Status Persetujuan')
                            ->badge()
                            ->state(function (TransportAccommodationRecap $record): string {
                                $req = RecapTableSupport::latestApproval($record);
                                if (! $req) {
                                    return 'Belum Diajukan';
                                }
                                if ($req->status === 'approved') {
                                    return 'Disetujui';
                                }
                                if ($req->status === 'rejected') {
                                    return 'Ditolak';
                                }

                                $resolverClass = $req->currentStep()?->policyStep?->resolver_class;
                                if ($resolverClass === \App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver::class) {
                                    return 'Menunggu Division Head Perkasa';
                                }

                                return $resolverClass === \App\Services\Approval\Resolvers\DivisionHeadAuthorityResolver::class
                                    ? 'Menunggu Division Head'
                                    : 'Menunggu Pemeriksaan Manajer';
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'Disetujui' => 'success',
                                'Ditolak' => 'danger',
                                'Menunggu Division Head Perkasa', 'Menunggu Pemeriksaan Manajer', 'Menunggu Division Head' => 'warning',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('total_cost')->label('Total Biaya')->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                        Infolists\Components\TextEntry::make('manfee_amount')
                            ->label('Manfee (' . rtrim(rtrim(number_format((float) ($infolist->getRecord()?->manfee_percent ?? 5), 2, '.', ''), '0'), '.') . '%)')
                            ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                        Infolists\Components\TextEntry::make('grand_total')
                            ->label('Total Biaya & Manfee')
                            ->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-')
                            ->weight('bold')
                            ->color('success'),
                    ]),

                Infolists\Components\Section::make('Rincian Item & Invoice / Evidence')
                    ->icon('heroicon-o-list-bullet')
                    ->iconColor('info')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('items')
                            ->getStateUsing(function (TransportAccommodationRecap $record) {
                                $hrAreaId = static::getHrWorkAreaId();
                                $items = $record->items()->with('sppd.employee')->get();
                                if (! $hrAreaId) {
                                    return $items;
                                }
                                $areaSppdIds = Sppd::whereHas('employee', fn ($eq) => $eq->where('work_area_id', $hrAreaId))
                                    ->pluck('id')
                                    ->map(fn ($id) => strtolower((string) $id))
                                    ->all();
                                $normalizedHrAreaId = strtolower((string) $hrAreaId);

                                return $items->filter(function ($item) use ($normalizedHrAreaId, $areaSppdIds) {
                                    if (! $item->sppd_id && empty($item->sppd_ids)) {
                                        return true;
                                    }
                                    if ($item->sppd && strtolower((string) ($item->sppd->employee?->work_area_id ?? '')) === $normalizedHrAreaId) {
                                        return true;
                                    }
                                    if (is_array($item->sppd_ids)) {
                                        $itemIds = array_map(fn ($id) => strtolower((string) $id), $item->sppd_ids);

                                        return ! empty(array_intersect($itemIds, $areaSppdIds));
                                    }

                                    return false;
                                })->values();
                            })
                            ->label('')
                            ->columns(['default' => 1, 'md' => 4])
                            ->schema([
                                Infolists\Components\TextEntry::make('description')->label('Keterangan')->columnSpan(['default' => 1, 'md' => 2]),
                                Infolists\Components\TextEntry::make('amount')->label('Jumlah')->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                                Infolists\Components\TextEntry::make('service_fee')->label('Service Fee')->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-'),
                                Infolists\Components\TextEntry::make('total_amount')->label('Total Biaya')->formatStateUsing(fn ($state): string => $state !== null ? 'Rp ' . number_format((float) $state, 0, ',', '.') : '-')->weight('bold'),
                                Infolists\Components\TextEntry::make('evidence_files')
                                    ->label('Bukti / Invoice')
                                    ->html()
                                    ->state(function ($record): string {
                                        $files = is_array($record->evidence_files) ? $record->evidence_files : [];
                                        if (empty($files)) {
                                            return '<span class="text-gray-400">Tidak ada lampiran</span>';
                                        }

                                        $links = collect($files)->values()->map(function ($path, $i) {
                                            $url = e(route('attachments.show', ['path' => $path]));
                                            $name = e(basename((string) $path));
                                            $ext = strtoupper((string) pathinfo((string) $path, PATHINFO_EXTENSION));
                                            $label = 'Lampiran ' . ($i + 1) . ($ext ? " ({$ext})" : '');

                                            return "<a href=\"{$url}\" target=\"_blank\" title=\"{$name}\" class=\"inline-flex items-center gap-1 rounded-md bg-primary-50 dark:bg-primary-950/50 px-2.5 py-1 text-xs font-medium text-primary-600 dark:text-primary-400 ring-1 ring-inset ring-primary-500/20 hover:underline\">{$label}</a>";
                                        })->implode('');

                                        return "<div class=\"flex flex-wrap gap-2\">{$links}</div>";
                                    })
                                    ->columnSpanFull(),
                            ]),
                    ]),

                RecapTableSupport::signatureVerificationInfolistSection(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTransportAccommodationRecaps::route('/'),
            'create' => Pages\CreateTransportAccommodationRecap::route('/create'),
            'view' => Pages\ViewTransportAccommodationRecap::route('/{record}'),
            'edit' => Pages\EditTransportAccommodationRecap::route('/{record}/edit'),
        ];
    }
}
