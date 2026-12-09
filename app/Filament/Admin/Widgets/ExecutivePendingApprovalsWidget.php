<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\MemoResource;
use App\Filament\Admin\Resources\OfficialTravelRecapResource;
use App\Filament\Admin\Resources\OvertimeRecapResource;
use App\Filament\Admin\Resources\SppdCostApprovalResource;
use App\Filament\Admin\Resources\SppdResource;
use App\Filament\Admin\Resources\TransportAccommodationRecapResource;
use App\Models\ApprovalRequest;
use App\Models\Memo;
use App\Models\OfficialTravelRecap;
use App\Models\OvertimeRecap;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\TransportAccommodationRecap;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ExecutivePendingApprovalsWidget extends BaseWidget
{
    protected static ?string $heading = 'Antrian Persetujuan';
    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        if (! $user) return false;
        return $user->hasAnyRole(['Division Head', 'Manager', 'Supervisor', 'Superadmin', 'Admin', 'HR']);
    }

    public function table(Table $table): Table
    {
        $user = \Filament\Facades\Filament::auth()->user() ?? auth()->user();
        $employee = $user?->employee;
        $isBusinessDivisionHead = (bool) $employee?->isBusinessDivisionHead();
        $isAllAccess = ! $user || $user->hasRole(['Superadmin', 'Admin']) || ($user->hasRole('HR') && ! $employee?->work_area_id);
        $isDivisionHeadOnly = (($user?->hasRole('Division Head') ?? false) || $isBusinessDivisionHead) && ! $user?->hasAnyRole(['Superadmin', 'Admin', 'HR']);

        $query = ApprovalRequest::query()
            ->with(['document', 'requester.position', 'requester.workArea', 'requester.department', 'steps.policyStep'])
            ->where('status', 'pending')
            ->latest('id');

        if ($isDivisionHeadOnly) {
            $recapIds = \App\Filament\Admin\Support\RecapTableSupport::actionablePendingIds(
                ApprovalRequest::query()->whereIn('document_type', [TransportAccommodationRecap::class, OfficialTravelRecap::class]),
                $user
            );
            $query->whereIn('id', ! empty($recapIds) ? $recapIds : ['00000000-0000-0000-0000-000000000000']);
        } elseif (! $isAllAccess && $employee) {
            $isSupervisorOnly = $user?->hasRole('Supervisor') && ! $user->hasAnyRole(['Manager', 'Division Head', 'Superadmin', 'Admin', 'HR']);

            if ($isSupervisorOnly) {
                // Supervisor only approves SPPD at Step 1 (Supervisor step still pending) for their subordinates
                $query->where('document_type', Sppd::class);
                \App\Filament\Admin\Resources\SppdApprovalResource::applyActionablePendingScope($query, $user);
                \App\Filament\Admin\Resources\SppdApprovalResource::applySupervisorSubordinateScope($query, $employee);
            } else {
                $query->where(function (Builder $q) use ($user, $employee) {
                    // 1. Memo
                    $q->where(function (Builder $sub) use ($employee) {
                        $sub->where('document_type', Memo::class)
                            ->whereHasMorph('document', [Memo::class], function (Builder $mq) use ($employee) {
                                if ($employee->work_area_id) {
                                    $mq->whereHas('creator', fn ($cq) => $cq->where('work_area_id', $employee->work_area_id));
                                } else {
                                    $mq->where('department_id', $employee->department_id)
                                        ->orWhere('creator_employee_id', $employee->id)
                                        ->orWhereHas('creator', fn ($cq) => $cq->where('manager_id', $employee->id));
                                }
                            });
                    })
                    // 2. SPPD
                    ->orWhere(function (Builder $sub) use ($employee) {
                        $sub->where('document_type', Sppd::class)
                            ->whereHasMorph('document', [Sppd::class], function (Builder $sq) use ($employee) {
                                $sq->whereHas('employee', function ($eq) use ($employee) {
                                    if ($employee->work_area_id) {
                                        $eq->where('work_area_id', $employee->work_area_id);
                                    } else {
                                        $eq->where('department_id', $employee->department_id)
                                            ->orWhere('manager_id', $employee->id)
                                            ->orWhere('id', $employee->id);
                                    }
                                });
                            });
                    })
                    // 3. Biaya SPPD
                    ->orWhere(function (Builder $sub) use ($employee) {
                        $sub->where('document_type', SppdCost::class)
                            ->whereHasMorph('document', [SppdCost::class], function (Builder $cq) use ($employee) {
                                $cq->whereHas('sppd.employee', function ($eq) use ($employee) {
                                    if ($employee->work_area_id) {
                                        $eq->where('work_area_id', $employee->work_area_id);
                                    } else {
                                        $eq->where('department_id', $employee->department_id)
                                            ->orWhere('manager_id', $employee->id)
                                            ->orWhere('id', $employee->id);
                                    }
                                });
                            });
                    })
                    // 4, 5 & 6. Rekap Tiket & Akomodasi, Rekap Perjalanan Dinas, serta Rekap Bulanan Lembur (hanya yang berwenang di step saat ini)
                    ->orWhereIn('id', (function () use ($user): array {
                        $recapIds = \App\Filament\Admin\Support\RecapTableSupport::actionablePendingIds(
                            ApprovalRequest::query()->whereIn('document_type', [TransportAccommodationRecap::class, OfficialTravelRecap::class, OvertimeRecap::class]),
                            $user
                        );

                        return ! empty($recapIds) ? $recapIds : ['00000000-0000-0000-0000-000000000000'];
                    })());
                });
            }
        }

        return $table
            ->query($query)
            ->contentGrid(['default' => 1, 'xl' => 1])
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('document_type')
                        ->label('Dokumen')
                        ->badge()
                        ->grow(false)
                        ->formatStateUsing(function (string $state): string {
                            return match ($state) {
                                Memo::class => 'MEMO',
                                Sppd::class => 'SPPD',
                                SppdCost::class => 'BIAYA SPPD',
                                TransportAccommodationRecap::class => 'REKAP TIKET',
                                OfficialTravelRecap::class => 'REKAP DINAS',
                                OvertimeRecap::class => 'REKAP LEMBUR',
                                default => class_basename($state),
                            };
                        })
                        ->color(function (string $state): string {
                            return match ($state) {
                                Memo::class => 'primary',
                                Sppd::class => 'warning',
                                SppdCost::class => 'danger',
                                TransportAccommodationRecap::class => 'success',
                                OfficialTravelRecap::class => 'info',
                                OvertimeRecap::class => 'warning',
                                default => 'gray',
                            };
                        }),

                    Tables\Columns\TextColumn::make('document_info')
                        ->label('Nomor & Keperluan')
                        ->state(function (ApprovalRequest $record) {
                            $doc = $record->document;
                            if (! $doc) return '-';

                            if ($doc instanceof Memo) {
                                return ($doc->nomor_memo ?: 'Memo Draf') . ' • ' . ($doc->title ?: $doc->agenda);
                            }

                            if ($doc instanceof Sppd) {
                                $dest = $doc->businessTrip?->destination ?? ($doc->destination_location ?? '-');
                                $prefix = $doc->sppd_number ? "{$doc->sppd_number} • " : '';

                                return "{$prefix}Ke {$dest}";
                            }

                            if ($doc instanceof SppdCost) {
                                $sppd = $doc->sppd;
                                $empName = $sppd?->employee?->name ?? '-';
                                $total = 'Rp ' . number_format((float) $doc->total_cost, 0, ',', '.');
                                return ($sppd?->sppd_number ?: 'Biaya SPPD') . " • {$empName} ({$total})";
                            }

                            if ($doc instanceof TransportAccommodationRecap) {
                                return ($doc->period_label ?: 'Rekap Tiket') . ' • ' . ($doc->work_name ?: 'Rekap Tiket & Akomodasi');
                            }

                            if ($doc instanceof OfficialTravelRecap) {
                                return ($doc->period_label ?: 'Rekap Dinas') . ' • ' . ($doc->work_name ?: 'Rekap Perjalanan Dinas');
                            }

                            if ($doc instanceof OvertimeRecap) {
                                return ($doc->period_label ?: 'Rekap Lembur') . ' • ' . ($doc->work_name ?: 'Rekap Bulanan Lembur');
                            }

                            return '-';
                        })
                        ->description(function (ApprovalRequest $record): ?string {
                            $doc = $record->document;
                            if ($doc instanceof Sppd) {
                                return $doc->employee?->name;
                            }

                            return null;
                        })
                        ->weight('bold')
                        ->wrap(),

                    Tables\Columns\TextColumn::make('current_step')
                        ->label('Tahap Verifikasi')
                        ->badge()
                        ->grow(false)
                        ->state(function (ApprovalRequest $record): string {
                            $resolverClass = $record->currentStep()?->policyStep?->resolver_class;

                            if ($resolverClass === \App\Services\Approval\Resolvers\SupervisorAuthorityResolver::class) {
                                return 'Tahap 1 • Supervisor';
                            }
                            if ($resolverClass === \App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver::class) {
                                return 'Tahap 2 • Division Head Perkasa';
                            }
                            if ($resolverClass === \App\Services\Approval\Resolvers\DivisionHeadAuthorityResolver::class) {
                                return 'Tahap 3 • Division Head PGN';
                            }
                            if (in_array($record->document_type, [TransportAccommodationRecap::class, OfficialTravelRecap::class], true)) {
                                return 'Tahap 1 • Pemeriksaan Manajer';
                            }
                            if ($record->document_type === Sppd::class) {
                                return 'Tahap 2 • Manajer';
                            }

                            return 'Otorisasi Manajer';
                        })
                        ->color(function (ApprovalRequest $record): string {
                            $resolverClass = $record->currentStep()?->policyStep?->resolver_class;
                            if ($resolverClass === \App\Services\Approval\Resolvers\SupervisorAuthorityResolver::class) {
                                return 'info';
                            }
                            if ($resolverClass === \App\Services\Approval\Resolvers\DivisionHeadAuthorityResolver::class) {
                                return 'success';
                            }

                            return 'warning';
                        })
                        ->icon('heroicon-m-shield-check'),
                ])->from('md'),

                Tables\Columns\Layout\Panel::make([
                    Tables\Columns\Layout\Grid::make(['default' => 1, 'sm' => 2])
                        ->schema([
                            Tables\Columns\TextColumn::make('requester.name')
                                ->description('Pengaju & Area Kerja', position: 'above')
                                ->formatStateUsing(function (ApprovalRequest $record) {
                                    $req = $record->requester;
                                    if (! $req) return '-';
                                    $area = $req->workArea?->name ? ('Area ' . $req->workArea->name) : ($req->department?->code ?? $req->department?->name);
                                    $pos = $req->position?->name;
                                    $extra = array_filter([$pos, $area]);
                                    return ! empty($extra) ? "{$req->name} (" . implode(' • ', $extra) . ")" : $req->name;
                                }),

                            Tables\Columns\TextColumn::make('created_at')
                                ->description('Diajukan Pada', position: 'above')
                                ->dateTime('d/m/Y H:i'),
                        ]),
                ])->collapsible(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('document_type')
                    ->label('Jenis Dokumen')
                    ->options([
                        Memo::class => 'Memo Dinas',
                        Sppd::class => 'SPPD',
                        SppdCost::class => 'Biaya SPPD',
                        TransportAccommodationRecap::class => 'Rekap Tiket & Akomodasi',
                        OfficialTravelRecap::class => 'Rekap Perjalanan Dinas',
                        OvertimeRecap::class => 'Rekap Bulanan Lembur',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('review')
                    ->label('Review')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('warning')
                    ->url(function (ApprovalRequest $record) {
                        $doc = $record->document;
                        if ($doc instanceof Memo && MemoResource::canView($doc)) {
                            return MemoResource::getUrl('review', ['record' => $doc->id, 'from' => 'approvals']);
                        }
                        if ($doc instanceof Sppd && SppdResource::canView($doc)) {
                            return SppdResource::getUrl('review', ['record' => $doc->id, 'from' => 'approvals']);
                        }
                        if ($doc instanceof SppdCost && SppdCostApprovalResource::canViewAny()) {
                            return SppdCostApprovalResource::getUrl('index');
                        }
                        if ($doc instanceof \App\Models\OvertimeOrder && \App\Filament\Admin\Resources\OvertimeOrderResource::canView($doc)) {
                            return \App\Filament\Admin\Resources\OvertimeOrderResource::getUrl('view', ['record' => $doc->id, 'from' => 'approvals']);
                        }
                        if ($doc instanceof TransportAccommodationRecap && TransportAccommodationRecapResource::canView($doc)) {
                            return TransportAccommodationRecapResource::getUrl('view', ['record' => $doc->id]);
                        }
                        if ($doc instanceof OfficialTravelRecap && OfficialTravelRecapResource::canView($doc)) {
                            return OfficialTravelRecapResource::getUrl('view', ['record' => $doc->id]);
                        }
                        if ($doc instanceof OvertimeRecap && OvertimeRecapResource::canView($doc)) {
                            return OvertimeRecapResource::getUrl('view', ['record' => $doc->id]);
                        }
                        return '#';
                    }),
            ])
            ->emptyStateHeading('Semua Beres! Tidak Ada Antrian Persetujuan')
            ->emptyStateDescription('Seluruh pengajuan memo dinas, SPPD, dan rekap perjalanan dinas di bawah wewenang Anda telah selesai ditinjau.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->paginated([5, 10]);
    }
}
