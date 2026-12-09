<?php

namespace App\Filament\Admin\Resources\MemoApprovalResource\Pages;

use App\Filament\Admin\Resources\MemoApprovalResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateMemoApproval extends CreateRecord
{
    use HasHeaderBackAction;

    protected static string $resource = MemoApprovalResource::class;
}
