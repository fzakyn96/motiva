<?php

namespace App\Filament\Admin\Resources\TransportAccommodationRecapResource\Pages;

use App\Filament\Admin\Resources\TransportAccommodationRecapResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateTransportAccommodationRecap extends CreateRecord
{
    use HasHeaderBackAction;

    protected static string $resource = TransportAccommodationRecapResource::class;

    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->icon('heroicon-o-check');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->icon('heroicon-o-arrow-left');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['creator_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->recalculateTotals();
    }
}

