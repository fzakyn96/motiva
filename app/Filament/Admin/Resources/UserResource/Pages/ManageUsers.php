<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Models\Employee;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Tambah Pengguna')
                ->icon('heroicon-o-plus')
                ->after(function (User $record): void {
                    $employeeId = $this->mountedActionsData[0]['employee_id'] ?? null;
                    if ($employeeId) {
                        Employee::whereKey($employeeId)
                            ->whereNull('user_id')
                            ->update(['user_id' => $record->id]);
                    }
                }),
        ];
    }
}
