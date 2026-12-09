<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\OvertimeSettingsPage;
use App\Filament\Admin\Resources\OvertimeApprovalResource;
use App\Filament\Admin\Resources\OvertimeOrderResource;
use App\Models\Department;
use App\Models\DocumentSignature;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OvertimeOrder;
use App\Models\OvertimeSetting;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkArea;
use App\Notifications\ApprovalStatusNotification;
use App\Services\Overtime\OvertimeWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use App\Models\Role;
use Tests\TestCase;

class DomainOvertimeTest extends TestCase
{
    use RefreshDatabase;

    private string $dummyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function seedRoles(): void
    {
        foreach (['Superadmin', 'Admin', 'HR', 'Manager', 'Supervisor', 'Division Head', 'Staff'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_overtime_settings_controls_who_can_create_spkl(): void
    {
        $this->seedRoles();

        $hr = User::factory()->create();
        $hr->assignRole('HR');

        $spv = User::factory()->create();
        $spv->assignRole('Supervisor');

        $mgr = User::factory()->create();
        $mgr->assignRole('Manager');

        $staff = User::factory()->create();
        $staff->assignRole('Staff');

        $this->actingAs($hr);
        $this->assertTrue(OvertimeOrderResource::canCreate());

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(OvertimeSettingsPage::class)
            ->fillForm([
                'allowed_creator_roles' => ['Manager'],
                'fs_number' => '05',
                'revision_number' => '01',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->actingAs($hr);
        $this->assertFalse(OvertimeOrderResource::canCreate());

        $this->actingAs($spv);
        $this->assertFalse(OvertimeOrderResource::canCreate());

        $this->actingAs($mgr);
        $this->assertTrue(OvertimeOrderResource::canCreate());

        $this->actingAs($staff);
        $this->assertFalse(OvertimeOrderResource::canCreate());
    }

    public function test_two_stage_overtime_workflow_signatures_notifications_and_pdf(): void
    {
        $this->seedRoles();
        Notification::fake();

        $org = Organization::create(['name' => 'PT Perkasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operation and Maintenance Management Region III', 'code' => 'MESI']);
        $areaSby = WorkArea::create(['department_id' => $dept->id, 'name' => 'Surabaya', 'code' => 'SBY']);
        $areaJkt = WorkArea::create(['department_id' => $dept->id, 'name' => 'Jakarta', 'code' => 'JKT']);

        $staffPos = Position::create(['name' => 'Operator', 'code' => 'OPR', 'level' => 4]);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);

        $hrUser = User::factory()->create(['email' => 'hr.sby@motiva.test']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSby->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Surabaya',
            'identity_number' => 'HR-SBY',
        ]);

        $mgrSbyUser = User::factory()->create([
            'email' => 'azwar@motiva.test',
            'signature_type' => 'draw',
            'signature_data' => $this->dummyPng,
        ]);
        $mgrSbyUser->assignRole('Manager');
        $mgrSbyEmp = Employee::create([
            'user_id' => $mgrSbyUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSby->id,
            'position_id' => $mgrPos->id,
            'name' => 'Azwar Oktaviansyah',
            'identity_number' => 'MGR-SBY',
        ]);

        $mgrJktUser = User::factory()->create(['email' => 'mgr.jkt@motiva.test']);
        $mgrJktUser->assignRole('Manager');
        Employee::create([
            'user_id' => $mgrJktUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaJkt->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Jakarta',
            'identity_number' => 'MGR-JKT',
        ]);

        $workerUser = User::factory()->create([
            'email' => 'heru@motiva.test',
            'signature_type' => 'draw',
            'signature_data' => $this->dummyPng,
        ]);
        $workerUser->assignRole('Staff');
        $workerEmp = Employee::create([
            'user_id' => $workerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $areaSby->id,
            'position_id' => $staffPos->id,
            'name' => 'Heru Widodo',
            'identity_number' => 'EMP-HERU',
        ]);

        // 1. HR Surabaya creates SPKL (Bagian A)
        $order = OvertimeOrder::create([
            'employee_id' => $workerEmp->id,
            'creator_employee_id' => $hrEmp->id,
            'creator_user_id' => $hrUser->id,
            'satuan_kerja' => 'Operation and Maintenance Management Region III',
            'location_city' => 'Surabaya',
            'overtime_date' => '2026-04-02',
            'command_date' => '2026-04-01',
            'overtime_type' => 'Biasa',
            'work_description' => 'Lembur 4 jam menggantikan cuti Fariz, monitoring dan pengaturan penyaluran jaringan Gas Bumi.',
        ]);

        $workflow = app(OvertimeWorkflowService::class);
        $workflow->submitCommand($order);

        Notification::assertSentTo($mgrSbyUser, ApprovalStatusNotification::class);
        Notification::assertNotSentTo($mgrJktUser, ApprovalStatusNotification::class);

        // Manager Jakarta cannot see Surabaya overtime
        $this->actingAs($mgrJktUser);
        $this->assertSame(0, OvertimeApprovalResource::getEloquentQuery()->count());
        $this->assertSame(0, OvertimeOrderResource::getEloquentQuery()->count());

        // 2. Manager Surabaya approves Stage 1 (Bagian A) -> SPKL number generated + command_manager signature
        $this->actingAs($mgrSbyUser);
        $this->assertSame(1, OvertimeApprovalResource::getEloquentQuery()->count());
        $workflow->approveCommand($order->fresh(), $mgrSbyEmp, 'Laksanakan sesuai jadwal');

        $order->refresh();
        $this->assertSame('command_approved', $order->status);
        $this->assertSame('approved', $order->command_status);
        $this->assertMatchesRegularExpression('#^\d{4}/SPKL/MESI/SBY/\d{2}/\d{4}$#', (string) $order->overtime_number);

        $this->assertDatabaseHas('document_signatures', [
            'document_type' => OvertimeOrder::class,
            'document_id' => $order->id,
            'user_id' => $mgrSbyUser->id,
            'role_type' => 'command_manager',
        ]);

        Notification::assertSentTo($workerUser, ApprovalStatusNotification::class);

        // 3. Assigned worker submits Stage 2 (Bagian B) with time & result + requester signature
        $this->actingAs($workerUser);
        $this->assertSame(1, OvertimeOrderResource::getEloquentQuery()->count());
        $workflow->submitReport($order->fresh(), $workerEmp, [
            'start_time' => '19:00',
            'end_time' => '23:00',
            'report_date' => '2026-04-08',
            'actual_result' => 'Lembur 4 jam menggantikan cuti Fariz, monitoring dan pengaturan penyaluran jaringan Gas Bumi.',
        ]);

        $order->refresh();
        $this->assertSame('report_pending', $order->status);
        $this->assertSame('pending', $order->report_status);
        $this->assertSame('19:00', $order->start_time);
        $this->assertSame('23:00', $order->end_time);

        $this->assertDatabaseHas('document_signatures', [
            'document_type' => OvertimeOrder::class,
            'document_id' => $order->id,
            'user_id' => $workerUser->id,
            'role_type' => 'requester',
        ]);

        // 4. Manager Surabaya approves Stage 2 (Bagian B) -> approved + report_manager signature
        $this->actingAs($mgrSbyUser);
        $workflow->approveReport($order->fresh(), $mgrSbyEmp, 'Pertanggungjawaban disahkan');

        $order->refresh();
        $this->assertSame('approved', $order->status);
        $this->assertSame('approved', $order->report_status);

        $reportSig = DocumentSignature::where('document_type', OvertimeOrder::class)
            ->where('document_id', $order->id)
            ->where('role_type', 'report_manager')
            ->first();
        $this->assertNotNull($reportSig);

        // 5. Verify PDF rendering and QR signature verification & download
        $this->actingAs($workerUser)
            ->get(route('overtimes.print', $order))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->get(route('signatures.verify', $reportSig->token))
            ->assertSuccessful()
            ->assertSee($order->overtime_number)
            ->assertSee('Azwar Oktaviansyah');

        $this->get(route('signatures.download', $reportSig->token))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_overtime_tariff_multiplier_and_holiday_classification(): void
    {
        $calculator = app(\App\Services\Overtime\OvertimeCalculatorService::class);

        // Formula: MAX(75% * (UD + TP) / 173, UD / 173)
        // Heru Widodo: UD = 5,730,000, TP = 900,000 -> 33,121.3873
        $tariff1 = $calculator->calculateHourlyTariff(5730000, 900000);
        $this->assertEqualsWithDelta(33121.3873, $tariff1, 0.01);

        // Asep Najiulloh: UD = 5,500,000, TP = 250,000 -> 31,791.9075
        $tariff2 = $calculator->calculateHourlyTariff(5500000, 250000);
        $this->assertEqualsWithDelta(31791.9075, $tariff2, 0.01);

        // 5-day workweek multiplier (N vs L)
        $this->assertSame(7.5, $calculator->calculateMultiplier(4, 'N'));
        $this->assertSame(16.0, $calculator->calculateMultiplier(8, 'L'));
        $this->assertSame(19.0, $calculator->calculateMultiplier(9, 'L'));
        $this->assertSame(23.0, $calculator->calculateMultiplier(10, 'L'));

        // Exact Excel match: 4h on N @ 33,121.3873 = 248,410.40
        $this->assertEqualsWithDelta(248410.40, $tariff1 * 7.5, 0.5);

        // National Holiday classification
        \App\Models\NationalHoliday::create([
            'holiday_date' => '2026-04-03',
            'name' => 'Wafat Yesus Kristus',
            'is_active' => true,
        ]);

        // 2026-04-02 is Thursday (weekday) -> N for both non_shift & shift
        $this->assertSame('N', $calculator->resolveDayType('2026-04-02', 'non_shift'));
        $this->assertSame('N', $calculator->resolveDayType('2026-04-02', 'shift'));

        // 2026-04-03 is National Holiday -> L for both non_shift & shift
        $this->assertSame('L', $calculator->resolveDayType('2026-04-03', 'non_shift'));
        $this->assertSame('L', $calculator->resolveDayType('2026-04-03', 'shift'));

        // 2026-04-04 is Saturday -> L for non_shift, N for shift (unless is_shift_day_off)
        $this->assertSame('L', $calculator->resolveDayType('2026-04-04', 'non_shift'));
        $this->assertSame('N', $calculator->resolveDayType('2026-04-04', 'shift', false));
        $this->assertSame('L', $calculator->resolveDayType('2026-04-04', 'shift', true));

        // 2026-04-06 is Monday -> N for non_shift normally, but L if Shift employee is backing up Non-Shift on their shift day off
        $this->assertSame('N', $calculator->resolveDayType('2026-04-06', 'non_shift', false));
        $this->assertSame('L', $calculator->resolveDayType('2026-04-06', 'non_shift', true));
    }

    public function test_overtime_compliance_validation_warning_and_block_modes(): void
    {
        $org = Organization::create(['code' => 'PKJ', 'name' => 'PT Permata Karya Jasa']);
        $dept = Department::create(['organization_id' => $org->id, 'code' => 'MESI', 'name' => 'Operation & Maintenance']);
        $area = WorkArea::create(['department_id' => $dept->id, 'code' => 'SBY', 'name' => 'Surabaya']);
        $staffPos = Position::create(['code' => 'NO', 'name' => 'Network Operator']);
        $mgrPos = Position::create(['code' => 'MGR', 'name' => 'Manajer Area']);

        Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);

        $mgrUser = User::factory()->create();
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manajer Area',
            'identity_number' => 'EMP-MGR-CMP',
        ]);

        $workerUser = User::factory()->create();
        $workerUser->assignRole('Staff');
        $workerEmp = Employee::create([
            'user_id' => $workerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Operator Test',
            'identity_number' => 'EMP-OP-CMP',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
            'overtime_work_mode' => 'non_shift',
        ]);

        $workflow = app(OvertimeWorkflowService::class);

        // Warning mode: > 4h on weekday without compliance_override_reason must fail
        OvertimeSetting::current()->update([
            'max_daily_hours_weekday' => 4,
            'max_weekly_hours' => 18,
            'compliance_mode' => 'warning',
        ]);

        $order = OvertimeOrder::create([
            'employee_id' => $workerEmp->id,
            'creator_employee_id' => $mgrEmp->id,
            'creator_user_id' => $mgrUser->id,
            'satuan_kerja' => 'O&M',
            'location_city' => 'Surabaya',
            'overtime_date' => '2026-04-02',
            'command_date' => '2026-04-01',
            'overtime_type' => 'Emergency',
            'work_mode' => 'non_shift',
            'planned_hours' => 6,
            'work_description' => 'Perbaikan darurat pipa',
        ]);

        try {
            $workflow->submitCommand($order);
            $this->fail('Expected exception when exceeding weekday 4h limit without override reason');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Wajib isi Catatan Khusus', $e->getMessage());
        }

        // Providing override reason in warning mode succeeds
        $order->update(['compliance_override_reason' => 'Darurat kebocoran pipa utama']);
        $workflow->submitCommand($order->fresh());
        $order->refresh();
        $this->assertSame('warning', $order->compliance_status);

        // Block mode rejects even with override reason
        OvertimeSetting::current()->update(['compliance_mode' => 'block']);
        $order2 = OvertimeOrder::create([
            'employee_id' => $workerEmp->id,
            'creator_employee_id' => $mgrEmp->id,
            'creator_user_id' => $mgrUser->id,
            'satuan_kerja' => 'O&M',
            'location_city' => 'Surabaya',
            'overtime_date' => '2026-04-09',
            'command_date' => '2026-04-08',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'planned_hours' => 6,
            'compliance_override_reason' => 'Tetap coba ajukan',
            'work_description' => 'Pekerjaan rutin',
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('melebihi batas PP 35/2021');
        $workflow->submitCommand($order2);
    }

    public function test_monthly_overtime_recap_separates_shift_and_non_shift_and_prints_pdf(): void
    {
        $org = Organization::create(['code' => 'PKJ', 'name' => 'PT Permata Karya Jasa']);
        $dept = Department::create(['organization_id' => $org->id, 'code' => 'MESI', 'name' => 'Operation & Maintenance']);
        $area = WorkArea::create(['department_id' => $dept->id, 'code' => 'SBY', 'name' => 'Surabaya']);
        $staffPos = Position::create(['code' => 'NO', 'name' => 'Network Operator']);
        $bdhPos = Position::create(['code' => 'BDH', 'name' => 'Business Division Head']);

        $user = User::factory()->create();
        $emp = Employee::create([
            'user_id' => $user->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'name' => 'Heru Widodo',
            'identity_number' => '2119900050',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
            'overtime_work_mode' => 'shift',
        ]);

        Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $bdhPos->id,
            'name' => 'Khairul Khitam',
            'identity_number' => 'BDH-001',
        ]);

        // 1. Shift order on weekday (4h -> 248,410.40)
        OvertimeOrder::create([
            'overtime_number' => '0001/SPKL/MESI/SBY/04/2026',
            'employee_id' => $emp->id,
            'satuan_kerja' => 'O&M',
            'location_city' => 'Surabaya',
            'overtime_date' => '2026-04-02',
            'command_date' => '2026-04-01',
            'overtime_type' => 'Biasa',
            'work_mode' => 'shift',
            'day_type' => 'N',
            'actual_hours' => 4,
            'hourly_tariff' => 33121.3873,
            'multiplier' => 7.5,
            'overtime_pay' => 248410.40,
            'work_description' => 'Lembur Shift',
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
        ]);

        // 2. Non-Shift order on holiday (15h -> 993,641.62)
        OvertimeOrder::create([
            'overtime_number' => '0002/SPKL/MESI/SBY/04/2026',
            'employee_id' => $emp->id,
            'satuan_kerja' => 'O&M',
            'location_city' => 'Surabaya',
            'overtime_date' => '2026-04-03',
            'command_date' => '2026-04-02',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'day_type' => 'L',
            'actual_hours' => 15,
            'hourly_tariff' => 33121.3873,
            'multiplier' => 30.0,
            'overtime_pay' => 993641.62,
            'work_description' => 'Lembur Non-Shift',
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
        ]);

        $recap = \App\Models\OvertimeRecap::create([
            'recap_number' => \App\Models\OvertimeRecap::generateRecapNumber(4, 2026),
            'period_month' => 4,
            'period_year' => 2026,
            'title' => 'Rekapitulasi Biaya Reimbursement Lembur Personil',
            'department_id' => $dept->id,
            'creator_id' => $user->id,
            'status' => 'draft',
        ])->recalculateFromOrders();

        $this->assertEquals(248410, $recap->total_shift_amount);
        $this->assertEquals(993642, $recap->total_non_shift_amount);
        $this->assertEquals(1242052, $recap->grand_total);
        $this->assertCount(1, $recap->items);

        $this->actingAs($user)
            ->get(route('overtime-recaps.print', $recap))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_google_calendar_holiday_sync_imports_holidays_and_cuti_bersama(): void
    {
        $ics = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
DTSTART;VALUE=DATE:20260403
SUMMARY:Wafat Yesus Kristus
DESCRIPTION:Hari libur nasional
END:VEVENT
BEGIN:VEVENT
DTSTART;VALUE=DATE:20260320
SUMMARY:Cuti Bersama Idul Fitri
DESCRIPTION:Cuti bersama
END:VEVENT
BEGIN:VEVENT
DTSTART;VALUE=DATE:20250101
SUMMARY:Tahun Baru 2025
DESCRIPTION:Tahun lalu
END:VEVENT
END:VCALENDAR
ICS;

        \Illuminate\Support\Facades\Http::fake([
            \App\Services\Overtime\NationalHolidaySyncService::GOOGLE_INDONESIA_ICS_URL => \Illuminate\Support\Facades\Http::response($ics, 200),
        ]);

        $result = app(\App\Services\Overtime\NationalHolidaySyncService::class)->syncYear(2026);

        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(2, $result['total']);

        $this->assertTrue(\App\Models\NationalHoliday::isHoliday('2026-04-03'));
        $this->assertTrue(\App\Models\NationalHoliday::isHoliday('2026-03-20'));
        $this->assertFalse(\App\Models\NationalHoliday::isHoliday('2025-01-01'));
    }

    public function test_workflow_guide_page_renders_with_live_counters(): void
    {
        Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Staff');

        $this->actingAs($user);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Admin\Pages\WorkflowGuidePage::class)
            ->assertSuccessful()
            ->assertSee('Flowchart Perjalanan Dinas')
            ->assertSee('Flowchart Kerja Lembur')
            ->assertSee('Matriks Peran');
    }

    public function test_unified_travel_and_overtime_settings_page_saves_all_settings(): void
    {
        Role::firstOrCreate(['name' => 'HR', 'guard_name' => 'web']);
        $hr = User::factory()->create();
        $hr->assignRole('HR');

        $this->actingAs($hr);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Admin\Pages\TravelAndOvertimeSettingsPage::class)
            ->assertSuccessful()
            ->fillForm([
                'form_filler_role' => 'Staff',
                'transport_manfee_percent' => 4.5,
                'travel_manfee_percent' => 5.5,
                'allowed_creator_roles' => ['HR', 'Manager'],
                'fs_number' => '05',
                'revision_number' => '02',
                'max_daily_hours_weekday' => 4,
                'max_weekly_hours' => 18,
                'compliance_mode' => 'warning',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Staff', \App\Models\SppdSetting::current()->form_filler_role);
        $this->assertEquals(4.5, \App\Models\ReimbursementSetting::current()->transport_manfee_percent);
        $this->assertSame('02', OvertimeSetting::current()->revision_number);

        Livewire::test(\App\Livewire\NationalHolidayManager::class)
            ->assertSuccessful();
    }

    public function test_dynamic_overtime_calculation_parameters_from_settings(): void
    {
        OvertimeSetting::current()->update([
            'monthly_divisor_hours' => 160,
            'tariff_base_percentage' => 80,
            'weekday_first_hour_multiplier' => 2.0,
            'weekday_next_hour_multiplier' => 2.5,
            'rounding_mode' => 'up',
        ]);

        $calc = app(\App\Services\Overtime\OvertimeCalculatorService::class);

        // UD = 4,000,000, TP = 2,000,000 -> 80% * 6,000,000 / 160 = 30,000 > 4,000,000 / 160 = 25,000
        $this->assertEquals(30000.0, $calc->calculateHourlyTariff(4000000, 2000000));
        // 3 hours on N: 2.0 + 2 * 2.5 = 7.0
        $this->assertSame(7.0, $calc->calculateMultiplier(3, 'N'));
        $this->assertSame(1001.0, $calc->roundAmount(1000.1));
    }

    public function test_overtime_form_auto_calculates_planned_hours_from_start_and_end_time(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $hrUser = User::factory()->create(['name' => 'HR Lembur']);
        $hrUser->assignRole('HR');
        Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Lembur',
            'identity_number' => 'HR-OT',
        ]);

        $workerUser = User::factory()->create(['name' => 'Pegawai Lembur']);
        $workerUser->assignRole('Staff');
        $worker = Employee::create([
            'user_id' => $workerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'Pegawai Lembur',
            'identity_number' => 'EMP-OT',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
        ]);

        $this->actingAs($hrUser);

        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\CreateOvertimeOrder::class)
            ->fillForm([
                'employee_id' => $worker->id,
                'satuan_kerja' => 'Operasional',
                'command_date' => '2026-12-03',
                'overtime_date' => '2026-12-03',
                'start_time' => '18:00',
                'end_time' => '21:30',
                'work_description' => 'Backup dan maintenance server malam',
            ])
            ->assertFormSet([
                'planned_hours' => 3.5,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = OvertimeOrder::where('employee_id', $worker->id)->latest('id')->firstOrFail();
        $this->assertSame('18:00', $order->start_time);
        $this->assertSame('21:30', $order->end_time);
        $this->assertEquals(3.5, (float) $order->planned_hours);
        $this->assertGreaterThan(33000, (float) $order->hourly_tariff);
        $this->assertGreaterThan(0, (float) $order->multiplier);
        $this->assertGreaterThan(0, (float) $order->overtime_pay);

        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\ViewOvertimeOrder::class, ['record' => $order->id])
            ->assertSuccessful()
            ->assertSee('3.50 Jam (Estimasi)')
            ->assertSee('Rp 33.121');
    }

    public function test_updating_employee_salary_recalculates_unapproved_overtime_orders(): void
    {
        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $pos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $emp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'name' => 'Pegawai Gaji Telat',
            'identity_number' => 'EMP-LATE',
            'base_salary' => 0,
            'position_allowance' => 0,
        ]);

        $pendingOrder = OvertimeOrder::create([
            'employee_id' => $emp->id,
            'satuan_kerja' => 'Operasional',
            'command_date' => '2026-12-03',
            'overtime_date' => '2026-12-03',
            'start_time' => '18:00',
            'end_time' => '22:00',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 4,
            'hourly_tariff' => 0,
            'multiplier' => 7.5,
            'overtime_pay' => 0,
            'command_status' => 'approved',
            'report_status' => 'pending',
            'status' => 'report_pending',
            'work_description' => 'Maintenance',
        ]);

        $approvedOrder = OvertimeOrder::create([
            'employee_id' => $emp->id,
            'satuan_kerja' => 'Operasional',
            'command_date' => '2026-11-20',
            'overtime_date' => '2026-11-20',
            'start_time' => '18:00',
            'end_time' => '20:00',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 2,
            'hourly_tariff' => 10000,
            'multiplier' => 3.5,
            'overtime_pay' => 35000,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
            'work_description' => 'Sudah final',
        ]);

        // Update gaji pegawai -> hanya order yang belum approved ikut terhitung ulang
        $emp->update([
            'base_salary' => 5730000,
            'position_allowance' => 900000,
        ]);

        $pendingOrder->refresh();
        $approvedOrder->refresh();

        $this->assertGreaterThan(33000, (float) $pendingOrder->hourly_tariff);
        $this->assertGreaterThan(248000, (float) $pendingOrder->overtime_pay);
        $this->assertEquals(10000.0, (float) $approvedOrder->hourly_tariff);
        $this->assertEquals(35000.0, (float) $approvedOrder->overtime_pay);
    }

    public function test_overtime_recap_auto_syncs_on_approval_and_supports_manual_sync(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Management Enterprise System Infrastructure Information (MESI)', 'code' => 'MESI']);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $staffPos = Position::create(['name' => 'Network Operator', 'code' => 'NET-OP', 'level' => 4]);

        $hrUser = User::factory()->create(['name' => 'HR Sync']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'name' => 'HR Sync',
            'identity_number' => 'HR-SYNC',
        ]);

        $mgrUser = User::factory()->create([
            'name' => 'Manager Sync',
            'signature_type' => 'draw',
            'signature_data' => $this->dummyPng,
        ]);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'user_id' => $mgrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'name' => 'Manager Sync',
            'identity_number' => 'MGR-SYNC',
        ]);

        $workerUser = User::factory()->create([
            'name' => 'Heru Sync',
            'signature_type' => 'draw',
            'signature_data' => $this->dummyPng,
        ]);
        $workerUser->assignRole('Staff');
        $worker = Employee::create([
            'user_id' => $workerUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $staffPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Heru Sync',
            'identity_number' => 'EMP-SYNC',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
        ]);

        $service = app(\App\Services\Overtime\OvertimeWorkflowService::class);
        $order = OvertimeOrder::create([
            'employee_id' => $worker->id,
            'satuan_kerja' => 'MESI',
            'command_date' => '2026-04-10',
            'overtime_date' => '2026-04-10',
            'work_mode' => 'non_shift',
            'work_description' => 'Perbaikan jaringan April',
            'creator_user_id' => $hrUser->id,
            'creator_employee_id' => $hrEmp->id,
        ]);
        $service->approveCommand($order, $mgrEmp, 'OK');
        $service->submitReport($order->fresh(), $worker, [
            'start_time' => '18:00',
            'end_time' => '22:00',
            'actual_result' => 'Selesai',
            'report_date' => '2026-04-10',
        ]);

        // Approve Bagian B -> OvertimeRecap bulan April 2026 harus otomatis tersinkron
        $service->approveReport($order->fresh(), $mgrEmp, 'OK Final');

        $recap = \App\Models\OvertimeRecap::where('period_year', 2026)
            ->where('period_month', 4)
            ->firstOrFail();

        $this->assertGreaterThan(0, (float) $recap->grand_total);
        $this->assertSame(1, $recap->items()->count());

        // HR juga bisa klik tombol Sinkronkan Rekap Lembur pada ListOvertimeRecaps
        $this->actingAs($hrUser);
        Livewire::test(\App\Filament\Admin\Resources\OvertimeRecapResource\Pages\ListOvertimeRecaps::class)
            ->assertActionVisible('sync_monthly_recap')
            ->callAction('sync_monthly_recap', data: [
                'sync_all_months' => false,
                'month' => 4,
                'year' => 2026,
            ])
            ->assertNotified('Rekap Lembur Tersinkron');

        $this->get(route('overtime-recaps.print', $recap))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_overtime_recap_requires_hr_submission_before_manager_approval(): void
    {
        foreach (['Manager', 'HR', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }

        $org = \App\Models\Organization::first() ?? \App\Models\Organization::create(['code' => 'PKJ', 'name' => 'PT Perkasa']);
        $dept = \App\Models\Department::create(['organization_id' => $org->id, 'code' => 'OPS-RECAP', 'name' => 'Operasional Rekap']);
        $area = \App\Models\WorkArea::create(['code' => 'AREA-RECAP', 'name' => 'Area Rekap', 'department_id' => $dept->id]);
        $mgrPos = \App\Models\Position::create(['code' => 'MGR', 'name' => 'Manajer Area', 'level' => 1]);
        $hrPos = \App\Models\Position::create(['code' => 'HR-OP', 'name' => 'HR Operation', 'level' => 3]);
        $staffPos = \App\Models\Position::create(['code' => 'STAFF', 'name' => 'Staff', 'level' => 4]);

        $mgrUser = User::factory()->create(['name' => 'Manager Rekap', 'signature_type' => 'draw', 'signature_data' => $this->dummyPng]);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'user_id' => $mgrUser->id,
            'name' => 'Manager Rekap',
            'identity_number' => 'MGR-REC-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
        ]);
        $area->update(['coordinator_employee_id' => $mgrEmp->id]);

        $hrUser = User::factory()->create(['name' => 'HR Rekap']);
        $hrUser->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id,
            'user_id' => $hrUser->id,
            'name' => 'HR Rekap',
            'identity_number' => 'HR-REC-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $hrPos->id,
        ]);

        $workerUser = User::factory()->create(['name' => 'Pegawai Rekap']);
        $workerUser->assignRole('Staff');
        $worker = Employee::create([
            'organization_id' => $org->id,
            'user_id' => $workerUser->id,
            'name' => 'Pegawai Rekap',
            'identity_number' => 'STF-REC-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'base_salary' => 5730000,
            'overtime_work_mode' => 'non_shift',
        ]);

        $recap = \App\Models\OvertimeRecap::create([
            'recap_number' => \App\Models\OvertimeRecap::generateRecapNumber(5, 2026),
            'period_month' => 5,
            'period_year' => 2026,
            'title' => 'Rekapitulasi Biaya Lembur Mei 2026',
            'department_id' => $dept->id,
            'creator_id' => $hrUser->id,
            'status' => 'draft',
            'total_non_shift_amount' => 150000,
            'grand_total' => 150000,
        ]);
        $recap->items()->create([
            'employee_id' => $worker->id,
            'shift_hours' => 0,
            'shift_amount' => 0,
            'non_shift_hours' => 3,
            'non_shift_amount' => 150000,
            'total_amount' => 150000,
        ]);

        // Sebelum diajukan HR: Manager tidak melihat menu Keuangan Rekap Lembur & antrian Persetujuan Rekap Lembur masih kosong
        $this->actingAs($mgrUser);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeRecapResource::shouldRegisterNavigation());
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny());
        $this->assertSame(0, \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getEloquentQuery()->count());

        // Siapkan juga Division Head Perkasa (BDH) & Division Head PGN agar alur berjenjang 3 tahap teruji
        \App\Models\Role::firstOrCreate(['name' => 'Division Head']);
        $bdhPos = Position::create(['name' => 'Business Division Head', 'code' => 'BDH-PKJ', 'level' => 0]);
        $divPos = Position::create(['name' => 'Division Head', 'code' => 'DIV-PGN', 'level' => 0]);

        $bdhUser = User::factory()->create(['name' => 'BDH Perkasa', 'signature_type' => 'draw', 'signature_data' => 'data:image/png;base64,iVBORw0KGgo=']);
        $bdhUser->assignRole('Division Head');
        Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $bdhPos->id,
            'user_id' => $bdhUser->id,
            'name' => 'BDH Perkasa',
            'identity_number' => 'EMP-BDH-OTR',
        ]);

        $pgnOrg = Organization::create(['name' => 'PT PGN', 'code' => 'PGN']);
        $divUser = User::factory()->create(['name' => 'Div Head PGN', 'signature_type' => 'draw', 'signature_data' => 'data:image/png;base64,iVBORw0KGgo=']);
        $divUser->assignRole('Division Head');
        Employee::create([
            'organization_id' => $pgnOrg->id,
            'department_id' => $dept->id,
            'position_id' => $divPos->id,
            'user_id' => $divUser->id,
            'name' => 'Div Head PGN',
            'identity_number' => 'EMP-DIV-OTR',
        ]);

        // HR melihat menu Keuangan Rekap Lembur dan bisa mengajukan rekap
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($hrUser);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeRecapResource::shouldRegisterNavigation());
        Livewire::test(\App\Filament\Admin\Resources\OvertimeRecapResource\Pages\ListOvertimeRecaps::class)
            ->assertTableActionVisible('submit_recap', $recap)
            ->callTableAction('submit_recap', $recap)
            ->assertNotified('Rekap Diajukan');

        $recap->refresh();
        $this->assertSame('pending', $recap->status);

        $approval = \App\Models\ApprovalRequest::where('document_type', \App\Models\OvertimeRecap::class)
            ->where('document_id', $recap->id)
            ->firstOrFail();
        $this->assertSame('pending', $approval->status);

        // Tahap 1: Manager menyetujui -> status tetap pending menunggu Division Head Perkasa (tidak otomatis disetujui BDH)
        $this->actingAs($mgrUser);
        $this->assertSame('1', \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getNavigationBadge());
        $this->assertSame(1, \App\Filament\Admin\Resources\OvertimeRecapApprovalResource::getEloquentQuery()->count());

        Livewire::test(\App\Filament\Admin\Resources\OvertimeRecapResource\Pages\ViewOvertimeRecap::class, ['record' => $recap->id])
            ->assertActionVisible('approve_recap')
            ->callAction('approve_recap', data: ['notes' => 'Disetujui Manajer'])
            ->assertNotified('Rekap Disetujui & Ditandatangani');

        $this->assertSame('pending', $recap->fresh()->status);
        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertSame(
            \App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver::class,
            $approval->fresh()->currentStep()?->policyStep?->resolver_class
        );

        // Tahap 2: Division Head Perkasa (BDH) menyetujui -> status tetap pending menunggu Division Head PGN
        $this->actingAs($bdhUser);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeRecapApprovalResource::canViewAny());
        Livewire::test(\App\Filament\Admin\Resources\OvertimeRecapResource\Pages\ViewOvertimeRecap::class, ['record' => $recap->id])
            ->assertActionVisible('approve_recap')
            ->callAction('approve_recap', data: ['notes' => 'Disetujui Perkasa'])
            ->assertNotified('Rekap Disetujui & Ditandatangani');

        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertSame(
            \App\Services\Approval\Resolvers\DivisionHeadAuthorityResolver::class,
            $approval->fresh()->currentStep()?->policyStep?->resolver_class
        );

        // Tahap 3: Division Head PGN menyetujui -> disetujui sepenuhnya
        $this->actingAs($divUser);
        Livewire::test(\App\Filament\Admin\Resources\OvertimeRecapResource\Pages\ViewOvertimeRecap::class, ['record' => $recap->id])
            ->assertActionVisible('approve_recap')
            ->callAction('approve_recap', data: ['notes' => 'Disetujui PGN'])
            ->assertNotified('Rekap Disetujui & Ditandatangani');

        $this->assertSame('approved', $recap->fresh()->status);
        $this->assertSame('approved', $approval->fresh()->status);
    }

    public function test_hr_can_edit_overtime_order_before_manager_approval_and_cannot_after(): void
    {
        foreach (['HR', 'Manager', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }

        $org = \App\Models\Organization::first() ?? \App\Models\Organization::create(['code' => 'PKJ', 'name' => 'PT Perkasa']);
        $dept = \App\Models\Department::create(['organization_id' => $org->id, 'code' => 'OPS-EDIT', 'name' => 'Operasional Edit']);
        $area = \App\Models\WorkArea::create(['code' => 'AREA-EDIT', 'name' => 'Area Edit', 'department_id' => $dept->id]);
        $hrPos = \App\Models\Position::create(['code' => 'HR-OP', 'name' => 'HR Operation', 'level' => 3]);
        $mgrPos = \App\Models\Position::create(['code' => 'MGR', 'name' => 'Manajer Area', 'level' => 1]);
        $staffPos = \App\Models\Position::create(['code' => 'STAFF', 'name' => 'Staff', 'level' => 4]);

        $hr1 = User::factory()->create(['name' => 'HR Pembuat']);
        $hr1->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id,
            'user_id' => $hr1->id,
            'name' => 'HR Pembuat',
            'identity_number' => 'HR-ED-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $hrPos->id,
        ]);

        $hr2 = User::factory()->create(['name' => 'HR Editor']);
        $hr2->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id,
            'user_id' => $hr2->id,
            'name' => 'HR Editor',
            'identity_number' => 'HR-ED-02',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $hrPos->id,
        ]);

        $mgrUser = User::factory()->create(['name' => 'Manager Edit', 'signature_type' => 'draw', 'signature_data' => $this->dummyPng]);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'user_id' => $mgrUser->id,
            'name' => 'Manager Edit',
            'identity_number' => 'MGR-ED-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
        ]);
        $area->update(['coordinator_employee_id' => $mgrEmp->id]);

        $workerUser = User::factory()->create(['name' => 'Worker Edit']);
        $workerUser->assignRole('Staff');
        $worker = Employee::create([
            'organization_id' => $org->id,
            'user_id' => $workerUser->id,
            'name' => 'Worker Edit',
            'identity_number' => 'STF-ED-01',
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'base_salary' => 5730000,
            'position_allowance' => 900000,
            'overtime_work_mode' => 'shift',
        ]);

        $order = OvertimeOrder::create([
            'employee_id' => $worker->id,
            'creator_user_id' => $hr1->id,
            'satuan_kerja' => $dept->name,
            'location_city' => 'Jakarta',
            'overtime_date' => '2026-04-06',
            'command_date' => '2026-04-05',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'is_shift_day_off' => false,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'planned_hours' => 2.0,
            'work_description' => 'Backup awal',
            'command_status' => 'draft',
            'report_status' => 'not_submitted',
            'status' => 'draft',
        ]);

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($hr2);

        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order));
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order));

        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\EditOvertimeOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('back')
            ->fillForm([
                'day_type' => 'L',
                'start_time' => '08:00',
                'end_time' => '16:00',
                'work_description' => 'Backup Firman Cuti (Update)',
                'compliance_override_reason' => 'Menggantikan jadwal non-shift pada hari off shift',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame(8.0, (float) $order->planned_hours);
        $this->assertSame('L', $order->day_type);
        $this->assertSame(16.0, (float) $order->multiplier);
        $this->assertSame(529942.2, (float) $order->overtime_pay);

        // Setelah diajukan (command_pending), HR tidak lagi dapat mengubah maupun menghapus pengajuan
        app(\App\Services\Overtime\OvertimeWorkflowService::class)->submitCommand($order);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order->fresh()));
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order->fresh()));

        // Setelah Manajer menyetujui Bagian A, HR tetap tidak dapat mengubah pengajuan
        app(\App\Services\Overtime\OvertimeWorkflowService::class)->approveCommand($order->fresh(), $mgrEmp, 'OK');
        $this->actingAs($hr2);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order->fresh()));
    }

    public function test_manager_and_supervisor_cannot_access_dokumen_lembur_when_setting_is_hr_only(): void
    {
        foreach (['HR', 'Manager', 'Supervisor', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }

        $org = \App\Models\Organization::first() ?? \App\Models\Organization::create(['code' => 'PKJ', 'name' => 'PT Perkasa']);
        $dept = \App\Models\Department::create(['organization_id' => $org->id, 'code' => 'OPS-ACL', 'name' => 'Operasional ACL']);
        $area = \App\Models\WorkArea::create(['code' => 'AREA-ACL', 'name' => 'Area ACL', 'department_id' => $dept->id]);
        $hrPos = \App\Models\Position::create(['code' => 'HR-OP', 'name' => 'HR Operation', 'level' => 3]);
        $mgrPos = \App\Models\Position::create(['code' => 'MGR', 'name' => 'Manajer Area', 'level' => 1]);
        $spvPos = \App\Models\Position::create(['code' => 'SPV', 'name' => 'Supervisor', 'level' => 2]);
        $staffPos = \App\Models\Position::create(['code' => 'STAFF', 'name' => 'Staff', 'level' => 4]);

        \App\Models\OvertimeSetting::current()->update([
            'allowed_creator_roles' => ['HR'],
        ]);

        $hrUser = User::factory()->create(['name' => 'HR ACL']);
        $hrUser->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id, 'user_id' => $hrUser->id, 'name' => 'HR ACL',
            'identity_number' => 'HR-ACL-01', 'department_id' => $dept->id, 'work_area_id' => $area->id, 'position_id' => $hrPos->id,
        ]);

        $mgrUser = User::factory()->create(['name' => 'Mgr ACL']);
        $mgrUser->assignRole('Manager');
        Employee::create([
            'organization_id' => $org->id, 'user_id' => $mgrUser->id, 'name' => 'Mgr ACL',
            'identity_number' => 'MGR-ACL-01', 'department_id' => $dept->id, 'work_area_id' => $area->id, 'position_id' => $mgrPos->id,
        ]);

        $spvUser = User::factory()->create(['name' => 'Spv ACL']);
        $spvUser->assignRole('Supervisor');
        Employee::create([
            'organization_id' => $org->id, 'user_id' => $spvUser->id, 'name' => 'Spv ACL',
            'identity_number' => 'SPV-ACL-01', 'department_id' => $dept->id, 'work_area_id' => $area->id, 'position_id' => $spvPos->id,
        ]);

        $staffUser = User::factory()->create(['name' => 'Staff ACL']);
        $staffUser->assignRole('Staff');
        $staffEmp = Employee::create([
            'organization_id' => $org->id, 'user_id' => $staffUser->id, 'name' => 'Staff ACL',
            'identity_number' => 'STF-ACL-01', 'department_id' => $dept->id, 'work_area_id' => $area->id, 'position_id' => $staffPos->id,
        ]);

        $order = OvertimeOrder::create([
            'employee_id' => $staffEmp->id,
            'creator_user_id' => $hrUser->id,
            'satuan_kerja' => $dept->name,
            'overtime_date' => '2026-04-06',
            'command_date' => '2026-04-05',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'planned_hours' => 2.0,
            'work_description' => 'Test ACL',
            'command_status' => 'pending',
            'report_status' => 'not_submitted',
            'status' => 'command_pending',
        ]);

        // HR tetap dapat mengakses menu Dokumen -> Lembur
        $this->actingAs($hrUser);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::shouldRegisterNavigation());
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canCreate());

        // Manager & Supervisor tidak boleh mengakses menu Dokumen -> Lembur saat wewenang hanya HR
        $this->actingAs($mgrUser);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::shouldRegisterNavigation());
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canViewAny());
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canCreate());
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canView($order)); // Tetap bisa review dari Persetujuan Lembur

        $this->actingAs($spvUser);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::shouldRegisterNavigation());
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canViewAny());
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canCreate());

        // Staff tetap bisa melihat SPKL miliknya untuk laporan Bagian B
        $this->actingAs($staffUser);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::shouldRegisterNavigation());
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canViewAny());
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canCreate());
    }

    public function test_overtime_order_saves_as_draft_first_and_submits_via_ajukan_button(): void
    {
        foreach (['HR', 'Manager', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Illuminate\Support\Facades\Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $area = \App\Models\WorkArea::create(['department_id' => $dept->id, 'name' => 'Area Jakarta', 'code' => 'JKT']);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);

        $hrUser = User::factory()->create(['name' => 'HR Lembur', 'email' => 'hr.ot@motiva.test']);
        $hrUser->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'user_id' => $hrUser->id,
            'name' => 'HR Lembur',
            'identity_number' => 'EMP-HR-OT',
        ]);

        $mgrUser = User::factory()->create(['name' => 'Manajer Lembur', 'email' => 'mgr.ot@motiva.test']);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
            'user_id' => $mgrUser->id,
            'name' => 'Manajer Lembur',
            'identity_number' => 'EMP-MGR-OT',
        ]);

        $worker = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Pekerja Lembur',
            'identity_number' => 'EMP-WRK-OT',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
        ]);

        $this->actingAs($hrUser);

        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\CreateOvertimeOrder::class)
            ->fillForm([
                'employee_id' => $worker->id,
                'satuan_kerja' => 'Operasional',
                'command_date' => '2026-12-03',
                'overtime_date' => '2026-12-03',
                'start_time' => '18:00',
                'end_time' => '21:00',
                'work_description' => 'Backup server',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = OvertimeOrder::where('employee_id', $worker->id)->latest('id')->firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertSame('draft', $order->command_status);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order));
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order));
        \Illuminate\Support\Facades\Notification::assertNothingSent();

        // Klik tombol Ajukan dari tabel -> status menjadi command_pending & email terkirim ke Manajer
        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\ListOvertimeOrders::class)
            ->assertTableActionVisible('submit_command', $order)
            ->assertTableActionVisible('edit', $order)
            ->assertTableActionVisible('delete', $order)
            ->callTableAction('submit_command', $order)
            ->assertNotified('Perintah Lembur Diajukan');

        $order->refresh();
        $this->assertSame('command_pending', $order->status);
        $this->assertSame('pending', $order->command_status);
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order));
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order));
        Livewire::test(\App\Filament\Admin\Resources\OvertimeOrderResource\Pages\ListOvertimeOrders::class)
            ->assertTableActionHidden('edit', $order)
            ->assertTableActionHidden('delete', $order);
        \Illuminate\Support\Facades\Notification::assertSentTo($mgrUser, \App\Notifications\ApprovalStatusNotification::class);

        // Setelah disetujui Manajer: tidak bisa edit maupun hapus
        app(\App\Services\Overtime\OvertimeWorkflowService::class)->approveCommand($order, $mgrEmp, 'OK');
        $order->refresh();
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order));
        $this->assertFalse(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order));

        // Jika ditolak Manajer: bisa edit dan hapus kembali
        $order->update(['command_status' => 'rejected', 'status' => 'rejected']);
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canEdit($order));
        $this->assertTrue(\App\Filament\Admin\Resources\OvertimeOrderResource::canDelete($order));
    }

    public function test_manager_can_bulk_approve_overtime_orders_with_setujui_semua(): void
    {
        foreach (['HR', 'Manager', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Illuminate\Support\Facades\Notification::fake();

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $area = \App\Models\WorkArea::create(['department_id' => $dept->id, 'name' => 'Area Jakarta', 'code' => 'JKT']);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);

        $mgrUser = User::factory()->create([
            'name' => 'Manajer Bulk',
            'email' => 'mgr.bulk@motiva.test',
            'signature_type' => 'draw',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
        ]);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $mgrPos->id,
            'user_id' => $mgrUser->id,
            'name' => 'Manajer Bulk',
            'identity_number' => 'EMP-MGR-BLK',
        ]);

        $worker = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $staffPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Pekerja Bulk',
            'identity_number' => 'EMP-WRK-BLK',
            'base_salary' => 5730000,
            'position_allowance' => 900000,
        ]);

        $workflow = app(\App\Services\Overtime\OvertimeWorkflowService::class);
        $reqs = [];
        foreach (['2026-12-04', '2026-12-05'] as $date) {
            $order = OvertimeOrder::create([
                'employee_id' => $worker->id,
                'satuan_kerja' => 'Operasional',
                'command_date' => $date,
                'overtime_date' => $date,
                'start_time' => '18:00',
                'end_time' => '20:00',
                'planned_hours' => 2,
                'work_description' => 'Lembur bulk',
                'command_status' => 'draft',
                'report_status' => 'not_submitted',
                'status' => 'draft',
            ]);
            $reqs[] = $workflow->submitCommand($order);
        }

        $this->actingAs($mgrUser);

        Livewire::test(\App\Filament\Admin\Resources\OvertimeApprovalResource\Pages\ListOvertimeApprovals::class)
            ->assertTableBulkActionVisible('bulk_approve')
            ->callTableBulkAction('bulk_approve', $reqs, ['notes' => 'Disetujui massal'])
            ->assertNotified('2 Pengajuan Lembur Disetujui');

        foreach ($reqs as $req) {
            $this->assertSame('approved', $req->fresh()->status);
            $this->assertSame('approved', $req->document->fresh()->command_status);
        }
    }
}
