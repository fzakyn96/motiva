<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OvertimeRecapApprovalResource\Pages;
use App\Filament\Admin\Support\RecapTableSupport;
use App\Models\ApprovalRequest;
use App\Models\OvertimeRecap;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OvertimeRecapApprovalResource extends Resource
{
    protected static ?string $model = ApprovalRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Persetujuan';

    protected static ?string $navigationLabel = 'Rekap Biaya Lembur';

    protected static ?string $slug = 'overtime-recap-approvals';

    protected static ?string $modelLabel = 'Persetujuan Rekap Lembur';

    protected static ?string $pluralModelLabel = 'Persetujuan Rekap Bulanan Lembur';

    protected static ?int $navigationSort = 5;

    protected static function currentUser(): ?\App\Models\User
    {
        return (\Filament\Facades\Filament::getCurrentPanel() ? \Filament\Facades\Filament::auth()->user() : null) ?? auth()->user();
    }

    public static function canViewAny(): bool
    {
        $user = static::currentUser();

        return (bool) ($user?->hasAnyRole(['Superadmin', 'Admin', 'Manager', 'Division Head']) || $user?->employee?->isBusinessDivisionHead());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = RecapTableSupport::countActionablePending(static::getEloquentQuery(), static::currentUser());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return static::getNavigationBadge() ? 'warning' : 'success';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('document_type', OvertimeRecap::class)
            ->whereIn('document_id', OvertimeRecap::select('id'))
            ->with(['document.department', 'requester', 'steps.policyStep', 'steps.approver']);

        $user = static::currentUser();
        if (! $user || $user->hasAnyRole(['Superadmin', 'Admin', 'Division Head']) || $user->employee?->isBusinessDivisionHead()) {
            return $query;
        }

        $employee = $user->employee;
        if ($employee && $employee->work_area_id) {
            $query->where(function (Builder $q) use ($employee) {
                $q->whereHas('requester', fn (Builder $rq) => $rq->where('work_area_id', $employee->work_area_id))
                    ->orWhereHasMorph('document', [OvertimeRecap::class], function (Builder $recapQuery) use ($employee) {
                        $recapQuery->whereHas('items.employee', fn (Builder $eq) => $eq->where('work_area_id', $employee->work_area_id));
                    });
            });
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return RecapTableSupport::approvalTable(
            $table,
            OvertimeRecapResource::class,
            'overtime-recaps.print'
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOvertimeRecapApprovals::route('/'),
        ];
    }
}
