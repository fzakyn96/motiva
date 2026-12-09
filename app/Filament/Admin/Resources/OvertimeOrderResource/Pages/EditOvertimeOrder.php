<?php

namespace App\Filament\Admin\Resources\OvertimeOrderResource\Pages;

use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use App\Models\OvertimeOrder;
use App\Services\Overtime\OvertimeWorkflowService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOvertimeOrder extends EditRecord
{
    use HasHeaderBackAction;

    protected static string $resource = OvertimeOrderResource::class;

    protected static ?string $title = 'Ubah Perintah Kerja Lembur';

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return OvertimeOrderResource::prepareCalculatedOrderData(
            $data,
            $this->getRecord()->getKey(),
            fn () => $this->halt()
        );
    }

    protected function afterSave(): void
    {
        /** @var OvertimeOrder $record */
        $record = $this->getRecord();
        $pending = app(OvertimeWorkflowService::class)->getPendingCommandRequest($record);
        if ($pending && (string) $pending->requester_employee_id !== (string) $record->employee_id) {
            $pending->update(['requester_employee_id' => $record->employee_id]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->backHeaderAction(),
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->icon('heroicon-o-trash'),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->label('Simpan Perubahan')
                ->icon('heroicon-o-check'),
            $this->getCancelFormAction()
                ->label('Kembali')
                ->icon('heroicon-o-arrow-left'),
        ];
    }
}
