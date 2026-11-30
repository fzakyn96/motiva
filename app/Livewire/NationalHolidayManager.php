<?php

namespace App\Livewire;

use App\Models\NationalHoliday;
use App\Services\Overtime\NationalHolidaySyncService;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;

class NationalHolidayManager extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(NationalHoliday::query())
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->defaultSort('holiday_date', 'asc')
            ->headerActions([
                Tables\Actions\Action::make('sync_google_calendar')
                    ->label('Sinkronkan Kalender Google (Indonesia)')
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->form([
                        TextInput::make('year')
                            ->label('Tahun Kalender')
                            ->numeric()
                            ->default((int) now()->year)
                            ->minValue(2020)
                            ->maxValue(2035)
                            ->required(),
                    ])
                    ->modalHeading('Sinkronkan Hari Libur & Cuti Bersama (Google Calendar)')
                    ->modalDescription('Mengambil daftar Hari Libur Nasional dan Cuti Bersama dari kalender resmi Google Indonesia. Keduanya aktif sebagai Hari Libur (L).')
                    ->modalSubmitActionLabel('Sinkronkan Sekarang')
                    ->action(function (array $data): void {
                        try {
                            $result = app(NationalHolidaySyncService::class)->syncYear((int) $data['year']);

                            Notification::make()
                                ->title('Sinkronisasi Berhasil')
                                ->body("Tahun {$data['year']}: {$result['created']} tanggal baru ditambahkan, {$result['updated']} diperbarui (total {$result['total']} hari libur).")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Sinkronisasi Gagal')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Tables\Actions\CreateAction::make()
                    ->label('Tambah Hari Libur')
                    ->model(NationalHoliday::class)
                    ->form($this->holidayFormSchema()),
            ])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('holiday_date')
                        ->label('Tanggal')
                        ->date('d M Y')
                        ->badge()
                        ->color('info')
                        ->sortable()
                        ->grow(false),
                    Tables\Columns\TextColumn::make('name')
                        ->label('Nama Hari Libur')
                        ->searchable()
                        ->weight('bold'),
                    Tables\Columns\TextColumn::make('is_active')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif (L)' : 'Nonaktif')
                        ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                        ->grow(false),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2])
                        ->schema([
                            Tables\Columns\TextColumn::make('notes')
                                ->description('Keterangan / Sumber', position: 'above')
                                ->placeholder('-'),
                            Tables\Columns\TextColumn::make('created_at')
                                ->description('Ditambahkan Pada', position: 'above')
                                ->dateTime('d/m/Y H:i'),
                        ]),
                ])->collapsible(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->form($this->holidayFormSchema()),
                Tables\Actions\DeleteAction::make()
                    ->button()
                    ->size('sm'),
            ]);
    }

    /**
     * @return array<int, \Filament\Forms\Components\Component>
     */
    protected function holidayFormSchema(): array
    {
        return [
            DatePicker::make('holiday_date')
                ->label('Tanggal Libur')
                ->native(false)
                ->displayFormat('d F Y')
                ->required()
                ->unique(NationalHoliday::class, 'holiday_date', ignoreRecord: true),
            TextInput::make('name')
                ->label('Nama Hari Libur')
                ->placeholder('Contoh: Wafat Yesus Kristus / Hari Raya Idul Fitri')
                ->required()
                ->maxLength(255),
            Toggle::make('is_active')
                ->label('Aktif untuk Perhitungan Lembur (L)')
                ->default(true),
            Textarea::make('notes')
                ->label('Keterangan')
                ->rows(2),
        ];
    }

    public function render()
    {
        return view('livewire.national-holiday-manager');
    }
}
