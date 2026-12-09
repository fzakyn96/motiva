<?php

namespace App\Filament\Admin\Resources\SppdCostApprovalResource\Pages;

use App\Filament\Admin\Resources\SppdCostApprovalResource;
use App\Filament\Admin\Support\HasApprovalStatusTabs;
use Filament\Resources\Pages\ListRecords;

class ListSppdCostApprovals extends ListRecords
{
    use HasApprovalStatusTabs;

    protected static string $resource = SppdCostApprovalResource::class;

    protected static ?string $title = 'Persetujuan Biaya SPPD';
}
