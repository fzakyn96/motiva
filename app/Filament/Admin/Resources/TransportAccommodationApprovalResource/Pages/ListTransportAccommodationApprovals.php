<?php

namespace App\Filament\Admin\Resources\TransportAccommodationApprovalResource\Pages;

use App\Filament\Admin\Resources\TransportAccommodationApprovalResource;
use App\Filament\Admin\Support\HasApprovalStatusTabs;
use Filament\Resources\Pages\ListRecords;

class ListTransportAccommodationApprovals extends ListRecords
{
    use HasApprovalStatusTabs;

    protected static string $resource = TransportAccommodationApprovalResource::class;
}

