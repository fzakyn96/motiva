<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Widgets\DashboardWelcomeBannerWidget;
use App\Filament\Admin\Widgets\ExecutiveCostSummaryWidget;
use App\Filament\Admin\Widgets\ExecutiveOverviewWidget;
use App\Filament\Admin\Widgets\ExecutivePendingApprovalsWidget;
use App\Filament\Admin\Widgets\ExecutivePipelineChartWidget;
use App\Filament\Admin\Widgets\ExecutiveRecentTripsWidget;
use App\Filament\Admin\Widgets\StaffOverviewWidget;
use App\Filament\Admin\Widgets\StaffRecentTripsWidget;
use App\Models\BusinessTrip;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Memo;
use App\Models\OfficialTravelRecap;
use App\Models\Organization;
use App\Models\Position;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\TransportAccommodationRecap;
use App\Models\TransportAccommodationRecapItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;
    protected Department $dept;
    protected Position $managerPos;
    protected Position $supervisorPos;
    protected Position $staffPos;
    protected User $managerUser;
    protected Employee $manager;
    protected User $supervisorUser;
    protected Employee $supervisor;
    protected User $staffUser;
    protected Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->org = Organization::create(['name' => 'PT Permata Karya Jasa', 'code' => 'PKJ']);
        $this->dept = Department::create(['organization_id' => $this->org->id, 'name' => 'MESI', 'code' => 'MESI']);
        $this->managerPos = Position::create(['name' => 'Manager MESI', 'code' => 'MGR', 'level' => 1]);
        $this->supervisorPos = Position::create(['name' => 'Supervisor MESI', 'code' => 'SPV', 'level' => 2]);
        $this->staffPos = Position::create(['name' => 'Staff Lapangan', 'code' => 'STF', 'level' => 3]);

        // Manager
        $this->managerUser = User::factory()->create(['name' => 'Bapak Manager']);
        $this->managerUser->assignRole('Manager');
        $this->manager = Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->managerPos->id,
            'user_id' => $this->managerUser->id,
            'name' => 'Bapak Manager',
            'identity_number' => 'MGR-001',
        ]);

        // Supervisor
        $this->supervisorUser = User::factory()->create(['name' => 'Bapak Supervisor']);
        $this->supervisorUser->assignRole('Supervisor');
        $this->supervisor = Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->supervisorPos->id,
            'user_id' => $this->supervisorUser->id,
            'manager_id' => $this->manager->id,
            'name' => 'Bapak Supervisor',
            'identity_number' => 'SPV-001',
        ]);

        // Staff
        $this->staffUser = User::factory()->create(['name' => 'Rian Traveler']);
        $this->staffUser->assignRole('Staff');
        $this->staff = Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->staffPos->id,
            'user_id' => $this->staffUser->id,
            'manager_id' => $this->supervisor->id,
            'name' => 'Rian Traveler',
            'identity_number' => 'STF-001',
        ]);
    }

    public function test_manager_can_render_executive_dashboard_and_widgets(): void
    {
        $this->actingAs($this->managerUser);

        Livewire::test(Dashboard::class)
            ->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Persetujuan Biaya SPPD');

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Antrian Persetujuan')
            ->assertSee('Perjalanan Dinas (SPPD)')
            ->assertSee('Realisasi Biaya SPPD')
            ->assertSee('Rekap Tiket & Akomodasi')
            ->assertSee('Rekap Perjalanan Dinas');

        Livewire::test(ExecutivePendingApprovalsWidget::class)
            ->assertSuccessful();

        Livewire::test(ExecutiveCostSummaryWidget::class)
            ->assertSuccessful();

        Livewire::test(ExecutivePipelineChartWidget::class)
            ->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Bapak Manager');

        Livewire::test(ExecutiveRecentTripsWidget::class)
            ->assertSuccessful();
    }

    public function test_staff_can_render_personal_dashboard_and_widgets(): void
    {
        $this->staffUser->update([
            'signature_type' => 'draw',
            'signature_data' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            'signature_updated_at' => now(),
        ]);

        $this->actingAs($this->staffUser);

        Livewire::test(Dashboard::class)
            ->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Rian Traveler');

        Livewire::test(StaffOverviewWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Memo Penugasan Saya')
            ->assertSee('SPPD Saya')
            ->assertSee('Biaya SPPD Saya')
            ->assertSee('Kerja Lembur (SPKL)')
            ->assertDontSee('Klaim Reimbursement Saya')
            ->assertSee('Tanda Tangan Digital')
            ->assertSee('Metode: Gambar Langsung');

        Livewire::test(StaffRecentTripsWidget::class)
            ->assertSuccessful();

        // Ensure period filter is available for Staff on Dashboard and works on StaffOverviewWidget
        Livewire::test(Dashboard::class)
            ->assertSuccessful()
            ->assertSee('Periode');

        Livewire::test(StaffOverviewWidget::class, [
            'filters' => ['period_scope' => 'year', 'period_year' => 2020],
        ])
            ->assertSuccessful();
    }

    public function test_supervisor_can_render_executive_dashboard_and_widgets(): void
    {
        $this->actingAs($this->supervisorUser);

        Livewire::test(Dashboard::class)
            ->assertSuccessful();

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful();

        Livewire::test(ExecutivePendingApprovalsWidget::class)
            ->assertSuccessful();
    }

    public function test_hr_can_render_executive_dashboard_and_widgets(): void
    {
        $hrUser = User::factory()->create(['name' => 'Ibu HRD']);
        $hrUser->assignRole('HR');

        $this->actingAs($hrUser);

        Livewire::test(Dashboard::class)
            ->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Ibu HRD')
            ->assertSee('Hitung Biaya SPPD');

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful();

        Livewire::test(ExecutivePipelineChartWidget::class)
            ->assertSuccessful();

        Livewire::test(ExecutiveRecentTripsWidget::class)
            ->assertSuccessful();
    }

    public function test_executive_dashboard_reflects_full_pipeline_metrics(): void
    {
        $this->actingAs($this->managerUser);

        // 1. Memo Pending
        $memo = Memo::create([
            'creator_employee_id' => $this->staff->id,
            'department_id' => $this->dept->id,
            'title' => 'Memo Proyek Cilegon',
            'content' => 'Rincian penugasan dinas proyek di Cilegon.',
            'date' => '2026-11-01',
            'status' => 'pending',
            'total_travelers' => 2,
        ]);

        // 2. Business Trip & SPPD Approved with Cost
        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Site Commissioning Cilegon',
            'destination' => 'Cilegon',
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-05',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $this->staff->id,
            'sppd_number' => '001/SPPD/MESI/11/2026',
            'status' => 'approved',
            'total_days' => 4,
        ]);

        SppdCost::create([
            'sppd_id' => $sppd->id,
            'base_type' => 'office_base_stay',
            'official_days' => 4,
            'subtotal_transport' => 500000,
            'subtotal_per_diem' => 1500000,
            'subtotal_other' => 200000,
            'total_cost' => 2200000,
        ]);

        // 3. Rekap Tiket & Akomodasi Pending Approval
        $recap = TransportAccommodationRecap::create([
            'department_id' => $this->dept->id,
            'business_trip_id' => $trip->id,
            'business_trip_ids' => [$trip->id],
            'work_name' => 'Rekap Tiket Cilegon',
            'period_label' => 'November 2026',
            'period_month' => '2026-11',
            'grouping_mode' => 'combined',
            'creator_id' => $this->managerUser->id,
        ]);
        TransportAccommodationRecapItem::create([
            'transport_accommodation_recap_id' => $recap->id,
            'sppd_id' => $sppd->id,
            'sppd_ids' => [$sppd->id],
            'item_category' => 'transport',
            'description' => 'Tiket Cilegon',
            'amount' => 1500000,
            'service_fee' => 150000,
            'total_amount' => 1650000,
        ]);
        $recap->recalculateTotals();
        $recap->ensureApprovalRequestExists($this->staff);

        // Verifikasi Overview Widget
        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Rp 2.200.000') // Biaya SPPD
            ->assertSee('Rp 1.732.500'); // Grand Total Rekap (1.650.000 + 5% manfee 82.500)

        // Verifikasi Pending Approvals Table Widget
        Livewire::test(ExecutivePendingApprovalsWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Nilai Biaya / Klaim')
            ->assertSee('Memo Proyek Cilegon')
            ->assertSee('Rekap Tiket Cilegon')
            ->assertSee('Rian Traveler');

        // Verifikasi Recent Trips Table Widget
        Livewire::test(ExecutiveRecentTripsWidget::class)
            ->assertSuccessful()
            ->assertSee('001/SPPD/MESI/11/2026')
            ->assertSee('Cilegon')
            ->assertSee('Rp 2.200.000');
    }

    public function test_division_head_can_render_executive_dashboard_and_widgets(): void
    {
        $divUser = User::factory()->create(['name' => 'Herry Division Head']);
        $divUser->assignRole('Division Head');
        Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->managerPos->id,
            'user_id' => $divUser->id,
            'name' => 'Herry Division Head',
            'identity_number' => 'DIV-999',
        ]);

        $this->actingAs($divUser);

        Livewire::test(Dashboard::class)
            ->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Herry Division Head')
            ->assertSee('Persetujuan Rekap Tiket')
            ->assertSee('Persetujuan Rekap Dinas');

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Antrian Persetujuan')
            ->assertSee('Rekap Tiket & Akomodasi')
            ->assertSee('Rekap Perjalanan Dinas')
            ->assertDontSee(\App\Filament\Admin\Resources\SppdApprovalResource::getUrl('index'))
            ->assertDontSee(\App\Filament\Admin\Resources\SppdCostApprovalResource::getUrl('index'));

        Livewire::test(ExecutiveCostSummaryWidget::class)->assertSuccessful();
        Livewire::test(ExecutivePipelineChartWidget::class)->assertSuccessful();
        Livewire::test(ExecutivePendingApprovalsWidget::class)->assertSuccessful();
        Livewire::test(ExecutiveRecentTripsWidget::class)->assertSuccessful();
    }

    public function test_superadmin_has_exclusive_full_access_and_complete_dashboard(): void
    {
        $superUser = User::factory()->create(['name' => 'Superuser Motiva']);
        $superUser->assignRole('Superadmin');

        $this->actingAs($superUser);

        $this->assertTrue(\App\Filament\Admin\Resources\MemoResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdCostResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdRateStandardResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\TransportAccommodationRecapResource::shouldRegisterNavigation());
        $this->assertTrue(\App\Filament\Admin\Resources\OfficialTravelRecapResource::shouldRegisterNavigation());
        $this->assertTrue(\App\Filament\Admin\Resources\MemoApprovalResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdApprovalResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdCostApprovalResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\TransportAccommodationApprovalResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\OfficialTravelApprovalResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Clusters\DataPegawai::canAccess());
        $this->assertTrue(\App\Filament\Admin\Clusters\HakAkses::canAccess());
        $this->assertTrue(\App\Filament\Admin\Pages\SppdSettingsPage::canAccess());
        $this->assertTrue(\App\Filament\Admin\Pages\ReimbursementSettingsPage::canAccess());
        $this->assertTrue(\App\Filament\Admin\Pages\SignatureSettingsPage::canAccess());

        Livewire::test(Dashboard::class)->assertSuccessful();

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Buat Memo Dinas')
            ->assertSee('Hitung Biaya SPPD')
            ->assertSee('Rekap Tiket & Akomodasi')
            ->assertSee('Rekap Perjalanan Dinas')
            ->assertSee('Persetujuan Memo')
            ->assertSee('Persetujuan SPPD')
            ->assertSee('Persetujuan Biaya SPPD')
            ->assertSee('Persetujuan Rekap Tiket')
            ->assertSee('Persetujuan Rekap Dinas')
            ->assertDontSee('Pengaturan & Panduan')
            ->assertDontSee('Alur Sistem (Flowchart)')
            ->assertDontSee(\App\Filament\Admin\Pages\SppdSettingsPage::getUrl())
            ->assertDontSee(\App\Filament\Admin\Pages\OvertimeSettingsPage::getUrl());

        Livewire::test(ExecutiveOverviewWidget::class)->assertSuccessful();
        Livewire::test(ExecutiveCostSummaryWidget::class)->assertSuccessful();
        Livewire::test(ExecutivePipelineChartWidget::class)->assertSuccessful();
        Livewire::test(ExecutivePendingApprovalsWidget::class)->assertSuccessful();
        Livewire::test(ExecutiveRecentTripsWidget::class)->assertSuccessful();
        Livewire::test(\App\Filament\Admin\Widgets\WorkAreaSummaryWidget::class)->assertSuccessful();
        Livewire::test(\App\Filament\Admin\Widgets\ExecutiveRecentOvertimesWidget::class)->assertSuccessful();
    }

    public function test_work_area_summary_widget_supports_division_head_all_areas_and_area_manager_scope(): void
    {
        $area2 = \App\Models\WorkArea::create([
            'department_id' => $this->dept->id,
            'code' => 'REG1',
            'name' => 'Regional 1',
        ]);

        // Division Head sees all areas table
        $bdhPos = Position::create(['name' => 'Business Division Head', 'code' => 'BDH']);
        $bdhUser = User::factory()->create(['name' => 'Pak Div Head']);
        $bdhUser->assignRole('Division Head');
        Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $bdhPos->id,
            'user_id' => $bdhUser->id,
            'name' => 'Pak Div Head',
            'identity_number' => 'BDH-DASH',
        ]);

        $this->actingAs($bdhUser);
        Livewire::test(\App\Filament\Admin\Widgets\WorkAreaSummaryWidget::class)
            ->assertSuccessful()
            ->assertSee('Semua Area Kerja')
            ->assertSee('Regional 1');

        // Area Manager sees employee monitoring table for their work area
        $this->manager->update(['work_area_id' => $area2->id]);
        $this->actingAs($this->managerUser->fresh());
        Livewire::test(\App\Filament\Admin\Widgets\WorkAreaSummaryWidget::class)
            ->assertSuccessful()
            ->assertSee('Rekapitulasi Perjalanan Dinas')
            ->assertSee('Rekapitulasi Lembur (SPKL)')
            ->assertSee('Realisasi Biaya SPPD')
            ->assertSee('Rekap Perjalanan Dinas')
            ->assertSee('Rekap Tiket & Akomodasi')
            ->assertSee('Area Regional 1');
    }

    public function test_manager_dashboard_does_not_show_recap_as_pending_after_manager_approves(): void
    {
        $recap = OfficialTravelRecap::create([
            'department_id' => $this->dept->id,
            'period_month' => 'November',
            'period_label' => 'November 2026',
            'work_name' => 'Rekap Dinas Nov',
            'total_work_cost' => 1000000,
            'manfee_percent' => 6,
            'manfee_amount' => 60000,
            'grand_total' => 1060000,
            'creator_id' => $this->staffUser->id,
        ]);

        $policy = \App\Models\ApprovalPolicy::create([
            'name' => 'Travel Recap Multi-Step Policy',
            'model_type' => OfficialTravelRecap::class,
        ]);
        $step1 = \App\Models\ApprovalPolicyStep::create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'resolver_class' => \App\Services\Approval\Resolvers\ManagerAuthorityResolver::class,
        ]);
        $step2 = \App\Models\ApprovalPolicyStep::create([
            'approval_policy_id' => $policy->id,
            'step_order' => 2,
            'resolver_class' => \App\Services\Approval\Resolvers\BusinessDivisionHeadAuthorityResolver::class,
        ]);

        $req = \App\Models\ApprovalRequest::create([
            'approval_policy_id' => $policy->id,
            'document_type' => OfficialTravelRecap::class,
            'document_id' => $recap->id,
            'requester_employee_id' => $this->staff->id,
            'status' => 'pending',
        ]);
        \App\Models\ApprovalStep::create([
            'approval_request_id' => $req->id,
            'approval_policy_step_id' => $step1->id,
            'status' => 'approved',
            'approver_employee_id' => $this->manager->id,
        ]);
        \App\Models\ApprovalStep::create([
            'approval_request_id' => $req->id,
            'approval_policy_step_id' => $step2->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->managerUser);

        Livewire::test(DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertDontSee('motiva-wb-tile has-pending');

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertDontSee('1 Pending')
            ->assertDontSee('1 Rekap');

        Livewire::test(ExecutivePendingApprovalsWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Rekap Dinas Nov');
    }

    public function test_executive_overview_sparklines_follow_dashboard_period_filter(): void
    {
        $this->actingAs($this->managerUser);

        $componentAll = Livewire::test(ExecutiveOverviewWidget::class, ['filters' => ['period_scope' => 'all']]);
        $cardsAll = $componentAll->instance()->getCards();
        $this->assertCount(6, $cardsAll[0]['spark']['points']);

        $componentYear = Livewire::test(ExecutiveOverviewWidget::class, [
            'filters' => ['period_scope' => 'year', 'period_year' => 2026],
        ]);
        $cardsYear = $componentYear->instance()->getCards();
        $this->assertCount(12, $cardsYear[1]['spark']['points']);

        $componentMonth = Livewire::test(ExecutiveOverviewWidget::class, [
            'filters' => ['period_scope' => 'month', 'period_month' => 11, 'period_year' => 2026],
        ]);
        $cardsMonth = $componentMonth->instance()->getCards();
        $this->assertCount(6, $cardsMonth[1]['spark']['points']);
    }

    public function test_executive_cost_summary_chart_shows_sppd_cost_and_recaps_and_respects_period_filter(): void
    {
        $this->actingAs($this->managerUser);

        $dashboard = new Dashboard();
        $widgets = $dashboard->getWidgets();
        $this->assertContains(ExecutiveCostSummaryWidget::class, $widgets);
        $this->assertContains(\App\Filament\Admin\Widgets\ExecutiveTravelRecapChartWidget::class, $widgets);
        $this->assertContains(\App\Filament\Admin\Widgets\ExecutiveTransportRecapChartWidget::class, $widgets);
        $this->assertNotContains(ExecutivePipelineChartWidget::class, $widgets);

        $cases = [
            [ExecutiveCostSummaryWidget::class, 'Realisasi Biaya SPPD (Rp)'],
            [\App\Filament\Admin\Widgets\ExecutiveTravelRecapChartWidget::class, 'Rekap Perjalanan Dinas (Rp)'],
            [\App\Filament\Admin\Widgets\ExecutiveTransportRecapChartWidget::class, 'Rekap Tiket & Akomodasi (Rp)'],
        ];

        foreach ($cases as [$widgetClass, $expectedLabel]) {
            $chartMonth = Livewire::test($widgetClass, [
                'filters' => ['period_scope' => 'month', 'period_month' => 11, 'period_year' => 2026],
            ])->assertSuccessful();

            $reflection = new \ReflectionMethod($widgetClass, 'getData');
            $reflection->setAccessible(true);
            $dataMonth = $reflection->invoke($chartMonth->instance());

            $this->assertCount(1, $dataMonth['datasets']);
            $this->assertSame($expectedLabel, $dataMonth['datasets'][0]['label']);
            $this->assertCount(5, $dataMonth['labels']);

            $chartYear = Livewire::test($widgetClass, [
                'filters' => ['period_scope' => 'year', 'period_year' => 2026],
            ])->assertSuccessful();
            $dataYear = $reflection->invoke($chartYear->instance());
            $this->assertCount(12, $dataYear['labels']);
        }
    }

    public function test_executive_overview_recap_cards_filter_by_work_area(): void
    {
        $area1 = \App\Models\WorkArea::create(['department_id' => $this->dept->id, 'code' => 'JKT', 'name' => 'Jakarta']);
        $area2 = \App\Models\WorkArea::create(['department_id' => $this->dept->id, 'code' => 'BJN', 'name' => 'Bojonegoro']);

        $hrPos = Position::create(['name' => 'HR', 'code' => 'HR-AREA']);
        $hr1User = User::factory()->create(['name' => 'HR Jakarta']);
        $hr1User->assignRole('HR');
        Employee::create([
            'user_id' => $hr1User->id,
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'work_area_id' => $area1->id,
            'position_id' => $hrPos->id,
            'name' => 'HR Jakarta',
            'identity_number' => 'HR-JKT',
        ]);

        $hr2User = User::factory()->create(['name' => 'HR Bojonegoro']);
        $hr2User->assignRole('HR');
        Employee::create([
            'user_id' => $hr2User->id,
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'work_area_id' => $area2->id,
            'position_id' => $hrPos->id,
            'name' => 'HR Bojonegoro',
            'identity_number' => 'HR-BJN',
        ]);

        TransportAccommodationRecap::create([
            'department_id' => $this->dept->id,
            'creator_id' => $hr1User->id,
            'period_month' => 'Desember 2026',
            'subtotal_amount' => 1000000,
            'total_cost' => 1000000,
            'manfee_percent' => 5,
            'manfee_amount' => 50000,
            'grand_total' => 1050000,
        ]);
        TransportAccommodationRecap::create([
            'department_id' => $this->dept->id,
            'creator_id' => $hr2User->id,
            'period_month' => 'Desember 2026',
            'subtotal_amount' => 2000000,
            'total_cost' => 2000000,
            'manfee_percent' => 5,
            'manfee_amount' => 100000,
            'grand_total' => 2100000,
        ]);

        OfficialTravelRecap::create([
            'department_id' => $this->dept->id,
            'creator_id' => $hr1User->id,
            'period_month' => 'Desember',
            'period_label' => 'Desember 2026',
            'work_name' => 'Rekap JKT',
            'total_work_cost' => 3000000,
            'manfee_percent' => 5,
            'manfee_amount' => 150000,
            'grand_total' => 3150000,
        ]);
        OfficialTravelRecap::create([
            'department_id' => $this->dept->id,
            'creator_id' => $hr2User->id,
            'period_month' => 'Desember',
            'period_label' => 'Desember 2026',
            'work_name' => 'Rekap BJN',
            'total_work_cost' => 4000000,
            'manfee_percent' => 5,
            'manfee_amount' => 200000,
            'grand_total' => 4200000,
        ]);

        // Manager di Area Jakarta hanya melihat rekap Area Jakarta (bukan gabungan dengan Bojonegoro)
        $this->manager->update(['work_area_id' => $area1->id]);
        $this->actingAs($this->managerUser->fresh());

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSee('Rp 1.050.000')
            ->assertSee('Rp 3.150.000')
            ->assertDontSee('Rp 3.150.000' === 'Rp 7.350.000' ? '' : 'Rp 7.350.000');

        // Division Head memfilter ke Area Bojonegoro -> hanya melihat rekap Area Bojonegoro
        $divUser = User::factory()->create(['name' => 'Div Head Filter']);
        $divUser->assignRole('Division Head');
        $this->actingAs($divUser);
        Livewire::test(ExecutiveOverviewWidget::class, [
            'filters' => ['work_area_id' => $area2->id],
        ])
            ->assertSee('Rp 2.100.000')
            ->assertSee('Rp 4.200.000')
            ->assertDontSee('Rp 1.050.000');
    }

    public function test_staff_overview_displays_klaim_lembur_saya_card_filtered_by_period(): void
    {
        \App\Models\OvertimeOrder::create([
            'employee_id' => $this->staff->id,
            'satuan_kerja' => 'Operasional',
            'command_date' => '2026-11-10',
            'overtime_date' => '2026-11-10',
            'start_time' => '18:00',
            'end_time' => '20:00',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 2,
            'hourly_tariff' => 25000,
            'multiplier' => 3.5,
            'overtime_pay' => 87500,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
            'work_description' => 'Lembur November',
        ]);

        \App\Models\OvertimeOrder::create([
            'employee_id' => $this->staff->id,
            'satuan_kerja' => 'Operasional',
            'command_date' => '2026-12-03',
            'overtime_date' => '2026-12-03',
            'start_time' => '18:00',
            'end_time' => '22:00',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 4,
            'hourly_tariff' => 25000,
            'multiplier' => 7.5,
            'overtime_pay' => 187500,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
            'work_description' => 'Lembur Desember',
        ]);

        $this->actingAs($this->staffUser);

        // Semua periode: 87.500 + 187.500 = Rp 275.000
        Livewire::test(StaffOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Klaim Lembur Saya')
            ->assertSee('Rp 275.000')
            ->assertSee('2 SPKL disetujui');

        // Filter Bulan Desember 2026: hanya Rp 187.500
        Livewire::test(StaffOverviewWidget::class, [
            'filters' => ['period_scope' => 'month', 'period_month' => 12, 'period_year' => 2026],
        ])
            ->assertSuccessful()
            ->assertSee('Klaim Lembur Saya')
            ->assertSee('Rp 187.500')
            ->assertSee('1 SPKL disetujui')
            ->assertDontSee('Rp 275.000');
    }

    public function test_executive_overview_shows_overtime_claim_card_for_superadmin_division_head_manager_supervisor_with_work_area_scope(): void
    {
        foreach (['Superadmin', 'Division Head', 'Manager', 'Supervisor', 'Staff'] as $roleName) {
            \App\Models\Role::firstOrCreate(['name' => $roleName]);
        }

        $areaA = \App\Models\WorkArea::create(['code' => 'AREA-A', 'name' => 'Area A', 'department_id' => $this->dept->id]);
        $areaB = \App\Models\WorkArea::create(['code' => 'AREA-B', 'name' => 'Area B', 'department_id' => $this->dept->id]);

        $empA = Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->staffPos->id,
            'work_area_id' => $areaA->id,
            'name' => 'Staff Area A',
            'identity_number' => 'STF-AREA-A',
        ]);
        $empB = Employee::create([
            'organization_id' => $this->org->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->staffPos->id,
            'work_area_id' => $areaB->id,
            'name' => 'Staff Area B',
            'identity_number' => 'STF-AREA-B',
        ]);

        \App\Models\OvertimeOrder::create([
            'employee_id' => $empA->id,
            'satuan_kerja' => $this->dept->name,
            'overtime_date' => '2026-11-10',
            'command_date' => '2026-11-09',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 2,
            'hourly_tariff' => 50000,
            'multiplier' => 3.5,
            'overtime_pay' => 175000,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
            'work_description' => 'Lembur Area A',
        ]);
        \App\Models\OvertimeOrder::create([
            'employee_id' => $empB->id,
            'satuan_kerja' => $this->dept->name,
            'overtime_date' => '2026-11-12',
            'command_date' => '2026-11-11',
            'overtime_type' => 'Biasa',
            'work_mode' => 'non_shift',
            'day_type' => 'N',
            'actual_hours' => 4,
            'hourly_tariff' => 50000,
            'multiplier' => 7.5,
            'overtime_pay' => 375000,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
            'work_description' => 'Lembur Area B',
        ]);

        // 1. Superadmin: semua area = Rp 550.000, filter Area A = Rp 175.000
        $superadmin = User::factory()->create(['name' => 'Superadmin Test']);
        $superadmin->assignRole('Superadmin');
        $this->actingAs($superadmin);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Klaim Lembur (SPKL)')
            ->assertSee('Rp 550.000');

        Livewire::test(ExecutiveOverviewWidget::class, ['filters' => ['work_area_id' => $areaA->id]])
            ->assertSuccessful()
            ->assertSee('Klaim Lembur (SPKL)')
            ->assertSee('Rp 175.000')
            ->assertDontSee('Rp 550.000');

        // 2. Division Head: tidak menampilkan Klaim Lembur (SPKL), digantikan oleh Rekap Biaya Lembur & akses cepat Persetujuan Rekap Lembur
        $divHead = User::factory()->create(['name' => 'DivHead Test']);
        $divHead->assignRole('Division Head');
        $this->actingAs($divHead);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Klaim Lembur (SPKL)')
            ->assertSee('Rekap Biaya Lembur');

        Livewire::test(\App\Filament\Admin\Widgets\DashboardWelcomeBannerWidget::class)
            ->assertSuccessful()
            ->assertSee('Persetujuan Rekap Lembur');

        // 3. Manager Area A: otomatis terkunci ke Area A = Rp 175.000
        $mgrPos = Position::create(['code' => 'MGR-OT', 'name' => 'Manager', 'level' => 1]);
        $mgrUser = User::factory()->create(['name' => 'Manager Area A']);
        $mgrUser->assignRole('Manager');
        Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $mgrUser->id,
            'department_id' => $this->dept->id,
            'position_id' => $mgrPos->id,
            'work_area_id' => $areaA->id,
            'name' => 'Manager Area A',
            'identity_number' => 'MGR-AREA-A',
        ]);
        $this->actingAs($mgrUser);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Klaim Lembur (SPKL)')
            ->assertSee('Rekap Biaya Lembur');

        // 4. Supervisor Area B: otomatis terkunci ke Area B = Rp 375.000
        $spvPos = Position::create(['code' => 'SPV-OT', 'name' => 'Supervisor', 'level' => 2]);
        $spvUser = User::factory()->create(['name' => 'Supervisor Area B']);
        $spvUser->assignRole('Supervisor');
        Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $spvUser->id,
            'department_id' => $this->dept->id,
            'position_id' => $spvPos->id,
            'work_area_id' => $areaB->id,
            'name' => 'Supervisor Area B',
            'identity_number' => 'SPV-AREA-B',
        ]);
        $this->actingAs($spvUser);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Klaim Lembur (SPKL)')
            ->assertSee('Rp 375.000')
            ->assertDontSee('Rp 550.000');

        // 5. HR Area A: melihat "Klaim Lembur Saya" (hanya miliknya sendiri) beserta grafik sparkline
        $hrUser = User::factory()->create(['name' => 'HR Area A']);
        $hrUser->assignRole('HR');
        $hrEmp = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $hrUser->id,
            'department_id' => $this->dept->id,
            'position_id' => $spvPos->id,
            'work_area_id' => $areaA->id,
            'name' => 'HR Area A',
            'identity_number' => 'HR-AREA-A',
        ]);
        \App\Models\OvertimeOrder::create([
            'employee_id' => $hrEmp->id,
            'satuan_kerja' => 'Operasional',
            'command_date' => now()->format('Y-m-d'),
            'overtime_date' => now()->format('Y-m-d'),
            'planned_hours' => 3,
            'actual_hours' => 3,
            'work_description' => 'Lembur HR sendiri',
            'overtime_pay' => 125000,
            'command_status' => 'approved',
            'report_status' => 'approved',
            'status' => 'approved',
        ]);
        $this->actingAs($hrUser);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Klaim Lembur Saya')
            ->assertDontSee('Klaim Lembur (SPKL)')
            ->assertSee('Rp 125.000')
            ->assertDontSee('Rp 175.000');
    }
}
