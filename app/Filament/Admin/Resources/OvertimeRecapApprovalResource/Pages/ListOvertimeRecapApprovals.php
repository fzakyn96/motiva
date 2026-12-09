<?php

namespace App\Filament\Admin\Resources\OvertimeRecapApprovalResource\Pages;

use App\Filament\Admin\Resources\OvertimeRecapApprovalResource;
use App\Filament\Admin\Support\HasApprovalStatusTabs;
use Filament\Resources\Pages\ListRecords;

class ListOvertimeRecapApprovals extends ListRecords
{
    use HasApprovalStatusTabs;

    protected static string $resource = OvertimeRecapApprovalResource::class;
}
