<?php

namespace App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages;

use App\Filament\Admin\Resources\OfficialTravelRecapResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOfficialTravelRecap extends EditRecord
{
    use HasHeaderBackAction;

    protected static string $resource = OfficialTravelRecapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print')
                ->label('Cetak')
                ->icon('heroicon-o-printer')
                ->color('info')
                ->url(fn () => route('recaps.travel.print', $this->getRecord()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make()
                ->label('Hapus'),
            $this->backHeaderAction(),
        ];
    }

    protected function afterSave(): void
    {
        $this->record->recalculateTotals();
    }
}

