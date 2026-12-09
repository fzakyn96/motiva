<?php

namespace App\Filament\Admin\Resources\OvertimeOrderResource\Pages;

use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use App\Models\Employee;
use App\Models\OvertimeOrder;
use App\Services\Overtime\OvertimeCalculatorService;
use App\Services\Overtime\OvertimeComplianceService;
use App\Services\Overtime\OvertimeWorkflowService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateOvertimeOrder extends CreateRecord
{
    use HasHeaderBackAction;

    protected static string $resource = OvertimeOrderResource::class;

    protected static ?string $title = 'Buat Surat Perintah Kerja Lembur';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $data['creator_user_id'] = $user?->id;
        $data['creator_employee_id'] = $user?->employee?->id;
        $data['command_status'] = 'draft';
        $data['report_status'] = 'not_submitted';
        $data['status'] = 'draft';

        return OvertimeOrderResource::prepareCalculatedOrderData($data, null, fn () => $this->halt());
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()
                ->label('Simpan Draf')
                ->icon('heroicon-o-check'),
            $this->getCancelFormAction()
                ->label('Batal')
                ->icon('heroicon-o-arrow-left'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
