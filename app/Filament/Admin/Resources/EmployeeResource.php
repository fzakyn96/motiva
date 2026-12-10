<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\EmployeeResource\Pages;
use App\Models\Employee;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationGroup = 'Data Pegawai';

    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationLabel = 'Data Pegawai';
    protected static ?string $modelLabel = 'Pegawai';
    protected static ?string $pluralModelLabel = 'Pegawai';
    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) return false;
        return $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }

    public static function getHrWorkAreaId(): ?string
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user || ! $user->hasRole('HR') || $user->hasAnyRole(['Superadmin', 'Admin', 'Manager', 'Division Head'])) {
            return null;
        }

        return $user->employee?->work_area_id ? (string) $user->employee->work_area_id : null;
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = parent::getEloquentQuery();
        $hrAreaId = static::getHrWorkAreaId();
        if ($hrAreaId) {
            $query->where('work_area_id', $hrAreaId);
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'primary';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Total Pegawai';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas & Penempatan Pegawai')
                    ->icon('heroicon-o-identification')
                    ->iconColor('primary')
                    ->description('Lengkapi data identitas personal pegawai, struktur unit kerja, jabatan, serta akun pengguna terkait.')
                    ->schema([
                        Forms\Components\Fieldset::make('Identitas Personal')
                            ->schema([
                                Forms\Components\TextInput::make('identity_number')
                                    ->label('NIP / Nomor Identitas Pegawai')
                                    ->prefixIcon('heroicon-m-identification')
                                    ->placeholder('Contoh: PKJ-2026001')
                                    ->required()
                                    ->unique(ignoreRecord: true)
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('name')
                                    ->label('Nama Lengkap Pegawai')
                                    ->prefixIcon('heroicon-m-user')
                                    ->placeholder('Masukkan nama lengkap beserta gelar jika ada')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->columns(['default' => 1, 'md' => 2]),

                        Forms\Components\Fieldset::make('Penempatan Organisasi')
                            ->schema([
                                Forms\Components\Select::make('organization_id')
                                    ->label('Perusahaan (PGN / Perkasa)')
                                    ->prefixIcon('heroicon-m-building-library')
                                    ->relationship('organization', 'name')
                                    ->default(fn () => \App\Models\Organization::where('code', 'PKJ')->value('id') ?? \App\Models\Organization::first()?->id)
                                    ->required()
                                    ->searchable()
                                    ->preload(),
                                Forms\Components\Select::make('department_id')
                                    ->label('Unit Kerja / Departemen')
                                    ->prefixIcon('heroicon-m-building-office-2')
                                    ->relationship('department', 'name')
                                    ->default(fn () => \App\Models\Department::where('code', 'MESI')->value('id') ?? \App\Models\Department::first()?->id)
                                    ->required()
                                    ->searchable()
                                    ->preload(),
                                Forms\Components\Select::make('work_area_id')
                                    ->label('Area Kerja')
                                    ->prefixIcon('heroicon-m-map-pin')
                                    ->relationship(
                                        'workArea',
                                        'name',
                                        modifyQueryUsing: function (\Illuminate\Database\Eloquent\Builder $query) {
                                            $hrAreaId = static::getHrWorkAreaId();
                                            if ($hrAreaId) {
                                                $query->whereKey($hrAreaId);
                                            }
                                        }
                                    )
                                    ->default(fn () => static::getHrWorkAreaId())
                                    ->disabled(fn (): bool => static::getHrWorkAreaId() !== null)
                                    ->dehydrated()
                                    ->placeholder('Pilih Area Kerja')
                                    ->searchable()
                                    ->preload(),
                                Forms\Components\Select::make('position_id')
                                    ->label('Jabatan Struktural / Fungsional')
                                    ->prefixIcon('heroicon-m-briefcase')
                                    ->relationship('position', 'name')
                                    ->required()
                                    ->searchable()
                                    ->preload(),
                                Forms\Components\Select::make('manager_id')
                                    ->label('Atasan Langsung (Manager / Supervisor)')
                                    ->prefixIcon('heroicon-m-user-circle')
                                    ->relationship(
                                        'manager',
                                        'name',
                                        modifyQueryUsing: function (\Illuminate\Database\Eloquent\Builder $query) {
                                            $hrAreaId = static::getHrWorkAreaId();
                                            if ($hrAreaId) {
                                                $query->where('work_area_id', $hrAreaId);
                                            }
                                        }
                                    )
                                    ->placeholder('Pilih atasan langsung')
                                    ->searchable()
                                    ->preload()
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'md' => 2]),

                        Forms\Components\Fieldset::make('Akun Login & Integrasi DIGIO (Redis SSO)')
                            ->schema([
                                Forms\Components\Radio::make('account_mode')
                                    ->label('Cara Penautan Akun')
                                    ->options([
                                        'auto' => 'Buat / Sinkronkan Akun Otomatis via Username DIGIO (Direkomendasikan)',
                                        'existing' => 'Pilih Akun Pengguna yang Sudah Ada',
                                        'none' => 'Tanpa Akun Login Sementara',
                                    ])
                                    ->default('auto')
                                    ->live()
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('account_username')
                                    ->label('Username DIGIO')
                                    ->prefixIcon('heroicon-m-at-symbol')
                                    ->placeholder('Contoh: budi.santoso')
                                    ->helperText('Harus sama persis dengan username pada DIGIO untuk login otomatis via iframe Redis.')
                                    ->required(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto')
                                    ->visible(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto')
                                    ->rule(function (?Employee $record): \Closure {
                                        return function (string $attribute, $value, \Closure $fail) use ($record): void {
                                            $username = trim((string) $value);
                                            if ($username === '') {
                                                return;
                                            }
                                            $exists = \App\Models\User::whereRaw('LOWER(username) = ?', [strtolower($username)])
                                                ->when($record?->user_id, fn ($q) => $q->where('id', '!=', $record->user_id))
                                                ->exists();
                                            if ($exists) {
                                                $fail("Username '{$username}' sudah digunakan oleh akun lain.");
                                            }
                                        };
                                    })
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('account_email')
                                    ->label('Email Notifikasi (Opsional)')
                                    ->prefixIcon('heroicon-m-envelope')
                                    ->email()
                                    ->placeholder('Otomatis {username}@motiva.local jika kosong')
                                    ->visible(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto')
                                    ->maxLength(255),
                                Forms\Components\Select::make('account_role')
                                    ->label('Peran (Role) Sistem')
                                    ->prefixIcon('heroicon-m-shield-check')
                                    ->options(fn () => \App\Models\Role::orderBy('name')->pluck('name', 'name')->all())
                                    ->default('Staff')
                                    ->searchable()
                                    ->required(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto')
                                    ->visible(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto'),
                                Forms\Components\TextInput::make('account_password')
                                    ->label('Kata Sandi Login Lokal (Opsional)')
                                    ->prefixIcon('heroicon-m-lock-closed')
                                    ->password()
                                    ->revealable()
                                    ->placeholder('Kosongkan jika hanya via SSO DIGIO')
                                    ->helperText('Isi jika pegawai juga akan login langsung via form MOTIVA.')
                                    ->visible(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'auto')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                Forms\Components\Select::make('user_id')
                                    ->label('Pilih Akun Pengguna Terkait')
                                    ->prefixIcon('heroicon-m-user')
                                    ->options(fn () => \App\Models\User::orderBy('name')->get()->mapWithKeys(fn (\App\Models\User $u) => [
                                        $u->id => ($u->username ? "@{$u->username} — " : '') . "{$u->name} ({$u->email})",
                                    ])->all())
                                    ->searchable()
                                    ->placeholder('Cari berdasarkan username, nama, atau email')
                                    ->visible(fn (Forms\Get $get): bool => ($get('account_mode') ?? 'auto') === 'existing')
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'md' => 3]),

                        Forms\Components\Fieldset::make('Komponen Upah & Pola Kerja Lembur')
                            ->schema([
                                Forms\Components\TextInput::make('base_salary')
                                    ->label('Upah Dasar (UD)')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->default(0)
                                    ->helperText('Basis perhitungan tarif lembur: MAX(75% × (UD + TP) / 173, UD / 173).'),
                                Forms\Components\TextInput::make('position_allowance')
                                    ->label('Tunjangan Posisi / Tetap (TP)')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->default(0),
                                Forms\Components\Select::make('overtime_work_mode')
                                    ->label('Pola Kerja Default Lembur')
                                    ->options([
                                        'non_shift' => 'Non-Shift (Sabtu/Minggu & Libur Nasional = L)',
                                        'shift' => 'Shift (Hari Kerja Normal = N, Libur Nasional / Hari Off Shift = L)',
                                    ])
                                    ->default('non_shift')
                                    ->required(),
                            ])
                            ->columns(['default' => 1, 'md' => 3]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('name')
                        ->label('Nama Pegawai')
                        ->searchable()
                        ->sortable()
                        ->weight('bold'),
                    Tables\Columns\TextColumn::make('identity_number')
                        ->label('NIP')
                        ->searchable()
                        ->sortable()
                        ->color('gray'),
                    Tables\Columns\TextColumn::make('workArea.name')
                        ->label('Area Kerja')
                        ->placeholder('MESI')
                        ->badge()
                        ->color(fn (?string $state): string => match ($state) {
                            'Jakarta' => 'success',
                            'Regional 1' => 'info',
                            'Regional 2' => 'warning',
                            'Regional 3' => 'primary',
                            'Subholding Gas (SHG)' => 'danger',
                            default => 'gray',
                        })
                        ->searchable()
                        ->sortable()
                        ->grow(false),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2, 'md' => 3])
                        ->schema([
                            Tables\Columns\TextColumn::make('organization.name')
                                ->description('Perusahaan', position: 'above')
                                ->placeholder('-')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('department.name')
                                ->description('Unit Kerja', position: 'above')
                                ->placeholder('-')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('position.name')
                                ->description('Jabatan', position: 'above')
                                ->badge()
                                ->color('gray')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('manager.name')
                                ->description('Atasan Langsung', position: 'above')
                                ->placeholder('-')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('workArea.coordinator.name')
                                ->description('Koordinator Area Kerja', position: 'above')
                                ->placeholder('-')
                                ->searchable(),
                            Tables\Columns\TextColumn::make('user.username')
                                ->description('Username DIGIO', position: 'above')
                                ->badge()
                                ->color('info')
                                ->placeholder('-')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('user.email')
                                ->description('Email Akun', position: 'above')
                                ->placeholder('-')
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('user.roles.name')
                                ->description('Peran (Role)', position: 'above')
                                ->badge()
                                ->color('primary')
                                ->searchable(),
                        ]),
                ])->collapsible(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('organization_id')
                    ->relationship('organization', 'name')
                    ->label('Perusahaan'),
                Tables\Filters\SelectFilter::make('department_id')
                    ->relationship('department', 'name')
                    ->label('Unit Kerja'),
                Tables\Filters\SelectFilter::make('work_area_id')
                    ->relationship('workArea', 'name')
                    ->label('Area Kerja'),
                Tables\Filters\SelectFilter::make('position_id')
                    ->relationship('position', 'name')
                    ->label('Jabatan'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('Ubah')
                    ->icon('heroicon-o-pencil-square')
                    ->button()
                    ->size('sm')
                    ->color('warning')
                    ->modalHeading('Ubah Data Pegawai')
                    ->modalWidth('4xl')
                    ->modalSubmitActionLabel('Simpan Perubahan')
                    ->modalSubmitAction(fn (\Filament\Actions\StaticAction $action) => $action->icon('heroicon-o-check-circle')->color('primary'))
                    ->modalCancelAction(fn (\Filament\Actions\StaticAction $action) => $action->label('Batal')->icon('heroicon-o-x-mark')->color('gray'))
                    ->mutateRecordDataUsing(function (array $data, Employee $record): array {
                        $user = $record->user;
                        if ($user) {
                            $data['account_mode'] = 'auto';
                            $data['account_username'] = $user->username;
                            $data['account_email'] = $user->email;
                            $data['account_role'] = $user->roles->first()?->name ?? 'Staff';
                        } else {
                            $data['account_mode'] = 'auto';
                            $data['account_role'] = 'Staff';
                        }

                        return $data;
                    })
                    ->mutateFormDataUsing(fn (array $data, Employee $record): array => static::syncUserAccountFromForm($data, $record)),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->icon('heroicon-o-trash')
                    ->button()
                    ->size('sm')
                    ->color('danger'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('Hapus Terpilih')
                        ->icon('heroicon-o-trash'),
                ]),
            ]);
    }

    /**
     * Create or synchronize the linked User account (username DIGIO + role) from Employee form data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function syncUserAccountFromForm(array $data, ?Employee $record = null): array
    {
        $mode = $data['account_mode'] ?? 'auto';
        $username = trim((string) ($data['account_username'] ?? ''));
        $email = trim((string) ($data['account_email'] ?? ''));
        $role = trim((string) ($data['account_role'] ?? 'Staff'));
        $password = (string) ($data['account_password'] ?? '');

        if ($mode === 'auto' && $username !== '') {
            $user = $record?->user
                ?? \App\Models\User::whereRaw('LOWER(username) = ?', [strtolower($username)])->first();

            if ($user) {
                $updates = ['name' => $data['name'] ?? $user->name];
                if (! \App\Models\User::where('username', $username)->where('id', '!=', $user->id)->exists()) {
                    $updates['username'] = $username;
                }
                if ($email !== '' && ! \App\Models\User::where('email', $email)->where('id', '!=', $user->id)->exists()) {
                    $updates['email'] = $email;
                }
                if (trim($password) !== '') {
                    $updates['password'] = \Illuminate\Support\Facades\Hash::make($password);
                }
                $user->update($updates);
            } else {
                $emailLocal = \Illuminate\Support\Str::slug($username, '.') ?: 'user';
                $resolvedEmail = $email !== '' ? $email : "{$emailLocal}@motiva.local";
                if (\App\Models\User::where('email', $resolvedEmail)->exists()) {
                    $resolvedEmail = "{$emailLocal}." . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4)) . '@motiva.local';
                }

                $user = \App\Models\User::create([
                    'name' => $data['name'] ?? $username,
                    'username' => $username,
                    'email' => $resolvedEmail,
                    'password' => \Illuminate\Support\Facades\Hash::make(
                        trim($password) !== '' ? $password : \Illuminate\Support\Str::random(24)
                    ),
                ]);
            }

            if ($role !== '' && \App\Models\Role::where('name', $role)->exists()) {
                $user->syncRoles([$role]);
            }

            $data['user_id'] = $user->id;
        } elseif ($mode === 'none') {
            $data['user_id'] = null;
        }

        unset($data['account_mode'], $data['account_username'], $data['account_email'], $data['account_role'], $data['account_password']);

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployees::route('/'),
        ];
    }
}
