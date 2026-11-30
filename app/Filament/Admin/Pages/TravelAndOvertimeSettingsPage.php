<?php

namespace App\Filament\Admin\Pages;

use App\Models\OvertimeSetting;
use App\Models\ReimbursementSetting;
use App\Models\SppdSetting;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class TravelAndOvertimeSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Dinas & Lembur';

    protected static ?string $title = 'Pengaturan Perjalanan Dinas & Lembur';

    protected static ?string $slug = 'travel-overtime-settings';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.travel-and-overtime-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = (\Filament\Facades\Filament::getCurrentPanel() ? \Filament\Facades\Filament::auth()->user() : null) ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }

    public function mount(): void
    {
        $sppd = SppdSetting::current();
        $reimb = ReimbursementSetting::current();
        $overtime = OvertimeSetting::current();

        $this->form->fill([
            'form_filler_role' => $sppd->form_filler_role,
            'transport_manfee_percent' => $reimb->transport_manfee_percent,
            'travel_manfee_percent' => $reimb->travel_manfee_percent,
            'allowed_creator_roles' => $overtime->getAllowedRoles(),
            'fs_number' => $overtime->fs_number ?: '05',
            'revision_number' => $overtime->revision_number ?: '01',
            'max_daily_hours_weekday' => $overtime->max_daily_hours_weekday ?: 4.0,
            'max_weekly_hours' => $overtime->max_weekly_hours ?: 18.0,
            'compliance_mode' => $overtime->compliance_mode ?: 'warning',
            'compliance_notes' => $overtime->compliance_notes,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Tabs::make('Pengaturan')
                    ->tabs([
                        Tabs\Tab::make('Perjalanan Dinas (SPPD & Fee)')
                            ->icon('heroicon-o-briefcase')
                            ->schema([
                                Section::make('Wewenang Pengisian Formulir SPPD')
                                    ->icon('heroicon-o-clipboard-document-check')
                                    ->iconColor('primary')
                                    ->description('Tentukan pihak yang berwenang mengisi dan melengkapi rincian formulir SPPD ketika masih berstatus draf.')
                                    ->schema([
                                        Radio::make('form_filler_role')
                                            ->label('Pengisi & Pelengkap Formulir SPPD')
                                            ->options([
                                                'HR' => 'HR (Default) — Formulir SPPD diisi dan dilengkapi oleh HR',
                                                'Staff' => 'Staff — Pegawai (Staff) dapat mengisi dan melengkapi formulir SPPD miliknya saat status draf',
                                            ])
                                            ->required(),
                                    ]),

                                Section::make('Persentase Management Fee (Manfee)')
                                    ->icon('heroicon-o-percent-badge')
                                    ->iconColor('info')
                                    ->description('Batas persentase tertinggi Management Fee untuk Rekap Tiket & Akomodasi serta Rekap Perjalanan Dinas.')
                                    ->schema([
                                        TextInput::make('transport_manfee_percent')
                                            ->label('Batas Maksimal Management Fee Tiket & Akomodasi (%)')
                                            ->numeric()
                                            ->step('0.01')
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('travel_manfee_percent')
                                            ->label('Batas Maksimal Management Fee Perjalanan Dinas (%)')
                                            ->numeric()
                                            ->step('0.01')
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->suffix('%')
                                            ->required(),
                                    ])
                                    ->columns(['default' => 1, 'md' => 2]),
                            ]),

                        Tabs\Tab::make('Kerja Lembur (SPKL & PP 35/2021)')
                            ->icon('heroicon-o-clock')
                            ->schema([
                                Section::make('Wewenang Pembuatan Perintah Kerja Lembur (Bagian A)')
                                    ->icon('heroicon-o-user-group')
                                    ->iconColor('primary')
                                    ->schema([
                                        CheckboxList::make('allowed_creator_roles')
                                            ->label('Peran yang Berwenang Membuat Perintah Lembur')
                                            ->options([
                                                'HR' => 'HR — Human Resources dapat membuat dan mengajukan SPKL',
                                                'Manager' => 'Manajer — Manajer Area dapat membuat dan mengajukan SPKL',
                                                'Supervisor' => 'Supervisor (SPV) — Supervisor dapat membuat dan mengajukan SPKL',
                                            ])
                                            ->required()
                                            ->columns(1),
                                    ]),

                                Section::make('Identitas Template Formulir (PDF)')
                                    ->icon('heroicon-o-document-text')
                                    ->iconColor('info')
                                    ->schema([
                                        TextInput::make('fs_number')
                                            ->label('FS No')
                                            ->default('05')
                                            ->required()
                                            ->maxLength(20),
                                        TextInput::make('revision_number')
                                            ->label('No Revisi')
                                            ->default('01')
                                            ->required()
                                            ->maxLength(20),
                                    ])
                                    ->columns(2),

                                Section::make('Batas Jam Lembur & Kepatuhan Ketenagakerjaan (PP 35/2021)')
                                    ->icon('heroicon-o-shield-check')
                                    ->iconColor('warning')
                                    ->schema([
                                        TextInput::make('max_daily_hours_weekday')
                                            ->label('Batas Maksimal Harian (Hari Kerja N)')
                                            ->numeric()
                                            ->suffix('Jam / Hari')
                                            ->default(4)
                                            ->required(),
                                        TextInput::make('max_weekly_hours')
                                            ->label('Batas Maksimal Mingguan')
                                            ->numeric()
                                            ->suffix('Jam / Minggu')
                                            ->default(18)
                                            ->required(),
                                        Select::make('compliance_mode')
                                            ->label('Tindakan Saat Melebihi Batas')
                                            ->options([
                                                'warning' => 'Warning & Wajib Catatan Khusus',
                                                'block' => 'Hard Block (Tolak pengajuan yang melebihi batas)',
                                            ])
                                            ->default('warning')
                                            ->required(),
                                        Textarea::make('compliance_notes')
                                            ->label('Catatan Khusus Kebijakan Lembur')
                                            ->rows(2)
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(['default' => 1, 'md' => 3]),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $sppdRole = in_array($state['form_filler_role'] ?? 'HR', ['HR', 'Staff'], true)
            ? $state['form_filler_role']
            : 'HR';

        SppdSetting::current()->update([
            'form_filler_role' => $sppdRole,
        ]);

        ReimbursementSetting::current()->update([
            'transport_manfee_percent' => (float) ($state['transport_manfee_percent'] ?? 5),
            'travel_manfee_percent' => (float) ($state['travel_manfee_percent'] ?? 6),
        ]);

        $roles = array_values(array_intersect($state['allowed_creator_roles'] ?? [], ['HR', 'Manager', 'Supervisor']));
        if (empty($roles)) {
            $roles = ['HR', 'Manager', 'Supervisor'];
        }

        OvertimeSetting::current()->update([
            'allowed_creator_roles' => $roles,
            'fs_number' => $state['fs_number'] ?? '05',
            'revision_number' => $state['revision_number'] ?? '01',
            'max_daily_hours_weekday' => $state['max_daily_hours_weekday'] ?? 4,
            'max_weekly_hours' => $state['max_weekly_hours'] ?? 18,
            'compliance_mode' => $state['compliance_mode'] ?? 'warning',
            'compliance_notes' => $state['compliance_notes'] ?? null,
        ]);

        Notification::make()
            ->title('Pengaturan Disimpan')
            ->body('Pengaturan Perjalanan Dinas, Management Fee, dan Kerja Lembur berhasil diperbarui.')
            ->success()
            ->send();
    }
}
