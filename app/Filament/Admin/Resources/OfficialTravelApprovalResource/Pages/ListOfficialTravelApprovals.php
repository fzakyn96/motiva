<?php

namespace App\Filament\Admin\Resources\OfficialTravelApprovalResource\Pages;

use App\Filament\Admin\Resources\OfficialTravelApprovalResource;
use App\Filament\Admin\Support\HasApprovalStatusTabs;
use Filament\Resources\Pages\ListRecords;

class ListOfficialTravelApprovals extends ListRecords
{
    use HasApprovalStatusTabs;

    protected static string $resource = OfficialTravelApprovalResource::class;
}

