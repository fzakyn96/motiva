<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SppdCost extends Model
{
    use UsesUuid, HasFactory;

    public static array $numericFields = [
        'official_days',
        'transport_terminal_qty', 'transport_terminal_rate', 'transport_terminal_total',
        'transport_ticket_qty', 'transport_ticket_rate', 'transport_ticket_total',
        'transport_local_qty', 'transport_local_rate', 'transport_local_total',
        'subtotal_transport',
        'hotel_qty', 'hotel_rate', 'hotel_total',
        'meal_qty', 'meal_rate', 'meal_total',
        'meal_reimbursement_qty', 'meal_reimbursement_rate', 'meal_reimbursement_total',
        'local_transit_qty', 'local_transit_rate', 'local_transit_total',
        'pocket_money_qty', 'pocket_money_rate', 'pocket_money_total',
        'overseas_daily_allowance', 'overseas_hotel_meal', 'overseas_transport',
        'overseas_pocket_money', 'overseas_monthly_allowance', 'subtotal_per_diem',
        'other_airport_tax', 'other_laundry', 'other_equipment',
        'other_book_paper', 'other_assessor', 'other_car_rental',
        'other_baggage', 'other_toll_fuel_parking', 'subtotal_other',
        'total_cost',
    ];

    protected static function booted(): void
    {
        static::saving(function (SppdCost $cost) {
            foreach (static::$numericFields as $field) {
                if ($cost->{$field} === null || $cost->{$field} === '') {
                    $cost->{$field} = 0;
                }
            }
        });

        static::created(function (SppdCost $cost): void {
            \App\Services\Audit\DocumentAuditLogger::logSppdCost(
                $cost,
                'created',
                'Rincian Biaya SPPD dibuat (Status: ' . ($cost->status ?: 'draft') . ').'
            );
        });

        static::updated(function (SppdCost $cost): void {
            if ($cost->wasChanged('status')) {
                $status = (string) $cost->status;
                \App\Services\Audit\DocumentAuditLogger::logSppdCost(
                    $cost,
                    \App\Services\Audit\DocumentAuditLogger::resolveStatusAction($status),
                    \App\Services\Audit\DocumentAuditLogger::statusActionNote('Biaya SPPD', $status)
                );
            } else {
                $dirtyKeys = array_diff(array_keys($cost->getChanges()), ['updated_at']);
                if (! empty($dirtyKeys)) {
                    \App\Services\Audit\DocumentAuditLogger::logSppdCost(
                        $cost,
                        'updated',
                        'Rincian Biaya SPPD diperbarui.'
                    );
                }
            }

            if ($cost->wasChanged('status') && $cost->status === 'approved') {
                $cost->loadMissing('sppd.employee');
                $date = $cost->sppd?->departure_date
                    ? \Carbon\Carbon::parse($cost->sppd->departure_date)
                    : ($cost->created_at ?? now());

                OfficialTravelRecap::syncForMonth(
                    (int) $date->month,
                    (int) $date->year,
                    $cost->creator_id,
                    $cost->sppd?->employee?->work_area_id ? (string) $cost->sppd->employee->work_area_id : null
                );
            }
        });

        static::deleting(function (SppdCost $cost): void {
            if (! \App\Services\Audit\DocumentAuditLogger::$suppressDeleteLogs) {
                \App\Services\Audit\DocumentAuditLogger::logSppdCost(
                    $cost,
                    'deleted',
                    'Rincian Biaya SPPD dihapus.'
                );
            }
        });
    }

    protected $fillable = [
        'sppd_id',
        'creator_id',
        'base_type',
        'official_days',

        // 1. Biaya Transport
        'transport_terminal_qty',
        'transport_terminal_rate',
        'transport_terminal_total',
        'transport_ticket_qty',
        'transport_ticket_rate',
        'transport_ticket_total',
        'transport_local_qty',
        'transport_local_rate',
        'transport_local_total',
        'subtotal_transport',

        // 2. Jenis Biaya
        'hotel_qty',
        'hotel_rate',
        'hotel_total',
        'meal_qty',
        'meal_rate',
        'meal_total',
        'meal_reimbursement_qty',
        'meal_reimbursement_rate',
        'meal_reimbursement_total',
        'local_transit_qty',
        'local_transit_rate',
        'local_transit_total',
        'pocket_money_qty',
        'pocket_money_rate',
        'pocket_money_total',

        // Luar Negeri
        'overseas_daily_allowance',
        'overseas_hotel_meal',
        'overseas_transport',
        'overseas_pocket_money',
        'overseas_monthly_allowance',
        'subtotal_per_diem',

        // 3. Biaya Lain
        'other_airport_tax',
        'other_laundry',
        'other_equipment',
        'other_book_paper',
        'other_assessor',
        'other_car_rental',
        'other_baggage',
        'other_toll_fuel_parking',
        'subtotal_other',

        // Grand Total & Status
        'total_cost',
        'status',
        'notes',
        'status',

        // Evidence / Bukti Foto atau PDF
        'transport_evidence',
        'per_diem_evidence',
        'other_evidence',
        'general_evidence',
        'component_evidences',
    ];

    protected function casts(): array
    {
        return [
            'official_days' => 'integer',
            'transport_terminal_qty' => 'integer',
            'transport_terminal_rate' => 'decimal:2',
            'transport_terminal_total' => 'decimal:2',
            'transport_ticket_qty' => 'integer',
            'transport_ticket_rate' => 'decimal:2',
            'transport_ticket_total' => 'decimal:2',
            'transport_local_qty' => 'integer',
            'transport_local_rate' => 'decimal:2',
            'transport_local_total' => 'decimal:2',
            'subtotal_transport' => 'decimal:2',

            'hotel_qty' => 'integer',
            'hotel_rate' => 'decimal:2',
            'hotel_total' => 'decimal:2',
            'meal_qty' => 'integer',
            'meal_rate' => 'decimal:2',
            'meal_total' => 'decimal:2',
            'meal_reimbursement_qty' => 'integer',
            'meal_reimbursement_rate' => 'decimal:2',
            'meal_reimbursement_total' => 'decimal:2',
            'local_transit_qty' => 'integer',
            'local_transit_rate' => 'decimal:2',
            'local_transit_total' => 'decimal:2',
            'pocket_money_qty' => 'integer',
            'pocket_money_rate' => 'decimal:2',
            'pocket_money_total' => 'decimal:2',

            'overseas_daily_allowance' => 'decimal:2',
            'overseas_hotel_meal' => 'decimal:2',
            'overseas_transport' => 'decimal:2',
            'overseas_pocket_money' => 'decimal:2',
            'overseas_monthly_allowance' => 'decimal:2',
            'subtotal_per_diem' => 'decimal:2',

            'other_airport_tax' => 'decimal:2',
            'other_laundry' => 'decimal:2',
            'other_equipment' => 'decimal:2',
            'other_book_paper' => 'decimal:2',
            'other_assessor' => 'decimal:2',
            'other_car_rental' => 'decimal:2',
            'other_baggage' => 'decimal:2',
            'other_toll_fuel_parking' => 'decimal:2',
            'subtotal_other' => 'decimal:2',

            'total_cost' => 'decimal:2',
            'transport_evidence' => 'array',
            'per_diem_evidence' => 'array',
            'other_evidence' => 'array',
            'general_evidence' => 'array',
            'component_evidences' => 'array',
        ];
    }

    /**
     * @return array<string, array{label: string, group: string, amount_field: string, directory: string}>
     */
    public static function evidenceComponents(): array
    {
        return [
            'transport_terminal' => [
                'label' => 'Transportasi Terminal / Bandara / Stasiun',
                'group' => 'Jenis Biaya Transportasi',
                'amount_field' => 'transport_terminal_total',
                'directory' => 'sppd-cost-evidences/transport-terminal',
            ],
            'transport_ticket' => [
                'label' => 'Sarana Transportasi (Pesawat / Kereta / Kapal)',
                'group' => 'Jenis Biaya Transportasi',
                'amount_field' => 'transport_ticket_total',
                'directory' => 'sppd-cost-evidences/transport-ticket',
            ],
            'transport_local' => [
                'label' => 'Transport di Tempat Tujuan',
                'group' => 'Jenis Biaya Transportasi',
                'amount_field' => 'transport_local_total',
                'directory' => 'sppd-cost-evidences/transport-local',
            ],
            'hotel' => [
                'label' => 'Hotel / Penginapan',
                'group' => 'Jenis Biaya (Biaya Harian Dinas)',
                'amount_field' => 'hotel_total',
                'directory' => 'sppd-cost-evidences/hotel',
            ],
            'meal' => [
                'label' => 'Uang Makan',
                'group' => 'Jenis Biaya (Biaya Harian Dinas)',
                'amount_field' => 'meal_total',
                'directory' => 'sppd-cost-evidences/meal',
            ],
            'meal_reimbursement' => [
                'label' => 'Penggantian Makan (Kuitansi)',
                'group' => 'Jenis Biaya (Biaya Harian Dinas)',
                'amount_field' => 'meal_reimbursement_total',
                'directory' => 'sppd-cost-evidences/meal-reimbursement',
            ],
            'local_transit' => [
                'label' => 'Uang Angkutan Setempat',
                'group' => 'Jenis Biaya (Biaya Harian Dinas)',
                'amount_field' => 'local_transit_total',
                'directory' => 'sppd-cost-evidences/local-transit',
            ],
            'pocket_money' => [
                'label' => 'Uang Saku / Lumpsum',
                'group' => 'Jenis Biaya (Biaya Harian Dinas)',
                'amount_field' => 'pocket_money_total',
                'directory' => 'sppd-cost-evidences/pocket-money',
            ],
            'overseas_daily_allowance' => [
                'label' => 'Daily Allowance LN',
                'group' => 'Jenis Biaya (Biaya Harian Dinas LN)',
                'amount_field' => 'overseas_daily_allowance',
                'directory' => 'sppd-cost-evidences/overseas-daily',
            ],
            'overseas_hotel_meal' => [
                'label' => 'Penginapan & Makan LN',
                'group' => 'Jenis Biaya (Biaya Harian Dinas LN)',
                'amount_field' => 'overseas_hotel_meal',
                'directory' => 'sppd-cost-evidences/overseas-hotel-meal',
            ],
            'overseas_transport' => [
                'label' => 'Transport Lokal LN',
                'group' => 'Jenis Biaya (Biaya Harian Dinas LN)',
                'amount_field' => 'overseas_transport',
                'directory' => 'sppd-cost-evidences/overseas-transport',
            ],
            'overseas_pocket_money' => [
                'label' => 'Uang Saku LN',
                'group' => 'Jenis Biaya (Biaya Harian Dinas LN)',
                'amount_field' => 'overseas_pocket_money',
                'directory' => 'sppd-cost-evidences/overseas-pocket',
            ],
            'overseas_monthly_allowance' => [
                'label' => 'Monthly Allowance LN',
                'group' => 'Jenis Biaya (Biaya Harian Dinas LN)',
                'amount_field' => 'overseas_monthly_allowance',
                'directory' => 'sppd-cost-evidences/overseas-monthly',
            ],
            'other_airport_tax' => [
                'label' => 'Airport Tax',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_airport_tax',
                'directory' => 'sppd-cost-evidences/other-airport-tax',
            ],
            'other_laundry' => [
                'label' => 'Cuci Pakaian (Laundry)',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_laundry',
                'directory' => 'sppd-cost-evidences/other-laundry',
            ],
            'other_equipment' => [
                'label' => 'Tunjangan Perlengkapan LN',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_equipment',
                'directory' => 'sppd-cost-evidences/other-equipment',
            ],
            'other_book_paper' => [
                'label' => 'Uang Buku & Karya Tulis',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_book_paper',
                'directory' => 'sppd-cost-evidences/other-book-paper',
            ],
            'other_assessor' => [
                'label' => 'Jamuan untuk Tim Assesor',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_assessor',
                'directory' => 'sppd-cost-evidences/other-assessor',
            ],
            'other_car_rental' => [
                'label' => 'Sewa Mobil',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_car_rental',
                'directory' => 'sppd-cost-evidences/other-car-rental',
            ],
            'other_baggage' => [
                'label' => 'Over Baggage',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_baggage',
                'directory' => 'sppd-cost-evidences/other-baggage',
            ],
            'other_toll_fuel_parking' => [
                'label' => 'Tol, BBM dan Parkir',
                'group' => 'Biaya Lain-Lain',
                'amount_field' => 'other_toll_fuel_parking',
                'directory' => 'sppd-cost-evidences/other-toll-fuel-parking',
            ],
        ];
    }

    public function sppd(): BelongsTo
    {
        return $this->belongsTo(Sppd::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function approvalRequests()
    {
        return $this->morphMany(ApprovalRequest::class, 'document');
    }

    public function ensureApprovalRequestExists(?Employee $requester = null): ApprovalRequest
    {
        $policy = ApprovalPolicy::firstOrCreate(
            ['model_type' => static::class],
            ['name' => 'Persetujuan Biaya SPPD']
        );

        $step = ApprovalPolicyStep::firstOrCreate(
            ['approval_policy_id' => $policy->id, 'step_order' => 1],
            [
                'step_name' => 'Persetujuan Manajer',
                'resolver_class' => \App\Services\Approval\Resolvers\ManagerAuthorityResolver::class,
            ]
        );

        $requesterId = $requester?->id
            ?? $this->creator?->employee?->id
            ?? $this->sppd?->employee_id
            ?? Employee::first()?->id;

        $this->status = 'pending';
        $this->saveQuietly();

        $existing = ApprovalRequest::where('document_type', static::class)
            ->where('document_id', $this->id)
            ->latest('id')
            ->first();

        if ($existing && $existing->status === 'pending') {
            return $existing;
        }

        $request = ApprovalRequest::create([
            'document_type' => static::class,
            'document_id' => $this->id,
            'approval_policy_id' => $policy->id,
            'requester_employee_id' => $requesterId,
            'status' => 'pending',
        ]);

        ApprovalStep::create([
            'approval_request_id' => $request->id,
            'approval_policy_step_id' => $step->id,
            'status' => 'pending',
        ]);

        app(\App\Services\Approval\ApprovalNotificationService::class)->notifyPendingApprovers($request);

        return $request;
    }

    /**
     * Hitung ulang total biaya secara otomatis
     */
    public function recalculateTotals(): void
    {
        $this->transport_terminal_total = (float) $this->transport_terminal_qty * (float) $this->transport_terminal_rate;
        $this->transport_ticket_total = (float) $this->transport_ticket_qty * (float) $this->transport_ticket_rate;
        $this->transport_local_total = (float) $this->transport_local_qty * (float) $this->transport_local_rate;
        $this->subtotal_transport = (float) $this->transport_terminal_total + (float) $this->transport_ticket_total + (float) $this->transport_local_total;

        $this->hotel_total = (float) $this->hotel_qty * (float) $this->hotel_rate;
        $this->meal_total = (float) $this->meal_qty * (float) $this->meal_rate;
        $this->meal_reimbursement_total = (float) $this->meal_reimbursement_qty * (float) $this->meal_reimbursement_rate;
        $this->local_transit_total = (float) $this->local_transit_qty * (float) $this->local_transit_rate;
        $this->pocket_money_total = (float) $this->pocket_money_qty * (float) $this->pocket_money_rate;

        $overseasTotal = (float) $this->overseas_daily_allowance +
            (float) $this->overseas_hotel_meal +
            (float) $this->overseas_transport +
            (float) $this->overseas_pocket_money +
            (float) $this->overseas_monthly_allowance;

        $this->subtotal_per_diem = (float) $this->hotel_total +
            (float) $this->meal_total +
            (float) $this->meal_reimbursement_total +
            (float) $this->local_transit_total +
            (float) $this->pocket_money_total +
            $overseasTotal;

        $this->subtotal_other = (float) $this->other_airport_tax +
            (float) $this->other_laundry +
            (float) $this->other_equipment +
            (float) $this->other_book_paper +
            (float) $this->other_assessor +
            (float) $this->other_car_rental +
            (float) $this->other_baggage +
            (float) $this->other_toll_fuel_parking;

        $this->total_cost = (float) $this->subtotal_transport + (float) $this->subtotal_per_diem + (float) $this->subtotal_other;
    }

    public static function getEmptyRatesTemplate(): array
    {
        $template = [];
        foreach (static::$numericFields as $field) {
            $template[$field] = 0;
        }
        return $template;
    }

    /**
     * Dapatkan default tarif standar sesuai Master Tarif Standar (ST-JTK-05)
     */
    public static function getDefaultRates(string $baseType = 'office_base_stay', int $days = 1): array
    {
        $days = max(1, $days);
        $template = static::getEmptyRatesTemplate();

        // 1. Ambil dari Master Data Tarif Standar jika ada
        if (class_exists(\App\Models\SppdRateStandard::class)) {
            $standard = \App\Models\SppdRateStandard::where('category_code', $baseType)
                ->where('is_active', true)
                ->first();

            if ($standard) {
                return $standard->calculateDefaultRates($days, $template);
            }
        }

        switch ($baseType) {
            case 'shift_base_stay':
                $rates = [
                    'transport_terminal_qty' => 2,
                    'transport_terminal_rate' => 112500, // Bandara
                    'pocket_money_qty' => $days,
                    'pocket_money_rate' => 256500, // Lumpsum saku, makan & angkutan
                    'hotel_rate' => 750000,
                ];
                break;

            case 'shift_base_no_stay':
                $rates = [
                    'transport_terminal_qty' => 2,
                    'transport_terminal_rate' => 112500,
                    'pocket_money_qty' => $days,
                    'pocket_money_rate' => 202500, // Lumpsum saku, makan & angkutan
                ];
                break;

            case 'office_base_stay':
            default:
                $rates = [
                    'transport_terminal_qty' => 2, // PP Bandara/Stasiun
                    'transport_terminal_rate' => 100000, // Bandara
                    'meal_qty' => $days,
                    'meal_rate' => 145000, // Uang makan
                    'pocket_money_qty' => $days,
                    'pocket_money_rate' => 120000, // Uang saku
                    'local_transit_qty' => 1,
                    'local_transit_rate' => 75000, // Uang angkutan setempat
                    'hotel_qty' => max(0, $days - 1),
                    'hotel_rate' => 0, // Sesuai kuitansi (maks 750.000)
                ];
                break;
        }

        return array_merge($template, $rates);
    }
}
