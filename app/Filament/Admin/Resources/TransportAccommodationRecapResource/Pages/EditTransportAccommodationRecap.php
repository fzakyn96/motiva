<?php

namespace App\Filament\Admin\Resources\TransportAccommodationRecapResource\Pages;

use App\Filament\Admin\Resources\TransportAccommodationRecapResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTransportAccommodationRecap extends EditRecord
{
    use HasHeaderBackAction;

    protected static string $resource = TransportAccommodationRecapResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->loadMissing('items');
        $isCombined = $this->record->items->contains(fn ($item): bool => is_array($item->sppd_ids) && count($item->sppd_ids) > 1);
        $data['grouping_mode'] = $isCombined ? 'combined' : 'per_employee';

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print')
                ->label('Cetak')
                ->icon('heroicon-o-printer')
                ->color('info')
                ->url(fn () => route('recaps.transport.print', $this->getRecord()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->icon('heroicon-o-trash'),
            $this->backHeaderAction(),
        ];
    }

    protected function getSaveFormAction(): Actions\Action
    {
        return parent::getSaveFormAction()
            ->icon('heroicon-o-check');
    }

    protected function getCancelFormAction(): Actions\Action
    {
        return parent::getCancelFormAction()
            ->icon('heroicon-o-arrow-left');
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterSave(): void
    {
        $this->record->recalculateTotals();
    }
}

