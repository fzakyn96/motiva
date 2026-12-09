<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SppdCostResource\Pages;
use App\Models\Sppd;
use App\Models\SppdCost;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SppdCostResource extends Resource
{
    protected static ?string $model = Sppd::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';
    protected static ?string $navigationGroup = 'Keuangan';
    protected static ?string $navigationLabel = 'Biaya Perjalanan Dinas';
    protected static ?string $slug = 'sppd-costs';
    protected static ?string $modelLabel = 'Perhitungan Biaya Perjalanan Dinas';
    protected static ?string $pluralModelLabel = 'Perhitungan Biaya Perjalanan Dinas';
    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin', 'HR', 'Staff'])) {
            return true;
        }

        $employeeId = $user->employee?->id;
        if (! $employeeId) {
            return false;
        }

        return Sppd::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereHas('cost')
            ->exists();
    }

    public static function canView(Model $record): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user || ! static::canViewAny()) {
            return false;
        }

        if ($user->hasAnyRole(['Superadmin', 'Admin', 'HR'])) {
            return true;
        }

        return $record instanceof Sppd
            && $record->employee_id
            && (string) $record->employee_id === (string) $user->employee?->id;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return static::getEloquentQuery()->whereDoesntHave('cost')->exists()
            ? 'warning'
            : 'success';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Total SPPD Disetujui untuk Perhitungan Biaya';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        if ($record instanceof Sppd && $record->cost && in_array($record->cost->status, ['pending', 'approved'], true)) {
            return false;
        }

        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) return false;
        if (! $user->hasAnyRole(['Superadmin', 'Admin', 'HR'])) {
            return false;
        }
        if ($user->hasRole('HR') && ! $user->hasAnyRole(['Superadmin', 'Admin'])) {
            $areaId = $user->employee?->work_area_id;
            if ($areaId && $record instanceof Sppd && $record->employee?->work_area_id) {
                return (string) $areaId === (string) $record->employee->work_area_id;
            }
        }

        return true;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('status', 'approved')
            ->with(['employee.position', 'employee.department', 'cost', 'businessTrip.memo', 'businessTrip.sppds']);

        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if ($user && ! $user->hasAnyRole(['Superadmin', 'Admin', 'HR'])) {
            $employeeId = $user->employee?->id;
            if (! $employeeId) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('employee_id', $employeeId)->whereHas('cost');
        }

        if ($user && ! $user->hasAnyRole(['Superadmin', 'Admin']) && $user->employee?->work_area_id) {
            $areaId = (string) $user->employee->work_area_id;
            $query->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $areaId));
        }

        return $query;
    }

    public static function calculateAllTotals(Forms\Set $set, Forms\Get $get): void
    {
        // 1. Transport
        $tTerminal = (int) round((float) ($get('transport_terminal_qty') ?: 0) * (float) ($get('transport_terminal_rate') ?: 0));
        $set('transport_terminal_total', $tTerminal);

        $tTicket = (int) round((float) ($get('transport_ticket_qty') ?: 0) * (float) ($get('transport_ticket_rate') ?: 0));
        $set('transport_ticket_total', $tTicket);

        $tLocal = (int) round((float) ($get('transport_local_qty') ?: 0) * (float) ($get('transport_local_rate') ?: 0));
        $set('transport_local_total', $tLocal);

        $subtotalTransport = $tTerminal + $tTicket + $tLocal;
        $set('subtotal_transport', $subtotalTransport);

        // 2. Jenis Biaya (Harian)
        $tHotel = (int) round((float) ($get('hotel_qty') ?: 0) * (float) ($get('hotel_rate') ?: 0));
        $set('hotel_total', $tHotel);

        $tMeal = (int) round((float) ($get('meal_qty') ?: 0) * (float) ($get('meal_rate') ?: 0));
        $set('meal_total', $tMeal);

        $tMealReimburse = (int) round((float) ($get('meal_reimbursement_qty') ?: 0) * (float) ($get('meal_reimbursement_rate') ?: 0));
        $set('meal_reimbursement_total', $tMealReimburse);

        $tTransit = (int) round((float) ($get('local_transit_qty') ?: 0) * (float) ($get('local_transit_rate') ?: 0));
        $set('local_transit_total', $tTransit);

        $tPocket = (int) round((float) ($get('pocket_money_qty') ?: 0) * (float) ($get('pocket_money_rate') ?: 0));
        $set('pocket_money_total', $tPocket);

        $overseas = (int) round(
            (float) ($get('overseas_daily_allowance') ?: 0) +
            (float) ($get('overseas_hotel_meal') ?: 0) +
            (float) ($get('overseas_transport') ?: 0) +
            (float) ($get('overseas_pocket_money') ?: 0) +
            (float) ($get('overseas_monthly_allowance') ?: 0)
        );

        $subtotalPerDiem = $tHotel + $tMeal + $tMealReimburse + $tTransit + $tPocket + $overseas;
        $set('subtotal_per_diem', $subtotalPerDiem);

        // 3. Biaya Lain
        $subtotalOther = (int) round(
            (float) ($get('other_airport_tax') ?: 0) +
            (float) ($get('other_laundry') ?: 0) +
            (float) ($get('other_equipment') ?: 0) +
            (float) ($get('other_book_paper') ?: 0) +
            (float) ($get('other_assessor') ?: 0) +
            (float) ($get('other_car_rental') ?: 0) +
            (float) ($get('other_baggage') ?: 0) +
            (float) ($get('other_toll_fuel_parking') ?: 0)
        );
        $set('subtotal_other', $subtotalOther);

        // Grand Total
        $totalCost = $subtotalTransport + $subtotalPerDiem + $subtotalOther;
        $set('total_cost', $totalCost);
    }

    public static function getCostFormSchema(): array
    {
        return [
            Forms\Components\Section::make('Ketentuan Tarif Standar (ST-JTK-05)')
                ->icon('heroicon-o-adjustments-horizontal')
                ->iconColor('primary')
                ->description('Pilih kategori ketentuan standar biaya perjalanan dinas dan durasi hari dinas.')
                ->collapsible()
                ->schema([
                    Forms\Components\Fieldset::make('Kategori Standar & Durasi Penugasan')
                        ->schema([
                            Forms\Components\Radio::make('base_type')
                                ->label('Kategori Standar Perhitungan Tarif')
                                ->options(fn () => \App\Models\SppdRateStandard::getCategoryOptions())
                                ->default('office_base_stay')
                                ->live()
                                ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                    $days = (int) ($get('official_days') ?: 1);
                                    $defaults = SppdCost::getDefaultRates($state ?: 'office_base_stay', $days);
                                    foreach ($defaults as $key => $val) {
                                        $set($key, $val);
                                    }
                                    static::calculateAllTotals($set, $get);
                                })
                                ->columnSpan(['default' => 1, 'md' => 2]),

                            Forms\Components\TextInput::make('official_days')
                                ->label('Durasi Hari Dinas')
                                ->prefixIcon('heroicon-m-calendar-days')
                                ->suffix('Hari')
                                ->helperText('Mengubah durasi hari otomatis menyesuaikan frekuensi komponen harian.')
                                ->numeric()
                                ->default(1)
                                ->minValue(1)
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                    $days = max(1, (int) $state);
                                    $baseType = $get('base_type') ?: 'office_base_stay';
                                    $defaults = SppdCost::getDefaultRates($baseType, $days);
                                    foreach (['meal_qty', 'pocket_money_qty', 'hotel_qty', 'transport_terminal_qty', 'local_transit_qty'] as $qtyKey) {
                                        if (isset($defaults[$qtyKey])) {
                                            $set($qtyKey, $defaults[$qtyKey]);
                                        }
                                    }
                                    static::calculateAllTotals($set, $get);
                                })
                                ->columnSpan(1),
                        ])
                        ->columns(['default' => 1, 'md' => 3]),
                ]),

            // 1. BIAYA TRANSPORT
            Forms\Components\Section::make('1. Biaya Transportasi')
                ->icon('heroicon-o-truck')
                ->iconColor('info')
                ->description('Rincian transportasi dari/ke terminal/bandara, sarana transportasi utama, dan di tempat tujuan.')
                ->collapsible()
                ->schema([
                    Forms\Components\Fieldset::make('Komponen Transportasi')
                        ->schema([
                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('transport_terminal_qty')
                                        ->label('Terminal / Bandara (Qty)')
                                        ->suffix('Kali')
                                        ->numeric()
                                        ->default(2)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_terminal_rate')
                                        ->label('Tarif Satuan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(100000)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_terminal_total')
                                        ->label('Subtotal Terminal / Bandara')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('transport_terminal'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('transport_ticket_qty')
                                        ->label('Sarana Transportasi Utama (Qty)')
                                        ->suffix('Tiket')
                                        ->numeric()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_ticket_rate')
                                        ->label('Tarif Tiket / Biaya')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_ticket_total')
                                        ->label('Subtotal Sarana Transportasi')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('transport_ticket'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('transport_local_qty')
                                        ->label('Transport di Tempat Tujuan (Qty)')
                                        ->suffix('Kali')
                                        ->numeric()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_local_rate')
                                        ->label('Tarif Satuan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('transport_local_total')
                                        ->label('Subtotal di Tempat Tujuan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('transport_local'),
                        ])
                        ->columns(1),

                    Forms\Components\TextInput::make('subtotal_transport')
                        ->label('Jumlah Jenis Biaya Transportasi')
                        ->prefixIcon('heroicon-m-calculator')
                        ->numeric()
                        ->prefix('Rp')->integer()
                        ->disabled()
                        ->dehydrated()
                        ->extraAttributes(['class' => 'font-bold']),
                ]),

            // 2. JENIS BIAYA (HARIAN)
            Forms\Components\Section::make('2. Jenis Biaya (Biaya Harian Dinas)')
                ->icon('heroicon-o-calendar-days')
                ->iconColor('primary')
                ->description('Rincian biaya penginapan, uang makan, uang saku, dan angkutan setempat.')
                ->collapsible()
                ->schema([
                    Forms\Components\Fieldset::make('Komponen Biaya Harian Dalam Negeri')
                        ->schema([
                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('hotel_qty')
                                        ->label('Hotel / Penginapan')
                                        ->suffix('Malam')
                                        ->numeric()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('hotel_rate')
                                        ->label('Tarif Hotel per Malam')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('hotel_total')
                                        ->label('Subtotal Hotel')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('hotel'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('meal_qty')
                                        ->label('Uang Makan')
                                        ->suffix('Hari')
                                        ->numeric()
                                        ->default(1)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('meal_rate')
                                        ->label('Tarif Uang Makan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(145000)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('meal_total')
                                        ->label('Subtotal Uang Makan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('meal'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('meal_reimbursement_qty')
                                        ->label('Penggantian Makan (Kuitansi)')
                                        ->suffix('Kali')
                                        ->numeric()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('meal_reimbursement_rate')
                                        ->label('Tarif Penggantian')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('meal_reimbursement_total')
                                        ->label('Subtotal Penggantian Makan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('meal_reimbursement'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('local_transit_qty')
                                        ->label('Uang Angkutan Setempat')
                                        ->suffix('Kali')
                                        ->numeric()
                                        ->default(1)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('local_transit_rate')
                                        ->label('Tarif Angkutan')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(75000)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('local_transit_total')
                                        ->label('Subtotal Angkutan Setempat')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('local_transit'),

                            Forms\Components\Grid::make(['default' => 1, 'md' => 3])
                                ->schema([
                                    Forms\Components\TextInput::make('pocket_money_qty')
                                        ->label('Uang Saku / Lumpsum')
                                        ->suffix('Hari')
                                        ->numeric()
                                        ->default(1)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('pocket_money_rate')
                                        ->label('Tarif Uang Saku')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->default(120000)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                    Forms\Components\TextInput::make('pocket_money_total')
                                        ->label('Subtotal Uang Saku')
                                        ->numeric()
                                        ->prefix('Rp')->integer()
                                        ->disabled()
                                        ->dehydrated(),
                                ]),
                            static::componentEvidenceUpload('pocket_money'),
                        ])
                        ->columns(1),

                    Forms\Components\Section::make('Komponen Luar Negeri (Jika Ada)')
                        ->icon('heroicon-o-globe-alt')
                        ->iconColor('warning')
                        ->description('Isi bagian ini hanya untuk penugasan perjalanan dinas luar negeri.')
                        ->schema([
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('overseas_daily_allowance')
                                    ->label('Daily Allowance LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('overseas_daily_allowance'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('overseas_hotel_meal')
                                    ->label('Penginapan & Makan LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('overseas_hotel_meal'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('overseas_transport')
                                    ->label('Transport Lokal LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('overseas_transport'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('overseas_pocket_money')
                                    ->label('Uang Saku LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('overseas_pocket_money'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('overseas_monthly_allowance')
                                    ->label('Monthly Allowance LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('overseas_monthly_allowance'),
                            ]),
                        ])
                        ->columns(['default' => 1, 'md' => 2])
                        ->collapsed(),

                    Forms\Components\TextInput::make('subtotal_per_diem')
                        ->label('Jumlah Jenis Biaya Harian')
                        ->prefixIcon('heroicon-m-calculator')
                        ->numeric()
                        ->prefix('Rp')->integer()
                        ->disabled()
                        ->dehydrated()
                        ->extraAttributes(['class' => 'font-bold']),
                ]),

            // 3. BIAYA LAIN
            Forms\Components\Section::make('3. Biaya Lain-Lain')
                ->icon('heroicon-o-receipt-percent')
                ->iconColor('warning')
                ->description('Biaya pendukung lain yang sah dan dapat dipertanggungjawabkan.')
                ->collapsible()
                ->schema([
                    Forms\Components\Fieldset::make('Rincian Komponen Biaya Lain')
                        ->schema([
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_airport_tax')
                                    ->label('Airport Tax')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_airport_tax'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_laundry')
                                    ->label('Cuci Pakaian (Laundry)')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_laundry'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_equipment')
                                    ->label('Tunjangan Perlengkapan LN')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_equipment'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_book_paper')
                                    ->label('Uang Buku & Karya Tulis')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_book_paper'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_assessor')
                                    ->label('Jamuan untuk Tim Assesor')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_assessor'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_car_rental')
                                    ->label('Sewa Mobil')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_car_rental'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_baggage')
                                    ->label('Over Baggage')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_baggage'),
                            ]),
                            Forms\Components\Group::make([
                                Forms\Components\TextInput::make('other_toll_fuel_parking')
                                    ->label('Tol, BBM dan Parkir')
                                    ->numeric()->prefix('Rp')->integer()->default(0)->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, Forms\Set $set, Forms\Get $get) => static::calculateAllTotals($set, $get)),
                                static::componentEvidenceUpload('other_toll_fuel_parking'),
                            ]),
                        ])
                        ->columns(['default' => 1, 'md' => 2]),

                    Forms\Components\TextInput::make('subtotal_other')
                        ->label('Jumlah Biaya Lain-Lain')
                        ->prefixIcon('heroicon-m-calculator')
                        ->numeric()
                        ->prefix('Rp')->integer()
                        ->disabled()
                        ->dehydrated()
                        ->extraAttributes(['class' => 'font-bold']),
                ]),

            // 4. RINGKASAN TOTAL
            Forms\Components\Section::make('Ringkasan Akhir & Total Biaya')
                ->icon('heroicon-o-check-badge')
                ->iconColor('success')
                ->description('Total keseluruhan biaya perjalanan dinas (Transport + Biaya Harian + Biaya Lain) serta catatan tambahan.')
                ->schema([
                    Forms\Components\TextInput::make('total_cost')
                        ->label('Total Biaya')
                        ->prefixIcon('heroicon-m-banknotes')
                        ->numeric()
                        ->prefix('Rp')->integer()
                        ->disabled()
                        ->dehydrated()
                        ->required()
                        ->extraAttributes(['class' => 'text-lg font-bold text-success-600 dark:text-success-400']),
                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan Tambahan')
                        ->placeholder('Tambahkan catatan atau keterangan khusus perhitungan ini...')
                        ->rows(3),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ];
    }

    protected static function componentEvidenceUpload(string $componentKey): Forms\Components\FileUpload
    {
        $meta = SppdCost::evidenceComponents()[$componentKey];
        $directory = $meta['directory'];

        return Forms\Components\FileUpload::make("component_evidences.{$componentKey}")
            ->label("Evidence {$meta['label']} (Foto / PDF)")
            ->multiple()
            ->reorderable()
            ->appendFiles()
            ->disk('public')
            ->directory(function () use ($directory): string {
                $parts = explode('/', $directory, 2);
                $ym = now()->format('Y/m');

                return count($parts) === 2
                    ? "{$parts[0]}/{$ym}/{$parts[1]}"
                    : "{$directory}/{$ym}";
            })
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->maxSize(5120)
            ->openable()
            ->downloadable()
            ->helperText('Unggah foto atau PDF (JPG/JPEG/PNG/WEBP/PDF, maks. 5 MB per file).');
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::getCostFormSchema());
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
                        ->description(function (Sppd $record) {
                            $pos = $record->employee?->position?->name ?? 'Pegawai';
                            $nip = $record->employee?->identity_number;
                            return $nip ? "{$pos} • {$nip}" : $pos;
                        })
                        ->searchable(),
                    Tables\Columns\TextColumn::make('businessTrip.memo.nomor_memo')
                        ->label('Nomor Memo')
                        ->badge()
                        ->color('gray')
                        ->placeholder('Tanpa Memo')
                        ->searchable()
                        ->grow(false),
                    Tables\Columns\TextColumn::make('destination_location')
                        ->label('Tujuan')
                        ->icon('heroicon-m-map-pin')
                        ->placeholder('-')
                        ->searchable(),
                    Tables\Columns\TextColumn::make('cost_status')
                        ->label('Status Biaya')
                        ->badge()
                        ->grow(false)
                        ->state(function (Sppd $record): string {
                            if (! $record->cost) {
                                return 'Belum Dihitung';
                            }

                            return match ($record->cost->status) {
                                'approved' => 'Disetujui Manajer',
                                'pending' => 'Menunggu Manajer',
                                'rejected' => 'Ditolak',
                                default => 'Draf (Belum Diajukan)',
                            };
                        })
                        ->color(function (Sppd $record): string {
                            if (! $record->cost) {
                                return 'warning';
                            }

                            return match ($record->cost->status) {
                                'approved' => 'success',
                                'pending' => 'info',
                                'rejected' => 'danger',
                                default => 'gray',
                            };
                        })
                        ->icon(function (Sppd $record): string {
                            if (! $record->cost) {
                                return 'heroicon-m-clock';
                            }

                            return match ($record->cost->status) {
                                'approved' => 'heroicon-m-check-badge',
                                'pending' => 'heroicon-m-clock',
                                'rejected' => 'heroicon-m-x-circle',
                                default => 'heroicon-m-document',
                            };
                        }),
                    Tables\Columns\TextColumn::make('total_cost')
                        ->label('Total Biaya')
                        ->weight('bold')
                        ->grow(false)
                        ->alignEnd()
                        ->state(fn (Sppd $record) => $record->cost ? 'Rp ' . number_format($record->cost->total_cost, 0, ',', '.') : '-'),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2, 'md' => 4])
                        ->schema([
                            Tables\Columns\TextColumn::make('sppd_number')
                                ->description('Nomor SPPD', position: 'above')
                                ->weight('medium')
                                ->placeholder('-'),
                            Tables\Columns\TextColumn::make('agenda')
                                ->description('Agenda Penugasan', position: 'above')
                                ->state(fn (Sppd $record) => $record->assignment_purpose ?: ($record->businessTrip?->memo?->agenda ?? '-')),
                            Tables\Columns\TextColumn::make('period')
                                ->description('Jadwal Dinas', position: 'above')
                                ->state(function (Sppd $record) {
                                    $start = $record->departure_date ? \Carbon\Carbon::parse($record->departure_date)->format('d M Y') : '-';
                                    $end = $record->return_date ? \Carbon\Carbon::parse($record->return_date)->format('d M Y') : '-';
                                    $days = $record->total_days ?? 1;
                                    return "{$start} s/d {$end} ({$days} Hari)";
                                }),
                            Tables\Columns\TextColumn::make('cost_breakdown')
                                ->description('Rincian Biaya (Transport • Harian • Lain)', position: 'above')
                                ->state(function (Sppd $record) {
                                    if (! $record->cost) {
                                        return 'Belum dihitung';
                                    }
                                    $t = number_format($record->cost->subtotal_transport, 0, ',', '.');
                                    $h = number_format($record->cost->subtotal_per_diem, 0, ',', '.');
                                    $l = number_format($record->cost->subtotal_other, 0, ',', '.');
                                    return "Rp {$t} • Rp {$h} • Rp {$l}";
                                }),
                        ]),
                ])->collapsible(),
            ])
            ->defaultSort('id', 'desc')
            ->groups([
                Tables\Grouping\Group::make('businessTrip.memo.nomor_memo')
                    ->label('Nomor Memo')
                    ->collapsible(),
            ])
            ->filters([
                \App\Filament\Admin\Support\RecapTableSupport::monthYearFilter('departure_date'),
                Tables\Filters\SelectFilter::make('business_trip_id')
                    ->label('Nomor Memo')
                    ->options(function (): array {
                        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
                        $areaId = ($user && ! $user->hasAnyRole(['Superadmin', 'Admin'])) ? $user->employee?->work_area_id : null;

                        return \App\Models\BusinessTrip::whereHas('sppds', function (Builder $q) use ($areaId) {
                            $q->where('status', 'approved');
                            if ($areaId) {
                                $q->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $areaId));
                            }
                        })
                            ->with(['memo'])
                            ->withCount(['sppds as approved_sppds_count' => function (Builder $q) use ($areaId) {
                                $q->where('status', 'approved');
                                if ($areaId) {
                                    $q->whereHas('employee', fn (Builder $eq) => $eq->where('work_area_id', $areaId));
                                }
                            }])
                            ->orderByDesc('id')
                            ->get()
                            ->mapWithKeys(function (\App\Models\BusinessTrip $trip): array {
                                $noMemo = $trip->memo?->nomor_memo ?: ('Trip #' . $trip->id);
                                $agenda = $trip->memo?->agenda ?: ($trip->activity_name ?: '-');
                                return [$trip->id => "{$noMemo} — {$agenda} ({$trip->approved_sppds_count} Peserta)"];
                            })
                            ->all();
                    })
                    ->searchable(),
                Tables\Filters\SelectFilter::make('base_type')
                    ->label('Kategori Tarif')
                    ->options(fn () => \App\Models\SppdRateStandard::getCategoryNames())
                    ->query(fn (Builder $query, array $data) => ! empty($data['value']) ? $query->whereHas('cost', fn ($q) => $q->where('base_type', $data['value'])) : $query),
            ])
            ->actions([
                Tables\Actions\Action::make('submit')
                    ->label('Ajukan')
                    ->icon('heroicon-o-paper-airplane')
                    ->button()
                    ->size('sm')
                    ->color('success')
                    ->visible(fn (Sppd $record): bool => $record->cost !== null
                        && in_array($record->cost->status, ['draft', 'rejected'], true)
                        && static::canEdit($record))
                    ->requiresConfirmation()
                    ->modalHeading('Ajukan Biaya SPPD untuk Persetujuan')
                    ->modalDescription(function (Sppd $record): string {
                        $empName = $record->employee?->name ?? 'Pegawai';
                        $total = 'Rp ' . number_format((float) ($record->cost?->grand_total ?: $record->cost?->total_cost ?: 0), 0, ',', '.');

                        return "Anda akan mengajukan rincian Biaya SPPD atas nama {$empName} sebesar {$total}. Setelah diajukan, rincian biaya tidak dapat diubah lagi dan notifikasi persetujuan akan dikirim ke Manajer serta pegawai yang ditugaskan.";
                    })
                    ->modalSubmitActionLabel('Ya, Ajukan')
                    ->action(function (Sppd $record): void {
                        if (! $record->cost || ! in_array($record->cost->status, ['draft', 'rejected'], true)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Pengajuan Tidak Valid')
                                ->body('Biaya SPPD belum dirinci atau sudah diajukan sebelumnya.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $requesterEmployee = (\Filament\Facades\Filament::auth()->user() ?? auth()->user())?->employee;
                        $record->cost->ensureApprovalRequestExists($requesterEmployee);

                        $empName = $record->employee?->name ?? 'Pegawai';
                        $total = 'Rp ' . number_format((float) ($record->cost->grand_total ?: $record->cost->total_cost ?: 0), 0, ',', '.');

                        \Filament\Notifications\Notification::make()
                            ->title('Biaya SPPD Berhasil Diajukan')
                            ->body("Rincian biaya SPPD {$empName} ({$total}) telah diajukan ke Manajer dan pegawai yang ditugaskan.")
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('view_detail')
                    ->label('Lihat')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('gray')
                    ->visible(fn (Sppd $record): bool => $record->cost !== null)
                    ->url(fn (Sppd $record): string => static::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('employee_sign_cost')
                    ->label('Setujui & Tandatangani')
                    ->icon('heroicon-o-check-badge')
                    ->button()
                    ->size('sm')
                    ->color('success')
                    ->visible(fn (Sppd $record): bool => SppdResource::canEmployeeSignCost($record))
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-clipboard-document-check')
                    ->modalHeading('Konfirmasi Persetujuan & Tanda Tangan Biaya SPPD')
                    ->modalDescription(function (Sppd $record): string {
                        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
                        if (! $user?->hasConfiguredSignature()) {
                            return 'PERHATIAN: Anda belum mengatur tanda tangan digital. Silakan atur tanda tangan terlebih dahulu di menu Pengaturan Tanda Tangan.';
                        }
                        $total = 'Rp ' . number_format((float) ($record->cost?->grand_total ?: $record->cost?->total_cost ?: 0), 0, ',', '.');

                        return "Total rincian biaya SPPD Anda sebesar {$total}. Dengan menekan tombol di bawah, Anda menyetujui rincian biaya dan membubuhkan tanda tangan digital Anda.";
                    })
                    ->modalSubmitActionLabel('Ya, Setujui & Tandatangani')
                    ->modalCancelActionLabel('Batal')
                    ->action(fn (Sppd $record) => SppdResource::performEmployeeCostSignature($record)),
                Tables\Actions\Action::make('calculate')
                    ->label('Hitung Biaya')
                    ->icon('heroicon-o-calculator')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->visible(fn (Sppd $record): bool => $record->cost === null && static::canEdit($record))
                    ->url(fn (Sppd $record) => static::getUrl('calculate', ['record' => $record])),
                Tables\Actions\Action::make('edit_cost')
                    ->label('Ubah Biaya')
                    ->icon('heroicon-o-pencil-square')
                    ->button()
                    ->size('sm')
                    ->color('warning')
                    ->visible(fn (Sppd $record): bool => $record->cost !== null && static::canEdit($record))
                    ->url(fn (Sppd $record) => static::getUrl('calculate', ['record' => $record])),
                Tables\Actions\Action::make('bulk_memo_calculate')
                    ->label('Masal (Per No Memo)')
                    ->icon('heroicon-o-squares-plus')
                    ->button()
                    ->size('sm')
                    ->color(\Filament\Support\Colors\Color::Indigo)
                    ->tooltip('Isi rincian biaya & evidence sekaligus untuk peserta dalam Nomor Memo yang sama')
                    ->visible(function (Sppd $record): bool {
                        if (! static::canEdit($record) || ! $record->business_trip_id) {
                            return false;
                        }
                        if ($record->relationLoaded('businessTrip') && $record->businessTrip && $record->businessTrip->relationLoaded('sppds')) {
                            return $record->businessTrip->sppds->where('status', 'approved')->count() > 1;
                        }

                        return Sppd::where('business_trip_id', $record->business_trip_id)
                            ->where('status', 'approved')
                            ->count() > 1;
                    })
                    ->url(fn (Sppd $record) => static::getUrl('calculate', ['record' => $record, 'bulk_memo' => 1])),
                Tables\Actions\Action::make('print')
                    ->label('Cetak')
                    ->icon('heroicon-o-printer')
                    ->button()
                    ->size('sm')
                    ->color('info')
                    ->visible(fn (Sppd $record) => $record->cost !== null)
                    ->url(fn (Sppd $record) => route('sppd-costs.print', $record->cost))
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('bulk_submit')
                        ->label('Ajukan Terpilih')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('success')
                        ->deselectRecordsAfterCompletion()
                        ->requiresConfirmation()
                        ->modalHeading('Ajukan Biaya SPPD Terpilih untuk Persetujuan')
                        ->modalDescription('Pastikan seluruh rincian biaya SPPD yang dipilih sudah dihitung dan sesuai. Setelah diajukan, rincian biaya tidak dapat diubah lagi dan akan dikirim ke Manajer serta pegawai yang ditugaskan.')
                        ->modalSubmitActionLabel('Ya, Ajukan Terpilih')
                        ->visible(function (): bool {
                            $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();

                            return $user?->hasAnyRole(['HR', 'Admin', 'Superadmin']) ?? false;
                        })
                        ->action(function (\Illuminate\Support\Collection $records, Tables\Actions\BulkAction $action): void {
                            $uncalculatedNames = [];
                            $invalidStatusNames = [];
                            $unauthorizedNames = [];
                            $eligibleSppds = [];

                            foreach ($records as $sppd) {
                                if (! $sppd instanceof Sppd) {
                                    continue;
                                }

                                $label = $sppd->employee?->name ?? ('SPPD #' . $sppd->id);

                                if (! $sppd->cost) {
                                    $uncalculatedNames[] = $label;
                                    continue;
                                }

                                if (! in_array($sppd->cost->status, ['draft', 'rejected'], true)) {
                                    $statusLabel = $sppd->cost->status === 'approved' ? 'Disetujui Manajer' : 'Menunggu Manajer';
                                    $invalidStatusNames[] = "{$label} ({$statusLabel})";
                                    continue;
                                }

                                if (! static::canEdit($sppd)) {
                                    $unauthorizedNames[] = $label;
                                    continue;
                                }

                                $eligibleSppds[] = $sppd;
                            }

                            if (! empty($uncalculatedNames) || ! empty($invalidStatusNames) || ! empty($unauthorizedNames)) {
                                $messages = [];
                                if (! empty($uncalculatedNames)) {
                                    $messages[] = 'Biaya SPPD belum dihitung: ' . implode(', ', $uncalculatedNames) . '.';
                                }
                                if (! empty($invalidStatusNames)) {
                                    $messages[] = 'Biaya SPPD sudah diajukan/disetujui: ' . implode(', ', $invalidStatusNames) . '.';
                                }
                                if (! empty($unauthorizedNames)) {
                                    $messages[] = 'Tidak memiliki akses pengajuan untuk: ' . implode(', ', $unauthorizedNames) . '.';
                                }

                                \Filament\Notifications\Notification::make()
                                    ->title('Pengajuan Massal Dibatalkan')
                                    ->body(implode(' ', $messages) . ' Silakan lengkapi rincian biaya atau hapus centang pada data tersebut.')
                                    ->danger()
                                    ->send();

                                $action->halt();

                                return;
                            }

                            $requesterEmployee = (\Filament\Facades\Filament::auth()->user() ?? auth()->user())?->employee;
                            $submitted = 0;

                            foreach ($eligibleSppds as $sppd) {
                                $sppd->cost->ensureApprovalRequestExists($requesterEmployee);
                                $submitted++;
                            }

                            \Filament\Notifications\Notification::make()
                                ->title('Pengajuan Massal Biaya SPPD Berhasil')
                                ->body("{$submitted} rincian Biaya SPPD berhasil diajukan ke Manajer dan pegawai yang ditugaskan.")
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Ringkasan Penugasan & Biaya SPPD')
                    ->icon('heroicon-o-calculator')
                    ->iconColor('primary')
                    ->schema([
                        Infolists\Components\TextEntry::make('sppd_number')
                            ->label('Nomor SPPD')
                            ->badge()
                            ->color('info')
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('employee.name')
                            ->label('Pegawai yang Ditugaskan')
                            ->weight('bold'),
                        Infolists\Components\TextEntry::make('businessTrip.memo.nomor_memo')
                            ->label('Nomor Memo')
                            ->badge()
                            ->color('gray')
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('destination_location')
                            ->label('Tujuan Penugasan')
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('cost.status')
                            ->label('Status Persetujuan Biaya')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'approved' => 'Disetujui Manajer',
                                'pending' => 'Menunggu Manajer',
                                'rejected' => 'Ditolak',
                                default => 'Belum Dihitung',
                            })
                            ->color(fn (?string $state): string => match ($state) {
                                'approved' => 'success',
                                'pending' => 'warning',
                                'rejected' => 'danger',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('employee_sign_status')
                            ->label('Tanda Tangan Pegawai')
                            ->badge()
                            ->state(function (Sppd $record): string {
                                if (! $record->cost) {
                                    return '-';
                                }
                                $signed = \App\Models\DocumentSignature::where('document_type', SppdCost::class)
                                    ->where('document_id', $record->cost->id)
                                    ->where('role_type', 'requester')
                                    ->exists();

                                return $signed ? 'Sudah Ditandatangani' : 'Belum Ditandatangani';
                            })
                            ->color(fn (string $state): string => $state === 'Sudah Ditandatangani' ? 'success' : 'warning'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Infolists\Components\Section::make('Rincian Komponen Biaya SPPD')
                    ->icon('heroicon-o-list-bullet')
                    ->iconColor('info')
                    ->visible(fn (Sppd $record): bool => $record->cost !== null)
                    ->schema([
                        Infolists\Components\TextEntry::make('cost.subtotal_transport')
                            ->label('Biaya Transport')
                            ->weight('bold')
                            ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.')),
                        Infolists\Components\TextEntry::make('cost.subtotal_per_diem')
                            ->label('Uang Harian / Hotel')
                            ->weight('bold')
                            ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.')),
                        Infolists\Components\TextEntry::make('cost.subtotal_other')
                            ->label('Biaya Lainnya')
                            ->weight('bold')
                            ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.')),
                        Infolists\Components\TextEntry::make('cost_grand_total')
                            ->label('Total Keseluruhan')
                            ->badge()
                            ->color('success')
                            ->state(fn (Sppd $record): string => 'Rp ' . number_format((float) ($record->cost?->grand_total ?: $record->cost?->total_cost ?: 0), 0, ',', '.')),
                        Infolists\Components\TextEntry::make('cost.official_days')
                            ->label('Lama Dinas')
                            ->formatStateUsing(fn ($state): string => ($state ?? 0) . ' Hari'),
                        Infolists\Components\TextEntry::make('cost.notes')
                            ->label('Catatan')
                            ->placeholder('-'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSppdCosts::route('/'),
            'view' => Pages\ViewSppdCost::route('/{record}'),
            'calculate' => Pages\CalculateSppdCost::route('/{record}/calculate'),
        ];
    }
}
