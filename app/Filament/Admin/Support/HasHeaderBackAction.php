<?php

namespace App\Filament\Admin\Support;

use Filament\Actions;

trait HasHeaderBackAction
{
    protected function backHeaderAction(): Actions\Action
    {
        return Actions\Action::make('back')
            ->label('Kembali')
            ->icon('heroicon-o-arrow-left')
            ->color('gray')
            ->url(static::getResource()::getUrl('index'));
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->backHeaderAction(),
        ];
    }
}
