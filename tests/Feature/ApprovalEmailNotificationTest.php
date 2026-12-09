<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\BusinessTrip;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Memo;
use App\Models\Organization;
use App\Models\Position;
use App\Models\Sppd;
use App\Models\User;
use App\Notifications\ApprovalStatusNotification;
use App\Services\Approval\ApprovalResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Models\Role;
use Tests\TestCase;

class ApprovalEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoles(): void
    {
        foreach (['Staff', 'Supervisor', 'Manager', 'HR', 'Division Head', 'Admin', 'Superadmin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
    }

    public function test_approval_notification_implements_should_queue(): void
    {
        $notification = new ApprovalStatusNotification(
            event: 'submitted',
            documentTypeLabel: 'Memo',
            documentTitle: '0001/MEMO/MESI/JKT/11/2026',
            requesterName: 'Pemohon Test',
        );

        $this->assertInstanceOf(ShouldQueue::class, $notification);
    }

    public function test_pending_memo_queues_email_to_authorized_manager_and_approval_notifies_requester_and_assigned_employees(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $bdhPos = Position::create(['name' => 'Business Division Head', 'code' => 'BDH', 'level' => 1]);
        $mgrKtrPos = Position::create(['name' => 'Manajer Kontrak', 'code' => 'MGR-KTR', 'level' => 4]);

        $requesterUser = User::factory()->create(['email' => 'pemohon@motiva.test']);
        $requesterUser->assignRole('Staff');
        $requester = Employee::create([
            'user_id' => $requesterUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Pemohon',
            'identity_number' => 'EMP-001',
        ]);

        $assignedUser = User::factory()->create(['email' => 'peserta@motiva.test']);
        $assignedUser->assignRole('Staff');
        $assignedEmp = Employee::create([
            'user_id' => $assignedUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Pegawai Ditugaskan',
            'identity_number' => 'EMP-003',
        ]);

        $bdhUser = User::factory()->create(['email' => 'bdh@motiva.test']);
        $bdhUser->assignRole('Manager');
        Employee::create([
            'user_id' => $bdhUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $bdhPos->id,
            'name' => 'Manajer Kontrak BDH',
            'identity_number' => 'EMP-BDH',
        ]);

        $contractMgrUser = User::factory()->create(['email' => 'kontrak@motiva.test']);
        $contractMgrUser->assignRole('Staff');
        Employee::create([
            'user_id' => $contractMgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrKtrPos->id,
            'name' => 'Manajer Kontrak',
            'identity_number' => 'EMP-KTR',
        ]);

        $managerUser = User::factory()->create(['email' => 'manager@motiva.test']);
        $managerUser->assignRole('Manager');
        $manager = Employee::create([
            'user_id' => $managerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager IT',
            'identity_number' => 'EMP-002',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $requester->id,
            'title' => 'Memo Kunjungan Site',
            'content' => 'Koordinasi infrastruktur',
            'date' => '2026-11-20',
            'participants' => [$assignedEmp->id],
            'status' => 'pending',
        ]);

        Notification::assertSentTo(
            $managerUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($managerUser, $memo): bool {
                $mail = $n->toMail($managerUser);

                return $n->event === 'submitted'
                    && $n->documentTypeLabel === 'Memo'
                    && $n->requesterName === 'Pemohon'
                    && $mail->subject === '[MOTIVA] Permohonan Persetujuan Memo - Memo Kunjungan Site'
                    && $n->actionUrl === \App\Filament\Admin\Resources\MemoResource::getUrl('review', ['record' => $memo, 'from' => 'approvals'], panel: 'admin');
            }
        );
        Notification::assertNotSentTo($bdhUser, ApprovalStatusNotification::class);
        Notification::assertNotSentTo($contractMgrUser, ApprovalStatusNotification::class);
        Notification::assertNotSentTo($requesterUser, ApprovalStatusNotification::class);

        $request = ApprovalRequest::where('document_type', Memo::class)
            ->where('document_id', $memo->id)
            ->firstOrFail();

        (new ApprovalResolver())->approve($request, $manager, 'Disetujui sesuai jadwal');

        Notification::assertSentTo(
            $requesterUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($requesterUser, $memo): bool {
                $mail = $n->toMail($requesterUser);
                $intro = implode("\n", $mail->introLines);
                $rendered = (string) $mail->render();
                $sppdUrl = \App\Filament\Admin\Resources\SppdResource::getUrl('index', panel: 'admin');

                return $n->event === 'approved'
                    && $n->documentTypeLabel === 'Memo'
                    && $n->notes === 'Disetujui sesuai jadwal'
                    && $mail->subject === '[MOTIVA] Pemberitahuan Persetujuan Memo - Memo Kunjungan Site'
                    && $mail->actionUrl === route('memos.print', $memo)
                    && str_contains($intro, 'Dengan hormat, kami informasikan bahwa pengajuan Memo untuk agenda **Memo Kunjungan Site** telah **DISETUJUI**.')
                    && str_contains($intro, 'Mohon segera melengkapi formulir SPPD bagi pegawai yang ditugaskan.')
                    && str_contains($rendered, 'Lengkapi Formulir')
                    && str_contains($rendered, $sppdUrl);
            }
        );
        // Pegawai yang ditugaskan belum mendapat email saat Memo disetujui (menunggu persetujuan Biaya SPPD)
        Notification::assertNotSentTo($assignedUser, ApprovalStatusNotification::class);
        Notification::assertNotSentTo($bdhUser, ApprovalStatusNotification::class);
    }

    public function test_assigned_employee_receives_assignment_email_only_after_sppd_cost_is_approved(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);

        $hrUser = User::factory()->create(['email' => 'hr.cost@motiva.test']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Area',
            'identity_number' => 'EMP-HR-1',
        ]);

        $assignedUser = User::factory()->create(['email' => 'pegawai.dinas@motiva.test']);
        $assignedUser->assignRole('Staff');
        $assignedEmp = Employee::create([
            'user_id' => $assignedUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Andi Wijaya',
            'identity_number' => 'EMP-ASN-1',
        ]);

        $mgrUser = User::factory()->create(['email' => 'mgr.cost@motiva.test']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Area',
            'identity_number' => 'EMP-MGR-1',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $hrEmp->id,
            'title' => 'Memo Dinas Balikpapan',
            'agenda' => 'Audit Sistem Informasi',
            'content' => 'Audit',
            'date' => '2026-11-20',
            'status' => 'approved',
        ]);

        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Audit Sistem Informasi',
            'destination' => 'Balikpapan',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $assignedEmp->id,
            'destination_location' => 'Balikpapan',
            'departure_date' => '2026-11-25',
            'return_date' => '2026-11-27',
            'status' => 'approved',
        ]);

        $cost = \App\Models\SppdCost::create([
            'sppd_id' => $sppd->id,
            'creator_id' => $hrUser->id,
            'official_days' => 3,
            'grand_total' => 2500000,
            'status' => 'pending',
        ]);

        $costReq = $cost->ensureApprovalRequestExists($hrEmp);

        // Saat Biaya SPPD diajukan: Manajer mendapat email pengajuan & pegawai yang ditugaskan mendapat email persetujuan biaya SPPD (belum email penugasan)
        Notification::assertSentTo(
            $assignedUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($assignedUser): bool {
                $mail = $n->toMail($assignedUser);

                return $n->event === 'cost_approval_requested'
                    && $n->documentTypeLabel === 'Biaya SPPD'
                    && $mail->actionText === 'Setujui Biaya SPPD';
            }
        );
        Notification::assertNotSentTo($assignedUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'assigned');

        (new ApprovalResolver())->approve($costReq, $mgrEmp, 'Biaya disetujui');

        Notification::assertSentTo(
            $assignedUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($assignedUser): bool {
                $mail = $n->toMail($assignedUser);

                return $n->event === 'assigned'
                    && $mail->subject === '[MOTIVA] Pemberitahuan Penugasan - Audit Sistem Informasi';
            }
        );
    }

    public function test_sppd_notification_for_manager_includes_employee_count_and_names(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);

        $managerUser = User::factory()->create(['email' => 'mgr.sppd@motiva.test']);
        $managerUser->assignRole('Manager');
        Employee::create([
            'user_id' => $managerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Area',
            'identity_number' => 'EMP-MGR',
        ]);

        $emp1User = User::factory()->create(['email' => 'budi@motiva.test']);
        $emp1User->assignRole('Staff');
        $emp1 = Employee::create([
            'user_id' => $emp1User->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Budi Santoso',
            'identity_number' => 'EMP-101',
        ]);

        $emp2User = User::factory()->create(['email' => 'sari@motiva.test']);
        $emp2User->assignRole('Staff');
        $emp2 = Employee::create([
            'user_id' => $emp2User->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Sari Lestari',
            'identity_number' => 'EMP-102',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $emp1->id,
            'title' => 'Dinas Surabaya',
            'content' => 'Inspeksi jaringan',
            'date' => '2026-11-20',
            'status' => 'draft',
        ]);

        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Inspeksi Jaringan',
            'destination' => 'Surabaya',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-27',
        ]);

        Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $emp1->id,
            'destination_location' => 'Surabaya',
            'departure_date' => '2026-11-25',
            'return_date' => '2026-11-27',
            'status' => 'draft',
        ]);

        Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $emp2->id,
            'destination_location' => 'Surabaya',
            'departure_date' => '2026-11-25',
            'return_date' => '2026-11-27',
            'status' => 'pending',
        ]);

        Notification::assertSentTo(
            $managerUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($managerUser): bool {
                $mail = $n->toMail($managerUser);
                $lines = implode("\n", $mail->introLines);

                return $n->event === 'submitted'
                    && $n->documentTypeLabel === 'SPPD'
                    && ($n->details['Jumlah Pegawai'] ?? null) === '2 orang'
                    && str_contains($n->details['Nama Pegawai'] ?? '', 'Budi Santoso')
                    && str_contains($n->details['Nama Pegawai'] ?? '', 'Sari Lestari')
                    && str_contains($lines, '2 orang')
                    && str_contains($lines, 'Budi Santoso');
            }
        );
    }

    public function test_rejection_queues_email_with_notes_to_requester(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Ops', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);

        $requesterUser = User::factory()->create(['email' => 'staff@motiva.test']);
        $requesterUser->assignRole('Staff');
        $requester = Employee::create([
            'user_id' => $requesterUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Staff Ops',
            'identity_number' => 'EMP-010',
        ]);

        $managerUser = User::factory()->create(['email' => 'mgr.ops@motiva.test']);
        $managerUser->assignRole('Manager');
        $manager = Employee::create([
            'user_id' => $managerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Ops',
            'identity_number' => 'EMP-011',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $requester->id,
            'title' => 'Memo Pengadaan',
            'content' => 'Perjalanan dinas',
            'date' => '2026-11-20',
            'status' => 'pending',
        ]);

        $request = ApprovalRequest::where('document_type', Memo::class)
            ->where('document_id', $memo->id)
            ->firstOrFail();

        (new ApprovalResolver())->reject($request, $manager, 'Tanggal belum sesuai');

        Notification::assertSentTo(
            $requesterUser,
            ApprovalStatusNotification::class,
            fn (ApprovalStatusNotification $n) => $n->event === 'rejected'
                && $n->notes === 'Tanggal belum sesuai'
        );
    }

    public function test_spv_then_manager_and_division_head_receive_notifications_while_bdh_is_skipped(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $area = \App\Models\WorkArea::create(['department_id' => $dept->id, 'name' => 'Jakarta', 'code' => 'JKT']);

        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $spvPos = Position::create(['name' => 'Supervisor', 'code' => 'SPV', 'level' => 2]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $bdhPos = Position::create(['name' => 'Business Division Head', 'code' => 'BDH', 'level' => 1]);
        $mgrKtrPos = Position::create(['name' => 'Manajer Kontrak', 'code' => 'MGR-KTR', 'level' => 4]);
        $divPos = Position::create(['name' => 'Division Head', 'code' => 'DIV', 'level' => 0]);

        $spvUser = User::factory()->create(['email' => 'spv.jkt@motiva.test']);
        $spvUser->assignRole('Supervisor');
        $spv = Employee::create([
            'user_id' => $spvUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $spvPos->id,
            'name' => 'Ikhsan Supervisor',
            'identity_number' => 'EMP-SPV',
        ]);

        $otherSpvUser = User::factory()->create(['email' => 'didiet.jkt@motiva.test']);
        $otherSpvUser->assignRole('Supervisor');
        Employee::create([
            'user_id' => $otherSpvUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $spvPos->id,
            'name' => 'Didiet Supervisor Lain',
            'identity_number' => 'EMP-SPV-2',
        ]);

        $mgrUser = User::factory()->create(['email' => 'mgr.jkt@motiva.test']);
        $mgrUser->assignRole('Manager');
        $mgr = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Jakarta',
            'identity_number' => 'EMP-MGR-JKT',
        ]);
        $area->update(['coordinator_employee_id' => $mgr->id]);

        $bdhUser = User::factory()->create(['email' => 'bdh.kontrak@motiva.test']);
        $bdhUser->assignRole('Manager');
        $bdh = Employee::create([
            'user_id' => $bdhUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $bdhPos->id,
            'name' => 'BDH Kontrak',
            'identity_number' => 'EMP-BDH-2',
        ]);

        $divUser = User::factory()->create(['email' => 'divhead@motiva.test']);
        $divUser->assignRole('Division Head');
        $divHead = Employee::create([
            'user_id' => $divUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $divPos->id,
            'name' => 'Division Head',
            'identity_number' => 'EMP-DIV',
        ]);

        $staffUser = User::factory()->create(['email' => 'staff.jkt@motiva.test']);
        $staffUser->assignRole('Staff');
        $staff = Employee::create([
            'user_id' => $staffUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $spv->id,
            'name' => 'Staff Jakarta',
            'identity_number' => 'EMP-STF-JKT',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $staff->id,
            'title' => 'Dinas JKT',
            'content' => 'Visit',
            'date' => '2026-11-20',
            'status' => 'draft',
        ]);
        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Visit',
            'destination' => 'Jakarta',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-26',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff->id,
            'destination_location' => 'Jakarta',
            'departure_date' => '2026-11-25',
            'return_date' => '2026-11-26',
            'status' => 'pending',
        ]);

        $reqSppd = $sppd->approvalRequests()->firstOrFail();
        $this->assertSame(\App\Services\Approval\Resolvers\SupervisorAuthorityResolver::class, $reqSppd->currentStep()->policyStep->resolver_class);
        $this->assertFalse((new ApprovalResolver())->canApprove($reqSppd, $mgr));

        // Step 1: ONLY direct SPV (Ikhsan) receives SPPD email; other SPV in same area (Didiet) must NOT receive it
        Notification::assertSentTo($spvUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'submitted' && $n->documentTypeLabel === 'SPPD');
        Notification::assertNotSentTo($otherSpvUser, ApprovalStatusNotification::class, fn ($n) => $n->documentTypeLabel === 'SPPD');
        Notification::assertNotSentTo($mgrUser, ApprovalStatusNotification::class, fn ($n) => $n->documentTypeLabel === 'SPPD');

        // Creating a second SPPD in the same Memo for the same direct SPV must keep only 1 email per Memo
        Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff->id,
            'destination_location' => 'Jakarta',
            'departure_date' => '2026-11-25',
            'return_date' => '2026-11-26',
            'status' => 'pending',
        ]);
        Notification::assertSentToTimes($spvUser, ApprovalStatusNotification::class, 1);
        Notification::assertNotSentTo($bdhUser, ApprovalStatusNotification::class);

        (new ApprovalResolver())->approve($reqSppd, $spv, 'OK SPV');

        // Step 2: Manager receives SPPD email after SPV approves
        Notification::assertSentTo($mgrUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'submitted' && $n->documentTypeLabel === 'SPPD');

        (new ApprovalResolver())->approve($reqSppd->fresh(), $mgr, 'OK Manager');

        // Final: Assigned employee / requester receives approved notification
        Notification::assertSentTo($staffUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'approved');

        // Recap flow: Manager -> BDH (skipped email) -> Division Head (receives email)
        $recap = \App\Models\OfficialTravelRecap::create([
            'department_id' => $dept->id,
            'creator_id' => $staffUser->id,
            'period_month' => 11,
            'period_year' => 2026,
            'work_name' => 'Rekap November',
            'total_amount' => 1000000,
            'status' => 'pending',
        ]);
        $recapReq = BusinessTrip::createRecapApprovalFor($recap, $staff, $dept->id);

        (new ApprovalResolver())->approve($recapReq->fresh(), $mgr, 'OK Mgr Recap');
        // Step next is BDH (Division Head Perkasa) -> MUST receive email
        Notification::assertSentTo($bdhUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'submitted' && $n->documentTypeLabel === 'Rekap Perjalanan Dinas');

        (new ApprovalResolver())->approve($recapReq->fresh(), $bdh, 'OK BDH');
        // Step next is Division Head -> Division Head MUST receive email
        Notification::assertSentTo($divUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'submitted');

        (new ApprovalResolver())->approve($recapReq->fresh(), $divHead, 'OK DivHead');
        Notification::assertSentTo($staffUser, ApprovalStatusNotification::class, fn ($n) => $n->event === 'approved' && $n->documentTypeLabel === 'Rekap Perjalanan Dinas');
    }

    public function test_sppd_email_shows_submitter_as_requester_and_filters_subordinates_per_supervisor(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $spvPos = Position::create(['name' => 'Supervisor', 'code' => 'SPV', 'level' => 2]);
        $hrPos = Position::create(['name' => 'HR', 'code' => 'HR', 'level' => 3]);

        $hrUser = User::factory()->create(['name' => 'Maria Ulfah', 'email' => 'maria@motiva.test']);
        $hrUser->assignRole('HR');
        Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $hrPos->id,
            'name' => 'Maria Ulfah',
            'identity_number' => 'EMP-HR-01',
        ]);

        $spvAUser = User::factory()->create(['name' => 'Ikhsan Aditya', 'email' => 'ikhsan@motiva.test']);
        $spvAUser->assignRole('Supervisor');
        $spvA = Employee::create([
            'user_id' => $spvAUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $spvPos->id,
            'name' => 'Ikhsan Aditya',
            'identity_number' => 'EMP-SPV-A',
        ]);

        $spvBUser = User::factory()->create(['name' => 'Didiet', 'email' => 'didiet@motiva.test']);
        $spvBUser->assignRole('Supervisor');
        $spvB = Employee::create([
            'user_id' => $spvBUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $spvPos->id,
            'name' => 'Didiet',
            'identity_number' => 'EMP-SPV-B',
        ]);

        $staff1User = User::factory()->create(['name' => 'Pegawai Satu', 'email' => 'pegawai1@motiva.test']);
        $staff1User->assignRole('Staff');
        $staff1 = Employee::create([
            'user_id' => $staff1User->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'manager_id' => $spvA->id,
            'name' => 'Pegawai Satu',
            'identity_number' => 'EMP-STF-1',
        ]);

        $staff2User = User::factory()->create(['name' => 'Pegawai Dua', 'email' => 'pegawai2@motiva.test']);
        $staff2User->assignRole('Staff');
        $staff2 = Employee::create([
            'user_id' => $staff2User->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'manager_id' => $spvB->id,
            'name' => 'Pegawai Dua',
            'identity_number' => 'EMP-STF-2',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Audit Lapangan',
            'destination' => 'Lampung',
            'start_date' => '2026-04-06',
            'end_date' => '2026-04-10',
        ]);

        $sppd1 = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff1->id,
            'destination_location' => 'Lampung',
            'departure_date' => '2026-04-06',
            'return_date' => '2026-04-10',
            'status' => 'draft',
        ]);
        $sppd2 = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff2->id,
            'destination_location' => 'Lampung',
            'departure_date' => '2026-04-06',
            'return_date' => '2026-04-10',
            'status' => 'draft',
        ]);

        $this->actingAs($hrUser);
        $sppd1->update(['status' => 'pending']);
        $sppd2->update(['status' => 'pending']);

        Notification::assertSentTo(
            $spvAUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($spvAUser): bool {
                $mail = $n->toMail($spvAUser);
                $intro = implode("\n", $mail->introLines);

                return $n->event === 'submitted'
                    && $n->documentTypeLabel === 'SPPD'
                    && $n->requesterName === 'Maria Ulfah'
                    && ($n->details['Jumlah Pegawai'] ?? null) === '1 orang'
                    && ($n->details['Nama Pegawai'] ?? null) === 'Pegawai Satu'
                    && str_contains($mail->subject, ' - Audit Lapangan')
                    && str_contains($intro, 'untuk agenda **Audit Lapangan**');
            }
        );

        Notification::assertSentTo(
            $spvBUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n): bool {
                return $n->event === 'submitted'
                    && $n->documentTypeLabel === 'SPPD'
                    && $n->requesterName === 'Maria Ulfah'
                    && ($n->details['Jumlah Pegawai'] ?? null) === '1 orang'
                    && ($n->details['Nama Pegawai'] ?? null) === 'Pegawai Dua';
            }
        );
    }

    public function test_sppd_manager_approval_notifies_memo_creator_to_adjust_sppd_cost(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $hrPos = Position::create(['name' => 'HR', 'code' => 'HR', 'level' => 3]);

        $hrUser = User::factory()->create(['name' => 'Maria Ulfah', 'email' => 'maria.memo@motiva.test']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $hrPos->id,
            'name' => 'Maria Ulfah',
            'identity_number' => 'EMP-HR-MEMO',
        ]);

        $mgrUser = User::factory()->create(['name' => 'Manajer Area', 'email' => 'mgr.area@motiva.test']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manajer Area',
            'identity_number' => 'EMP-MGR-AREA',
        ]);

        $staffUser = User::factory()->create(['name' => 'Pegawai Dinas', 'email' => 'pegawai.dinas@motiva.test']);
        $staffUser->assignRole('Staff');
        $staffEmp = Employee::create([
            'user_id' => $staffUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Pegawai Dinas',
            'identity_number' => 'EMP-DINAS-1',
        ]);

        $memo = Memo::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'creator_employee_id' => $hrEmp->id,
            'nomor_memo' => '0010/MEMO/MESI/JKT/12/2026',
            'title' => 'Kunjungan Lampung',
            'agenda' => 'Kunjungan Lampung',
            'content' => 'Isi memo kunjungan Lampung',
            'date' => '2026-12-03',
            'status' => 'approved',
        ]);

        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Kunjungan Lampung',
            'destination' => 'Lampung',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-06',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staffEmp->id,
            'destination_location' => 'Lampung',
            'departure_date' => '2026-12-05',
            'return_date' => '2026-12-06',
            'status' => 'pending',
        ]);

        $req = $sppd->approvalRequests()->firstOrFail();
        (new ApprovalResolver())->approve($req, $mgrEmp, 'Disetujui Manajer');

        Notification::assertSentTo(
            $hrUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n) use ($hrUser): bool {
                $mail = $n->toMail($hrUser);
                $intro = implode("\n", $mail->introLines);
                $rendered = (string) $mail->render();

                return $n->event === 'approved'
                    && $n->documentTypeLabel === 'SPPD'
                    && str_contains($mail->subject, ' - Kunjungan Lampung')
                    && str_contains($intro, 'untuk agenda **Kunjungan Lampung**')
                    && str_contains($intro, 'Pegawai Dinas')
                    && str_contains($intro, 'menyesuaikan biaya perjalanan dinas')
                    && str_contains($rendered, 'Sesuaikan Biaya SPPD');
            }
        );
    }

    public function test_manager_sppd_email_only_lists_employees_whose_supervisor_has_approved(): void
    {
        Notification::fake();

        foreach (['Manager', 'Supervisor'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }

        $org = Organization::create(['name' => 'PT Perkasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'MESI', 'code' => 'MESI']);
        $area = \App\Models\WorkArea::create(['code' => 'AREA-SPV', 'name' => 'Area Lampung', 'department_id' => $dept->id]);

        $mgrPos = Position::create(['name' => 'Manajer Area', 'code' => 'MGR', 'level' => 1]);
        $spvPos = Position::create(['name' => 'Supervisor', 'code' => 'SPV', 'level' => 2]);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $mgrUser = User::factory()->create(['name' => 'M Nuramzan Iftari', 'email' => 'mgr.lampung@example.com']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
            'user_id' => $mgrUser->id,
            'name' => 'M Nuramzan Iftari',
            'identity_number' => 'MGR-LMP-01',
        ]);
        $area->update(['coordinator_employee_id' => $mgrEmp->id]);

        $spvAUser = User::factory()->create(['name' => 'Supervisor A', 'email' => 'spv.a@example.com']);
        $spvAUser->assignRole('Supervisor');
        $spvAEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $spvPos->id,
            'user_id' => $spvAUser->id,
            'name' => 'Supervisor A',
            'identity_number' => 'SPV-A-01',
        ]);

        $spvBUser = User::factory()->create(['name' => 'Supervisor B', 'email' => 'spv.b@example.com']);
        $spvBUser->assignRole('Supervisor');
        $spvBEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $spvPos->id,
            'user_id' => $spvBUser->id,
            'name' => 'Supervisor B',
            'identity_number' => 'SPV-B-01',
        ]);

        $empA = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $spvAEmp->id,
            'name' => 'Muhajirin',
            'identity_number' => 'STF-A-01',
        ]);

        $empB = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $spvBEmp->id,
            'name' => 'Chairunnisa',
            'identity_number' => 'STF-B-01',
        ]);

        $memo = Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $mgrEmp->id,
            'to_recipient' => 'Manager',
            'agenda' => 'Sinkronisasi Data Laporan Aset',
            'content' => 'Isi memo',
            'status' => 'approved',
        ]);
        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Sinkronisasi Data Laporan Aset',
            'destination' => 'Lampung',
            'start_date' => '2026-04-06',
            'end_date' => '2026-04-10',
        ]);

        $sppdA = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $empA->id,
            'destination_location' => 'Lampung',
            'departure_date' => '2026-04-06',
            'return_date' => '2026-04-10',
            'status' => 'pending',
        ]);
        $sppdB = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $empB->id,
            'destination_location' => 'Lampung',
            'departure_date' => '2026-04-06',
            'return_date' => '2026-04-10',
            'status' => 'pending',
        ]);

        // Supervisor A menyetujui SPPD Muhajirin; SPPD Chairunnisa masih menunggu Supervisor B
        $reqA = $sppdA->approvalRequests()->firstOrFail();
        (new ApprovalResolver())->approve($reqA, $spvAEmp, 'OK SPV A');

        Notification::assertSentTo(
            $mgrUser,
            ApprovalStatusNotification::class,
            function (ApprovalStatusNotification $n): bool {
                return $n->event === 'submitted'
                    && $n->documentTypeLabel === 'SPPD'
                    && ($n->details['Jumlah Pegawai'] ?? null) === '1 orang'
                    && ($n->details['Nama Pegawai'] ?? null) === 'Muhajirin'
                    && ! str_contains((string) ($n->details['Nama Pegawai'] ?? ''), 'Chairunnisa');
            }
        );
    }

    public function test_official_travel_recap_notifies_division_head_perkasa_and_pgn_sequentially(): void
    {
        $this->seedRoles();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Notification::fake();

        $pgnOrg = Organization::create(['name' => 'PT PGN', 'code' => 'PGN']);
        $pkjOrg = Organization::create(['name' => 'PT Perkasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $pkjOrg->id, 'name' => 'MESI', 'code' => 'MESI']);

        $hrPos = Position::create(['name' => 'HR Officer', 'code' => 'HRO', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $bdhPos = Position::create(['name' => 'Business Division Head', 'code' => 'BDH-PKJ', 'level' => 0]);
        $divPos = Position::create(['name' => 'Division Head', 'code' => 'DIV-PGN', 'level' => 0]);

        $hrUser = User::factory()->create(['email' => 'hr.recap@motiva.test', 'name' => 'Maria Ulfah']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $pkjOrg->id,
            'department_id' => $dept->id,
            'position_id' => $hrPos->id,
            'name' => 'Maria Ulfah',
            'identity_number' => 'EMP-HR-RPD',
        ]);

        $mgrUser = User::factory()->create(['email' => 'mgr.recap@motiva.test', 'name' => 'M Nuramzan Iftari']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $pkjOrg->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'M Nuramzan Iftari',
            'identity_number' => 'EMP-MGR-RPD',
        ]);

        $bdhUser = User::factory()->create(['email' => 'bdh.perkasa@motiva.test', 'name' => 'Div Head Perkasa']);
        $bdhUser->assignRole('Division Head');
        $bdhEmp = Employee::create([
            'user_id' => $bdhUser->id,
            'organization_id' => $pkjOrg->id,
            'department_id' => $dept->id,
            'position_id' => $bdhPos->id,
            'name' => 'Div Head Perkasa',
            'identity_number' => 'EMP-BDH-PKJ',
        ]);

        $pgnDivUser = User::factory()->create(['email' => 'div.pgn@motiva.test', 'name' => 'Div Head PGN']);
        $pgnDivUser->assignRole('Division Head');
        $pgnDivEmp = Employee::create([
            'user_id' => $pgnDivUser->id,
            'organization_id' => $pgnOrg->id,
            'department_id' => $dept->id,
            'position_id' => $divPos->id,
            'name' => 'Div Head PGN',
            'identity_number' => 'EMP-DIV-PGN',
        ]);

        $recap = \App\Models\OfficialTravelRecap::create([
            'creator_id' => $hrUser->id,
            'recap_number' => '0001/RPD/MESI/JKT/12/2026',
            'period_label' => 'Desember 2026',
            'work_name' => 'Pekerjaan MESI',
            'total_work_cost' => 2400000,
            'manfee_percent' => 10,
            'manfee_amount' => 240000,
            'grand_total' => 2640000,
        ]);

        $this->actingAs($hrUser);
        \App\Filament\Admin\Support\RecapTableSupport::submitRecapRecord($recap);

        // Step 1: Manajer menerima email dengan Total Tagihan = Rp 2.640.000
        Notification::assertSentTo(
            $mgrUser,
            ApprovalStatusNotification::class,
            fn (ApprovalStatusNotification $n): bool => $n->event === 'submitted'
                && $n->documentTypeLabel === 'Rekap Perjalanan Dinas'
                && ($n->details['Total Tagihan'] ?? null) === 'Rp 2.640.000'
        );

        // Step 2: Manajer menyetujui -> Division Head Perkasa menerima notifikasi email
        $req = \App\Filament\Admin\Support\RecapTableSupport::latestApproval($recap);
        (new ApprovalResolver())->approve($req, $mgrEmp, 'OK Manajer');

        Notification::assertSentTo(
            $bdhUser,
            ApprovalStatusNotification::class,
            fn (ApprovalStatusNotification $n): bool => $n->event === 'submitted'
                && $n->documentTypeLabel === 'Rekap Perjalanan Dinas'
                && ($n->details['Total Tagihan'] ?? null) === 'Rp 2.640.000'
        );

        // Step 3: Division Head Perkasa menyetujui -> Division Head PGN menerima notifikasi email
        (new ApprovalResolver())->approve($req->fresh(), $bdhEmp, 'OK Perkasa');

        Notification::assertSentTo(
            $pgnDivUser,
            ApprovalStatusNotification::class,
            fn (ApprovalStatusNotification $n): bool => $n->event === 'submitted'
                && $n->documentTypeLabel === 'Rekap Perjalanan Dinas'
                && ($n->details['Total Tagihan'] ?? null) === 'Rp 2.640.000'
        );
    }

    public function test_assigned_employee_who_already_approved_sppd_cost_receives_no_email_notifications(): void
    {
        $this->seedRoles();
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);

        $hrUser = User::factory()->create(['email' => 'hr.nosend@motiva.test']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Pengaju',
            'identity_number' => 'EMP-HR-NS',
        ]);

        $mgrUser = User::factory()->create(['email' => 'mgr.nosend@motiva.test']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Penyetuju',
            'identity_number' => 'EMP-MGR-NS',
        ]);

        $assignedUser = User::factory()->create(['email' => 'pegawai.nosend@motiva.test']);
        $assignedUser->assignRole('Staff');
        $assignedEmp = Employee::create([
            'user_id' => $assignedUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Pegawai Sudah Setuju',
            'identity_number' => 'EMP-ASN-NS',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Kunjungan Lapangan',
            'destination' => 'Lampung',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
        ]);
        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $assignedEmp->id,
            'sppd_number' => '0010/SPPD/MESI/12/2026',
            'destination_location' => 'Lampung',
            'departure_date' => '2026-12-01',
            'return_date' => '2026-12-03',
            'total_days' => 3,
            'status' => 'approved',
        ]);
        $cost = \App\Models\SppdCost::create([
            'sppd_id' => $sppd->id,
            'creator_id' => $hrUser->id,
            'official_days' => 3,
            'total_cost' => 1200000,
            'status' => 'draft',
        ]);

        // Pegawai yang ditugaskan sudah menyetujui / menandatangani biaya SPPD terlebih dahulu
        app(\App\Services\Signature\SignatureService::class)->signDocument(
            $cost,
            $assignedEmp,
            'requester',
            'Menyetujui rincian biaya',
            $assignedUser
        );

        $costReq = $cost->ensureApprovalRequestExists($hrEmp);

        // Saat diajukan: Manajer menerima email, tetapi pegawai yang sudah setuju tidak dikirimi email
        Notification::assertSentTo($mgrUser, ApprovalStatusNotification::class);
        Notification::assertNotSentTo($assignedUser, ApprovalStatusNotification::class);

        // Saat disetujui Manajer: pegawai yang sudah setuju tetap tidak dikirimi email apapun
        (new ApprovalResolver())->approve($costReq, $mgrEmp, 'Disetujui Manajer');
        Notification::assertNotSentTo($assignedUser, ApprovalStatusNotification::class);
    }

    public function test_overtime_recap_only_notifies_and_allows_manager_in_same_work_area(): void
    {
        $this->seedRoles();
        Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'PGN']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'IT', 'code' => 'MESI']);
        $areaSub = \App\Models\WorkArea::create(['department_id' => $dept->id, 'name' => 'Surabaya', 'code' => 'SUB']);
        $areaJkt = \App\Models\WorkArea::create(['department_id' => $dept->id, 'name' => 'Jakarta', 'code' => 'JKT']);

        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);

        $mgrSubUser = User::factory()->create(['email' => 'mgr.sub@motiva.test', 'name' => 'Manager Surabaya']);
        $mgrSubUser->assignRole('Manager');
        $mgrSubEmp = Employee::create([
            'user_id' => $mgrSubUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSub->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Surabaya',
            'identity_number' => 'EMP-MGR-SUB',
        ]);
        $areaSub->update(['coordinator_employee_id' => $mgrSubEmp->id]);

        $mgrJktUser = User::factory()->create(['email' => 'mgr.jkt@motiva.test', 'name' => 'Manager Jakarta']);
        $mgrJktUser->assignRole('Manager');
        $mgrJktEmp = Employee::create([
            'user_id' => $mgrJktUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaJkt->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Jakarta',
            'identity_number' => 'EMP-MGR-JKT',
        ]);
        $areaJkt->update(['coordinator_employee_id' => $mgrJktEmp->id]);

        $hrSubUser = User::factory()->create(['email' => 'hr.sub@motiva.test', 'name' => 'HR Surabaya']);
        $hrSubUser->assignRole('HR');
        $hrSubEmp = Employee::create([
            'user_id' => $hrSubUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSub->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Surabaya',
            'identity_number' => 'EMP-HR-SUB',
        ]);

        $workerSub = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSub->id,
            'position_id' => $staffPos->id,
            'name' => 'Heru Surabaya',
            'identity_number' => 'EMP-WRK-SUB',
        ]);

        $recap = \App\Models\OvertimeRecap::create([
            'recap_number' => '0001/REKAP-LEMBUR/MESI/04/2026',
            'period_month' => 4,
            'period_year' => 2026,
            'title' => 'Rekap Lembur Surabaya',
            'department_id' => $dept->id,
            'creator_id' => $hrSubUser->id,
            'total_shift_amount' => 500000,
            'total_non_shift_amount' => 0,
            'grand_total' => 500000,
            'status' => 'draft',
        ]);

        \App\Models\OvertimeRecapItem::create([
            'overtime_recap_id' => $recap->id,
            'employee_id' => $workerSub->id,
            'shift_hours' => 5,
            'shift_amount' => 500000,
            'non_shift_hours' => 0,
            'non_shift_amount' => 0,
            'total_amount' => 500000,
        ]);

        $req = $recap->ensureApprovalRequestExists($hrSubEmp);

        // Hanya Manajer Surabaya yang menerima email (tepat 1x) & berwenang menyetujui; Manajer Jakarta tidak
        Notification::assertSentToTimes($mgrSubUser, ApprovalStatusNotification::class, 1);
        Notification::assertNotSentTo($mgrJktUser, ApprovalStatusNotification::class);

        $resolver = new ApprovalResolver();
        $this->assertTrue($resolver->canApprove($req, $mgrSubEmp));
        $this->assertFalse($resolver->canApprove($req, $mgrJktEmp));
    }
}
