<?php

namespace App\Services\Audit;

use App\Models\Memo;
use App\Models\MemoLog;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\SppdCostLog;
use App\Models\SppdLog;
use App\Models\User;
use Carbon\Carbon;

class DocumentAuditLogger
{
    public static bool $suppressDeleteLogs = false;

    /**
     * @return array{id: ?int, name: string, role: ?string}
     */
    protected static function resolveActor(?User $actor = null, ?string $fallbackName = null): array
    {
        $user = $actor ?? auth()->user();

        if ($user instanceof User) {
            return [
                'id' => $user->id,
                'name' => $user->employee?->name ?? $user->name ?? 'System',
                'role' => $user->getRoleNames()->implode(', ') ?: null,
            ];
        }

        return [
            'id' => null,
            'name' => $fallbackName ?: 'System',
            'role' => null,
        ];
    }

    public static function resolveStatusAction(string $status, string $default = 'updated'): string
    {
        return match ($status) {
            'pending' => 'submitted',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => $default,
        };
    }

    public static function statusActionNote(string $docLabel, string $status): string
    {
        return match ($status) {
            'pending' => "{$docLabel} diajukan untuk persetujuan.",
            'approved' => "{$docLabel} telah disetujui.",
            'rejected' => "{$docLabel} ditolak.",
            'draft' => "{$docLabel} dikembalikan ke status draf.",
            default => "Status {$docLabel} diubah menjadi {$status}.",
        };
    }

    public static function formatActionLabel(?string $action): string
    {
        return match ($action) {
            'created' => 'Dibuat',
            'submitted' => 'Diajukan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'updated' => 'Diubah',
            'deleted', 'deleted_memo', 'deleted_approved_memo', 'deleted_via_memo' => 'Dihapus',
            default => ucfirst(str_replace('_', ' ', (string) $action)),
        };
    }

    public static function actionBadgeColor(?string $action): string
    {
        return match ($action) {
            'created' => 'info',
            'submitted' => 'warning',
            'approved' => 'success',
            'rejected', 'deleted', 'deleted_memo', 'deleted_approved_memo', 'deleted_via_memo' => 'danger',
            'updated' => 'primary',
            default => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function actionFilterOptions(): array
    {
        return [
            'created' => 'Dibuat',
            'submitted' => 'Diajukan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'updated' => 'Diubah',
            'deleted' => 'Dihapus',
            'deleted_memo' => 'Dihapus (Memo)',
            'deleted_approved_memo' => 'Dihapus (Memo Approved)',
            'deleted_via_memo' => 'Dihapus (Via Memo)',
        ];
    }

    public static function logMemo(Memo $memo, string $action, ?string $note = null, ?User $actor = null): MemoLog
    {
        $memo->loadMissing(['department', 'creator']);
        $actorInfo = static::resolveActor($actor, $memo->creator?->name);

        return MemoLog::create([
            'memo_id' => $memo->id,
            'nomor_memo' => $memo->nomor_memo,
            'title' => $memo->title,
            'agenda' => $memo->agenda ?: $memo->title,
            'to_recipient' => $memo->to_recipient,
            'department_name' => $memo->department?->name,
            'creator_name' => $memo->creator?->name,
            'memo_date' => $memo->date ? $memo->date->toDateString() : ($memo->created_at ? $memo->created_at->toDateString() : now()->toDateString()),
            'memo_status' => $memo->status ?: 'draft',
            'action' => $action,
            'deletion_reason' => $note ?: static::formatActionLabel($action),
            'deleted_by_user_id' => $actorInfo['id'],
            'deleted_by_name' => $actorInfo['name'],
            'deleted_by_role' => $actorInfo['role'],
            'memo_snapshot' => [
                'nomor_memo' => $memo->nomor_memo,
                'title' => $memo->title,
                'agenda' => $memo->agenda,
                'to_recipient' => $memo->to_recipient,
                'location' => $memo->location,
                'date' => $memo->date?->format('Y-m-d'),
                'assignment_start_date' => $memo->assignment_start_date?->format('Y-m-d'),
                'assignment_end_date' => $memo->assignment_end_date?->format('Y-m-d'),
                'status' => $memo->status,
            ],
        ]);
    }

    public static function logSppd(Sppd $sppd, string $action, ?string $note = null, ?User $actor = null): SppdLog
    {
        $sppd->loadMissing(['employee.department', 'businessTrip.memo']);
        $trip = $sppd->businessTrip;
        $memo = $trip?->memo;

        $deptName = $sppd->employee?->department?->name ?? $memo?->department?->name;
        $dest = $sppd->destination_location ?: ($trip?->destination ?: $memo?->location);
        $depDate = $sppd->departure_date ?? $trip?->start_date ?? $memo?->assignment_start_date;
        $retDate = $sppd->return_date ?? $trip?->end_date ?? $memo?->assignment_end_date;

        $actorInfo = static::resolveActor($actor, $sppd->employee?->name);

        return SppdLog::create([
            'memo_log_id' => null,
            'sppd_id' => $sppd->id,
            'sppd_number' => $sppd->sppd_number,
            'nomor_memo' => $memo?->nomor_memo,
            'employee_name' => $sppd->employee?->name,
            'department_name' => $deptName,
            'destination' => $dest,
            'departure_date' => $depDate ? Carbon::parse($depDate)->toDateString() : null,
            'return_date' => $retDate ? Carbon::parse($retDate)->toDateString() : null,
            'total_days' => $sppd->total_days ?: ($depDate && $retDate ? Carbon::parse($depDate)->diffInDays(Carbon::parse($retDate)) + 1 : 1),
            'sppd_status' => $sppd->status ?: 'draft',
            'action' => $action,
            'deletion_reason' => $note ?: static::formatActionLabel($action),
            'deleted_by_user_id' => $actorInfo['id'],
            'deleted_by_name' => $actorInfo['name'],
            'deleted_by_role' => $actorInfo['role'],
            'sppd_snapshot' => [
                'sppd_number' => $sppd->sppd_number,
                'nomor_memo' => $memo?->nomor_memo,
                'employee_name' => $sppd->employee?->name,
                'travel_grade' => $sppd->travel_grade,
                'origin_location' => $sppd->origin_location,
                'destination_location' => $dest,
                'assignment_purpose' => $sppd->assignment_purpose ?: ($trip?->activity_name ?: $memo?->agenda),
                'transportation_mode' => $sppd->transportation_mode,
                'travel_category' => $sppd->travel_category,
                'status' => $sppd->status,
            ],
        ]);
    }

    public static function logSppdCost(SppdCost $cost, string $action, ?string $note = null, ?User $actor = null): SppdCostLog
    {
        $cost->loadMissing(['sppd.employee.department', 'sppd.businessTrip.memo', 'creator']);
        $sppd = $cost->sppd;
        $memo = $sppd?->businessTrip?->memo;
        $deptName = $sppd?->employee?->department?->name ?? $memo?->department?->name;

        $actorInfo = static::resolveActor($actor, $cost->creator?->name);

        return SppdCostLog::create([
            'memo_log_id' => null,
            'sppd_log_id' => null,
            'sppd_cost_id' => $cost->id,
            'sppd_id' => $cost->sppd_id,
            'sppd_number' => $sppd?->sppd_number,
            'nomor_memo' => $memo?->nomor_memo,
            'employee_name' => $sppd?->employee?->name,
            'department_name' => $deptName,
            'base_type' => $cost->base_type,
            'official_days' => (int) $cost->official_days,
            'subtotal_transport' => (float) $cost->subtotal_transport,
            'subtotal_per_diem' => (float) $cost->subtotal_per_diem,
            'subtotal_other' => (float) $cost->subtotal_other,
            'total_cost' => (float) $cost->total_cost,
            'action' => $action,
            'deletion_reason' => $note ?: static::formatActionLabel($action),
            'deleted_by_user_id' => $actorInfo['id'],
            'deleted_by_name' => $actorInfo['name'],
            'deleted_by_role' => $actorInfo['role'],
            'cost_snapshot' => $cost->toArray(),
        ]);
    }
}
