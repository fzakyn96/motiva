<?php

namespace App\Filament\Admin\Resources\MemoApprovalResource\Pages;

use App\Filament\Admin\Resources\MemoApprovalResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMemoApproval extends EditRecord
{
    use HasHeaderBackAction;

    protected static string $resource = MemoApprovalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->backHeaderAction(),
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->icon('heroicon-o-trash'),
        ];
    }
}
