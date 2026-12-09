<?php

namespace App\Filament\Admin\Resources\OvertimeRecapResource\Pages;

use App\Filament\Admin\Resources\OvertimeRecapResource;
use App\Filament\Admin\Support\RecapTableSupport;
use App\Models\OvertimeRecap;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOvertimeRecap extends ViewRecord
{
    protected static string $resource = OvertimeRecapResource::class;

    protected function getHeaderActions(): array
    {
        /** @var OvertimeRecap $record */
        $record = $this->getRecord();

        return array_merge(
            [
                Actions\Action::make('recalculate')
                    ->label('Hitung Ulang dari SPKL')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(function () use ($record): bool {
                        if (! OvertimeRecapResource::canManageRecap()) {
                            return false;
                        }

                        $status = RecapTableSupport::latestApproval($record)?->status;

                        return ! in_array($status, ['pending', 'approved'], true);
                    })
                    ->action(function () use ($record): void {
                        $record->recalculateFromOrders();

                        Notification::make()
                            ->title('Rekap Lembur Diperbarui')
                            ->body('Total lembur Shift dan Non-Shift berhasil dihitung ulang.')
                            ->success()
                            ->send();

                        $this->redirect(OvertimeRecapResource::getUrl('view', ['record' => $record]));
                    }),
            ],
            RecapTableSupport::viewHeaderActions(
                $record,
                OvertimeRecapResource::getUrl('index'),
                'overtime-recaps.print'
            )
        );
    }
}
