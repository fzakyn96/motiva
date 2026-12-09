<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\SppdRateStandardResource;
use App\Models\ReimbursementSetting;
use App\Models\SppdSetting;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

class SppdSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Perjalanan Dinas';

    protected static ?string $title = 'Pengaturan Perjalanan Dinas';

    protected static ?string $slug = 'sppd-settings';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.sppd-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }

    public function mount(): void
    {
        $setting = SppdSetting::current();
        $reimb = ReimbursementSetting::current();
        $this->form->fill([
            'form_filler_role' => $setting->form_filler_role,
            'transport_service_fee_percent' => $reimb->transport_service_fee_percent,
            'transport_manfee_percent' => $reimb->transport_manfee_percent,
            'travel_manfee_percent' => $reimb->travel_manfee_percent,
            'manfee_rounding_mode' => $reimb->manfee_rounding_mode ?: 'nearest',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Wewenang Pengisian Formulir SPPD')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->iconColor('primary')
                    ->description('Tentukan pihak yang berwenang mengisi dan melengkapi rincian formulir SPPD ketika SPPD masih berstatus draf.')
                    ->schema([
                        Radio::make('form_filler_role')
                            ->label('Pengisi & Pelengkap Formulir SPPD')
                            ->options([
                                'HR' => 'HR (Default) — Formulir SPPD diisi dan dilengkapi oleh HR',
                                'Staff' => 'Staff — Pegawai (Staff) dapat mengisi dan melengkapi formulir SPPD miliknya saat status draf',
                            ])
                            ->helperText('Secara default, HR yang melengkapi seluruh isian formulir SPPD. Ubah ke Staff jika pegawai diperbolehkan melengkapi formulirnya sendiri.')
                            ->required(),
                    ]),

                Section::make('Persentase Service Fee & Management Fee (Manfee)')
                    ->icon('heroicon-o-percent-badge')
                    ->iconColor('info')
                    ->description('Atur persentase Service Fee tiket & akomodasi, batas persentase tertinggi Management Fee untuk Rekap Tiket & Akomodasi serta Rekap Perjalanan Dinas, dan metode pembulatan.')
                    ->schema([
                        TextInput::make('transport_service_fee_percent')
                            ->label('Service Fee Tiket & Akomodasi (%)')
                            ->numeric()
                            ->step('0.01')
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->default(0)
                            ->helperText('Persentase biaya layanan agen per item tiket/hotel pada Rekap Transport & Akomodasi (default 0%).')
                            ->required(),
                        TextInput::make('transport_manfee_percent')
                            ->label('Batas Maksimal Management Fee Tiket & Akomodasi (%)')
                            ->numeric()
                            ->step('0.01')
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->helperText('Persentase tertinggi (default 5%) dari Total Biaya pada Rekap Tiket & Akomodasi.')
                            ->required(),
                        TextInput::make('travel_manfee_percent')
                            ->label('Batas Maksimal Management Fee Perjalanan Dinas (%)')
                            ->numeric()
                            ->step('0.01')
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->helperText('Persentase tertinggi (default 6%) dari Total Biaya Pekerjaan pada Rekap Perjalanan Dinas.')
                            ->required(),
                        Select::make('manfee_rounding_mode')
                            ->label('Pembulatan Nominal Management Fee')
                            ->options([
                                'nearest' => 'Bulat ke Rupiah Terdekat (Standar)',
                                'up' => 'Bulat ke Atas (Ceil)',
                                'down' => 'Bulat ke Bawah (Floor)',
                                'none' => 'Tanpa Pembulatan (2 Desimal)',
                            ])
                            ->default('nearest')
                            ->helperText('Diterapkan saat menghitung nominal Management Fee pada Rekap Transport & Rekap Perjalanan Dinas.')
                            ->required(),
                    ])
                    ->columns(['default' => 1, 'md' => 2]),

                Section::make('Tarif Standar Harian, Hotel & Transport SPPD')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->iconColor('success')
                    ->description('Tarif standar uang makan, uang saku, angkutan setempat, transport bandara/stasiun, dan plafon hotel dikelola secara dinamis per kategori (Office Base / Shift Base).')
                    ->schema([
                        Placeholder::make('rate_standard_link')
                            ->hiddenLabel()
                            ->content(function (): HtmlString {
                                $url = SppdRateStandardResource::canViewAny()
                                    ? SppdRateStandardResource::getUrl('index')
                                    : '#';

                                return new HtmlString(
                                    '<div class="flex flex-wrap items-center justify-between gap-3 text-sm">'
                                    . '<span>Jika ingin mengubah nominal tarif harian, uang makan, uang saku, atau hotel, kelola melalui <strong>Master Tarif Standar SPPD</strong>.</span>'
                                    . '<a href="' . e($url) . '" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-primary-600 text-white text-xs font-semibold hover:bg-primary-500">Buka Master Tarif Standar SPPD →</a>'
                                    . '</div>'
                                );
                            }),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $role = in_array($state['form_filler_role'] ?? 'HR', ['HR', 'Staff'], true)
            ? $state['form_filler_role']
            : 'HR';

        SppdSetting::current()->update([
            'form_filler_role' => $role,
            'allowed_memo_creator_roles' => ['HR'],
        ]);

        ReimbursementSetting::current()->update([
            'transport_service_fee_percent' => (float) ($state['transport_service_fee_percent'] ?? 0),
            'transport_manfee_percent' => (float) ($state['transport_manfee_percent'] ?? 5),
            'travel_manfee_percent' => (float) ($state['travel_manfee_percent'] ?? 6),
            'manfee_rounding_mode' => $state['manfee_rounding_mode'] ?? 'nearest',
        ]);

        Notification::make()
            ->title('Pengaturan Perjalanan Dinas Disimpan')
            ->body("Pengisi formulir SPPD ({$role}) dan persentase Management Fee berhasil diperbarui.")
            ->success()
            ->send();
    }
}

