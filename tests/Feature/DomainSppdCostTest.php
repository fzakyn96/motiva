<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\SppdCostResource\Pages\CalculateSppdCost;
use App\Filament\Admin\Resources\SppdCostResource\Pages\ListSppdCosts;
use App\Models\BusinessTrip;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Memo;
use App\Models\Organization;
use App\Models\Position;
use App\Models\Sppd;
use App\Models\SppdCost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DomainSppdCostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    public function test_approved_sppd_appears_in_cost_list_without_create_button(): void
    {
        $org = Organization::create(['name' => 'PT Permata Karya Jasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'MESI', 'code' => 'MESI']);
        $pos = Position::create(['name' => 'Staff Lapangan', 'code' => 'STF', 'level' => 4]);

        $hrUser = User::factory()->create(['name' => 'HR User']);
        $hrUser->assignRole('HR');

        $staffUser = User::factory()->create();
        $staffUser->assignRole('Staff');
        $staff = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'user_id' => $staffUser->id,
            'name' => 'Chairunnisa',
            'identity_number' => 'STF-001',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Site Visit Proyek',
            'destination' => 'Surabaya',
            'start_date' => '2026-11-15',
            'end_date' => '2026-11-19',
        ]);

        // SPPD yang sudah disetujui Manajer (status: approved)
        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff->id,
            'sppd_number' => '0001/SPPD/MESI/11/2026',
            'status' => 'approved',
            'departure_date' => '2026-11-15',
            'return_date' => '2026-11-19',
            'total_days' => 5,
            'origin_location' => 'Jakarta',
            'destination_location' => 'Surabaya',
            'assignment_purpose' => 'Site Visit Proyek',
        ]);

        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        // SPPD yang disetujui manajer langsung tampil di list perhitungan biaya SPPD
        Livewire::test(ListSppdCosts::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$sppd])
            ->assertSeeHtml('0001/SPPD/MESI/11/2026')
            ->assertSeeHtml('Chairunnisa')
            ->assertSeeHtml('Belum Dihitung')
            ->assertTableActionExists('calculate', record: $sppd)
            ->assertActionDoesNotExist('create');
    }

    public function test_hr_can_calculate_and_save_sppd_cost(): void
    {
        $org = Organization::create(['name' => 'PT Permata Karya Jasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'MESI', 'code' => 'MESI']);
        $pos = Position::create(['name' => 'Staff Lapangan', 'code' => 'STF', 'level' => 4]);

        $hrUser = User::factory()->create(['name' => 'HR User']);
        $hrUser->assignRole('HR');

        $staffUser = User::factory()->create();
        $staffUser->assignRole('Staff');
        $staff = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'user_id' => $staffUser->id,
            'name' => 'Chairunnisa',
            'identity_number' => 'STF-001',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Site Visit Proyek',
            'destination' => 'Surabaya',
            'start_date' => '2026-11-15',
            'end_date' => '2026-11-19',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff->id,
            'sppd_number' => '0001/SPPD/MESI/11/2026',
            'status' => 'approved',
            'departure_date' => '2026-11-15',
            'return_date' => '2026-11-19',
            'total_days' => 5,
            'origin_location' => 'Jakarta',
            'destination_location' => 'Surabaya',
            'assignment_purpose' => 'Site Visit Proyek',
        ]);

        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Illuminate\Support\Facades\Storage::fake('public');

        // Per-komponen evidence (foto atau PDF) dapat diunggah langsung per jenis biaya
        Livewire::test(CalculateSppdCost::class, ['record' => $sppd->id])
            ->assertActionExists('back')
            ->assertActionHidden('print')
            ->assertSet('data.official_days', 5)
            ->assertSet('data.meal_rate', 145000)
            ->assertSet('data.pocket_money_rate', 120000)
            ->assertSet('data.local_transit_rate', 75000)
            ->assertSet('data.transport_terminal_rate', 100000)
            ->fillForm([
                'component_evidences.transport_terminal' => [
                    \Illuminate\Http\UploadedFile::fake()->image('tiket.jpg'),
                ],
                'component_evidences.meal' => [
                    \Illuminate\Http\UploadedFile::fake()->create('rekap-biaya.pdf', 100, 'application/pdf'),
                ],
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('filament.admin.resources.sppd-costs.index'));

        $this->assertDatabaseHas('sppd_costs', [
            'sppd_id' => $sppd->id,
            'official_days' => 5,
            'meal_rate' => 145000,
            'pocket_money_rate' => 120000,
        ]);

        $sppd->refresh();
        $this->assertNotNull($sppd->cost);
        $this->assertGreaterThan(0, $sppd->cost->total_cost);
        $this->assertNotEmpty($sppd->cost->component_evidences['transport_terminal'] ?? []);
        $this->assertNotEmpty($sppd->cost->component_evidences['meal'] ?? []);

        // Setelah disimpan, tombol Cetak muncul di header halaman Hitung Biaya SPPD
        Livewire::test(CalculateSppdCost::class, ['record' => $sppd->id])
            ->assertActionVisible('print');

        // Setelah disimpan, data di tabel otomatis memiliki status "Sudah Dihitung" dan tombol "Cetak"
        Livewire::test(ListSppdCosts::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$sppd])
            ->assertSeeHtml('Sudah Dihitung')
            ->assertTableActionExists('print', record: $sppd)
            ->assertTableActionExists('edit_cost', record: $sppd);
    }

    public function test_sppd_cost_can_be_printed_as_pdf_fm_bs_02(): void
    {
        $org = Organization::create(['name' => 'PT Permata Karya Jasa', 'code' => 'PKJ']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'MESI', 'code' => 'MESI']);
        $pos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $hrUser = User::factory()->create();
        $hrUser->assignRole('HR');

        $emp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'user_id' => $hrUser->id,
            'name' => 'Staff Test',
            'identity_number' => '12345',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Dinas Test',
            'destination' => 'Bandung',
            'start_date' => '2026-11-20',
            'end_date' => '2026-11-24',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $emp->id,
            'sppd_number' => '0002/SPPD/MESI/11/2026',
            'status' => 'approved',
            'total_days' => 5,
        ]);

        $cost = new SppdCost([
            'sppd_id' => $sppd->id,
            'creator_id' => $hrUser->id,
            'base_type' => 'office_base_stay',
            'official_days' => 5,
            'transport_terminal_qty' => 4,
            'transport_terminal_rate' => 100000,
            'meal_qty' => 5,
            'meal_rate' => 145000,
            'local_transit_qty' => 1,
            'local_transit_rate' => 75000,
            'pocket_money_qty' => 5,
            'pocket_money_rate' => 120000,
        ]);
        $cost->recalculateTotals();
        $cost->save();

        // 4 x 100.000 = 400.000
        // 5 x 145.000 = 725.000
        // 1 x 75.000 = 75.000
        // 5 x 120.000 = 600.000
        // Total = 400.000 + 1.400.000 = 1.800.000
        $this->assertEquals(1800000, $cost->total_cost);

        $response = $this->actingAs($hrUser)->get(route('sppd-costs.print', $cost));
        $response->assertStatus(200);
        $this->assertEquals('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_sppd_cost_list_shows_in_navigation_for_hr(): void
    {
        $hrUser = User::factory()->create();
        $hrUser->assignRole('HR');

        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(ListSppdCosts::class)
            ->assertSuccessful()
            ->assertSeeHtml('Perhitungan Biaya SPPD');
    }

    public function test_sppd_cost_requires_manager_approval_and_syncs_to_monthly_official_travel_recap(): void
    {
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Jakarta', 'code' => 'JKT']);
        $mgrPos = Position::create(['name' => 'Manager', 'code' => 'MGR', 'level' => 1]);
        $stfPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $dummyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

        $mgrUser = User::factory()->create([
            'name' => 'M Nuramzan Iftari',
            'signature_type' => 'draw',
            'signature_data' => $dummyPng,
        ]);
        $mgrUser->assignRole('Manager');
        $mgrEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $mgrPos->id,
            'user_id' => $mgrUser->id,
            'name' => 'M Nuramzan Iftari',
            'identity_number' => 'MGR-COST-1',
        ]);

        $hrUser = User::factory()->create(['name' => 'HR Cost']);
        $hrUser->assignRole('HR');
        Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $stfPos->id,
            'user_id' => $hrUser->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'HR Cost',
            'identity_number' => 'HR-COST-1',
        ]);

        $staff1 = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $stfPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Pegawai Satu',
            'identity_number' => 'STF-COST-1',
        ]);
        $staff2 = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $stfPos->id,
            'manager_id' => $mgrEmp->id,
            'name' => 'Pegawai Dua',
            'identity_number' => 'STF-COST-2',
        ]);

        $trip = BusinessTrip::create([
            'activity_name' => 'Audit November',
            'destination' => 'Bandung',
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-12',
        ]);

        $sppd1 = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff1->id,
            'sppd_number' => '001/SPPD/JKT/11/2026',
            'status' => 'approved',
            'origin_location' => 'Jakarta',
            'destination_location' => 'Bandung',
            'departure_date' => '2026-11-10',
            'return_date' => '2026-11-12',
            'total_days' => 3,
        ]);
        $sppd2 = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff2->id,
            'sppd_number' => '002/SPPD/JKT/11/2026',
            'status' => 'approved',
            'origin_location' => 'Jakarta',
            'destination_location' => 'Bandung',
            'departure_date' => '2026-11-10',
            'return_date' => '2026-11-12',
            'total_days' => 3,
        ]);

        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Illuminate\Support\Facades\Storage::fake('public');

        // 1. HR calculates & saves SPPD 1 & SPPD 2 costs -> automatically submitted as pending
        Livewire::test(CalculateSppdCost::class, ['record' => $sppd1->id])
            ->fillForm([
                'meal_qty' => 3,
                'meal_rate' => 150000,
                'component_evidences.meal' => [\Illuminate\Http\UploadedFile::fake()->create('bukti1.pdf', 50, 'application/pdf')],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(CalculateSppdCost::class, ['record' => $sppd2->id])
            ->fillForm([
                'meal_qty' => 3,
                'meal_rate' => 100000,
                'component_evidences.meal' => [\Illuminate\Http\UploadedFile::fake()->create('bukti2.pdf', 50, 'application/pdf')],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $cost1 = $sppd1->cost()->firstOrFail();
        $cost2 = $sppd2->cost()->firstOrFail();
        $this->assertSame('draft', $cost1->status);
        $this->assertSame('draft', $cost2->status);
        $this->assertTrue(\App\Filament\Admin\Resources\SppdCostResource::canEdit($sppd1));

        // Saat masih draft: tombol Ajukan dan Ubah Biaya tampil; lalu HR mengajukan keduanya via bulk_submit
        Livewire::test(\App\Filament\Admin\Resources\SppdCostResource\Pages\ListSppdCosts::class)
            ->assertTableActionVisible('submit', $sppd1)
            ->assertTableActionVisible('edit_cost', $sppd1)
            ->assertTableBulkActionVisible('bulk_submit')
            ->callTableBulkAction('bulk_submit', [$sppd1, $sppd2])
            ->assertNotified('Pengajuan Massal Biaya SPPD Berhasil');

        $this->assertSame('pending', $cost1->fresh()->status);
        $this->assertSame('pending', $cost2->fresh()->status);
        $this->assertFalse(\App\Filament\Admin\Resources\SppdCostResource::canEdit($sppd1->fresh()));

        // Setelah diajukan, Ubah Biaya & Ajukan disembunyikan dan akses /calculate ditolak (403)
        Livewire::test(\App\Filament\Admin\Resources\SppdCostResource\Pages\ListSppdCosts::class)
            ->assertTableActionHidden('submit', $sppd1->fresh())
            ->assertTableActionHidden('edit_cost', $sppd1->fresh());
        Livewire::test(CalculateSppdCost::class, ['record' => $sppd1->id])
            ->assertForbidden();

        $req1 = \App\Models\ApprovalRequest::where('document_type', SppdCost::class)->where('document_id', $cost1->id)->firstOrFail();
        $req2 = \App\Models\ApprovalRequest::where('document_type', SppdCost::class)->where('document_id', $cost2->id)->firstOrFail();

        // Unapproved SPPD costs should NOT be synced yet
        $this->assertNull(\App\Models\OfficialTravelRecap::syncForMonth(11, 2026, $hrUser->id));

        // 2. Manager approves SPPD 1 & SPPD 2 costs (bulk approve) via Persetujuan Biaya SPPD
        $this->actingAs($mgrUser);
        $this->assertSame('Persetujuan', \App\Filament\Admin\Resources\SppdCostApprovalResource::getNavigationGroup());

        Livewire::test(\App\Filament\Admin\Resources\SppdCostApprovalResource\Pages\ListSppdCostApprovals::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$req1, $req2])
            ->callTableBulkAction('bulk_approve', [$req1, $req2], data: ['notes' => 'Disetujui Manajer'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('approved', $cost1->fresh()->status);
        $this->assertSame('approved', $cost2->fresh()->status);
        $this->assertDatabaseHas('document_signatures', [
            'document_type' => SppdCost::class,
            'document_id' => $cost1->id,
            'user_id' => $mgrUser->id,
            'role_type' => 'manager',
        ]);

        // 3. HR clicks "Buat / Sinkronkan Rekap Bulan Ini" -> gathers both Manager-approved SPPD costs
        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->callAction('sync_monthly_recap', data: ['month' => 11, 'year' => 2026])
            ->assertHasNoActionErrors();

        $recap = \App\Models\OfficialTravelRecap::where('period_month', 'November')->where('period_label', 'November 2026')->firstOrFail();
        $this->assertSame('Pekerjaan ' . $dept->name, $recap->work_name);
        $this->assertSame('November', $recap->period_month);
        $this->assertSame('November 2026', $recap->period_label);
        $this->assertCount(2, $recap->items);
        $this->assertEquals((float) $cost1->total_cost + (float) $cost2->total_cost, (float) $recap->total_work_cost);

        // Verify EditOfficialTravelRecap hides Nama Pekerjaan, Bulan Periode (Kolom Tabel), Judul Periode, Tambah Baris SPPD, and shows Unit Kerja + Management Fee
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\EditOfficialTravelRecap::class, ['record' => $recap->id])
            ->assertSuccessful()
            ->assertDontSee('Nama Pekerjaan')
            ->assertDontSee('Bulan Periode (Kolom Tabel)')
            ->assertDontSee('Judul Periode')
            ->assertDontSee('Tambah Baris SPPD')
            ->assertSee('Unit Kerja')
            ->assertSee('Persentase Management Fee (%)');

        // Calling sync multiple times must NOT duplicate recaps
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->callAction('sync_monthly_recap', data: ['month' => 11, 'year' => 2026])
            ->assertHasNoActionErrors();
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->callAction('sync_monthly_recap', data: ['month' => 11, 'year' => 2026])
            ->assertHasNoActionErrors();

        $this->assertSame(1, \App\Models\OfficialTravelRecap::where('period_label', 'November 2026')->count());

        // 4. Multi-month catch-up: approved SPPD cost from 2 months ago (September 2026) is synced via sync_all_months
        $oldSppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $staff1->id,
            'sppd_number' => '090/SPPD/JKT/09/2026',
            'status' => 'approved',
            'origin_location' => 'Jakarta',
            'destination_location' => 'Surabaya',
            'departure_date' => '2026-09-10',
            'return_date' => '2026-09-12',
            'total_days' => 3,
        ]);
        $oldCost = SppdCost::create([
            'sppd_id' => $oldSppd->id,
            'creator_id' => $hrUser->id,
            'official_days' => 3,
            'meal_qty' => 3,
            'meal_rate' => 120000,
            'meal_total' => 360000,
            'subtotal_per_diem' => 360000,
            'total_cost' => 360000,
            'status' => 'approved',
        ]);

        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->callAction('sync_monthly_recap', data: ['sync_all_months' => true])
            ->assertHasNoActionErrors();

        $oldRecap = \App\Models\OfficialTravelRecap::where('period_month', 'September')->where('period_label', 'September 2026')->firstOrFail();
        $this->assertSame('Pekerjaan ' . $dept->name, $oldRecap->work_name);
        $this->assertCount(1, $oldRecap->items);
        $this->assertEquals(360000, (float) $oldRecap->total_work_cost);
    }

    public function test_sppd_cost_supports_per_component_multiple_evidence_upload(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $org = Organization::create(['name' => 'PT Test', 'code' => 'TST']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Ops', 'code' => 'OPS']);
        $pos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 3]);

        $hrUser = User::factory()->create();
        $hrUser->assignRole('HR');
        $emp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'name' => 'Peserta Per Category',
            'identity_number' => 'EV-001',
        ]);

        $memo = \App\Models\Memo::create([
            'department_id' => $dept->id,
            'creator_employee_id' => $emp->id,
            'to_recipient' => 'Manager Ops',
            'agenda' => 'Perjalanan Dinas Bandung',
            'content' => 'Konten',
            'status' => 'approved',
        ]);
        $trip = BusinessTrip::create([
            'memo_id' => $memo->id,
            'activity_name' => 'Perjalanan Dinas Bandung',
            'destination' => 'Bandung',
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-11',
        ]);

        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $emp->id,
            'sppd_number' => '0099/SPPD/OPS/2026',
            'status' => 'approved',
            'origin_location' => 'Jakarta',
            'destination_location' => 'Bandung',
            'departure_date' => '2026-11-10',
            'return_date' => '2026-11-11',
            'total_days' => 2,
        ]);

        $this->actingAs($hrUser);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Admin\Resources\SppdCostResource\Pages\CalculateSppdCost::class, ['record' => $sppd->id])
            ->assertSuccessful()
            ->assertDontSee('Metode Upload Evidence Biaya SPPD')
            ->assertDontSee('Upload Masal / Gabungan')
            ->fillForm([
                'transport_ticket_qty' => 1,
                'transport_ticket_rate' => 500000,
                'meal_qty' => 2,
                'meal_rate' => 150000,
                'other_toll_fuel_parking' => 100000,
                'component_evidences.transport_ticket' => [
                    \Illuminate\Http\UploadedFile::fake()->create('tiket1.pdf', 50, 'application/pdf'),
                    \Illuminate\Http\UploadedFile::fake()->image('tiket2.jpg'),
                ],
                'component_evidences.meal' => [
                    \Illuminate\Http\UploadedFile::fake()->image('makan.jpg'),
                ],
                'component_evidences.other_toll_fuel_parking' => [
                    \Illuminate\Http\UploadedFile::fake()->image('tol.jpg'),
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $cost = $sppd->fresh()->cost;
        $this->assertNotNull($cost);
        $this->assertCount(2, $cost->component_evidences['transport_ticket'] ?? []);
        $this->assertCount(1, $cost->component_evidences['meal'] ?? []);
        $this->assertCount(1, $cost->component_evidences['other_toll_fuel_parking'] ?? []);
    }

    public function test_sppd_cost_bulk_submit_blocks_uncalculated_and_already_submitted_items(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);
        $hrPos = Position::create(['name' => 'HR', 'code' => 'HR', 'level' => 3]);

        $hrUser = User::factory()->create(['name' => 'HR Admin']);
        $hrUser->assignRole('HR');
        Employee::create([
            'user_id' => $hrUser->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $hrPos->id,
            'name' => 'HR Admin',
            'identity_number' => 'HR-01',
        ]);

        $emp1 = Employee::create(['organization_id' => $org->id, 'department_id' => $dept->id, 'position_id' => $staffPos->id, 'name' => 'Pegawai Satu', 'identity_number' => 'EMP-1']);
        $emp2 = Employee::create(['organization_id' => $org->id, 'department_id' => $dept->id, 'position_id' => $staffPos->id, 'name' => 'Pegawai Dua', 'identity_number' => 'EMP-2']);

        $trip = BusinessTrip::create(['activity_name' => 'Dinas Jakarta', 'destination' => 'Jakarta', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02']);
        $sppd1 = Sppd::create(['business_trip_id' => $trip->id, 'employee_id' => $emp1->id, 'status' => 'approved', 'total_days' => 2]);
        $sppd2 = Sppd::create(['business_trip_id' => $trip->id, 'employee_id' => $emp2->id, 'status' => 'approved', 'total_days' => 2]);

        SppdCost::create([
            'sppd_id' => $sppd1->id,
            'creator_id' => $hrUser->id,
            'official_days' => 2,
            'grand_total' => 500000,
            'total_cost' => 500000,
            'status' => 'draft',
        ]);

        $this->actingAs($hrUser);

        // Jika memilih SPPD2 yang belum dihitung biayanya, pengajuan massal dibatalkan & SPPD1 tetap draft
        Livewire::test(\App\Filament\Admin\Resources\SppdCostResource\Pages\ListSppdCosts::class)
            ->callTableBulkAction('bulk_submit', [$sppd1, $sppd2])
            ->assertNotified('Pengajuan Massal Dibatalkan');

        $this->assertSame('draft', $sppd1->cost->fresh()->status);

        // Jika hanya memilih SPPD1 yang sudah dihitung (draft), pengajuan per baris berhasil
        Livewire::test(\App\Filament\Admin\Resources\SppdCostResource\Pages\ListSppdCosts::class)
            ->callTableAction('submit', $sppd1)
            ->assertNotified('Biaya SPPD Berhasil Diajukan');

        $this->assertSame('pending', $sppd1->cost->fresh()->status);
    }

    public function test_sppd_cost_print_renders_pdf_evidence_pages_as_images(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('public');

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $staffPos = Position::create(['name' => 'Staff', 'code' => 'STF', 'level' => 4]);

        $hrUser = User::factory()->create(['name' => 'HR Print']);
        $hrUser->assignRole('HR');

        $emp = Employee::create(['organization_id' => $org->id, 'department_id' => $dept->id, 'position_id' => $staffPos->id, 'name' => 'Pegawai Print', 'identity_number' => 'EMP-PRT']);
        $trip = BusinessTrip::create(['activity_name' => 'Dinas Print', 'destination' => 'Bandung', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02']);
        $sppd = Sppd::create(['business_trip_id' => $trip->id, 'employee_id' => $emp->id, 'sppd_number' => '0001/SPPD/OPS/JKT/12/2026', 'status' => 'approved', 'total_days' => 2]);

        $pdfBytes = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<h1>Bukti Tiket PDF</h1><p>Kode Booking ABC123</p>')->output();
        $pdfPath = 'sppd-costs/evidence/sample-evidence.pdf';
        \Illuminate\Support\Facades\Storage::disk('public')->put($pdfPath, $pdfBytes);

        $cost = SppdCost::create([
            'sppd_id' => $sppd->id,
            'creator_id' => $hrUser->id,
            'official_days' => 2,
            'grand_total' => 500000,
            'total_cost' => 500000,
            'status' => 'approved',
            'component_evidences' => [
                'transport_ticket' => [$pdfPath],
            ],
        ]);

        $this->actingAs($hrUser);
        $response = $this->get(route('sppd-costs.print', $cost))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $renderedHtml = view('sppd-costs.print', [
            'cost' => $cost,
            'sppd' => $sppd,
            'signer' => null,
            'signerName' => 'HR Print',
            'signerPosition' => 'HR',
            'signerSignatureRender' => null,
            'employeeSignatureRender' => null,
            'evidenceSummary' => [],
            'evidenceItems' => [[
                'type' => 'image',
                'group' => 'Jenis Biaya Transportasi — Sarana Transportasi (Pesawat / Kereta / Kapal)',
                'filename' => 'sample-evidence.pdf',
                'data_uri' => 'data:image/png;base64,',
            ]],
        ])->render();

        $this->assertStringNotContainsString('Ringkasan Lampiran Evidence per Jenis Komponen Biaya', $renderedHtml);
        $this->assertStringNotContainsString('File:', $renderedHtml);
        $this->assertStringContainsString('Jenis Biaya Transportasi — Sarana Transportasi (Pesawat / Kereta / Kapal)', $renderedHtml);

        // Output PDF harus berisi lebih dari 1 halaman (halaman utama + halaman lampiran PDF)
        $content = $response->getContent();
        $this->assertGreaterThan(1, preg_match_all('/\/Type\s*\/Page\b/', $content));
    }

    public function test_assigned_employee_across_roles_can_view_and_approve_their_sppd_cost(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $supPos = Position::create(['name' => 'Supervisor', 'code' => 'SUP', 'level' => 2]);

        $supUser = User::factory()->create(['name' => 'Supervisor Dinas', 'signature_type' => 'draw', 'signature_data' => 'data:image/png;base64,iVBORw0KGgo=']);
        $supUser->assignRole('Supervisor');

        $supEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $supPos->id,
            'user_id' => $supUser->id,
            'name' => 'Supervisor Dinas',
            'identity_number' => 'EMP-SUP',
        ]);

        $hrUser = User::factory()->create(['name' => 'HR']);
        $hrUser->assignRole('HR');

        $trip = BusinessTrip::create(['activity_name' => 'Dinas Supervisor', 'destination' => 'Surabaya', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02']);
        $sppd = Sppd::create([
            'business_trip_id' => $trip->id,
            'employee_id' => $supEmp->id,
            'sppd_number' => '0002/SPPD/OPS/JKT/12/2026',
            'status' => 'approved',
            'total_days' => 2,
        ]);

        $cost = SppdCost::create([
            'sppd_id' => $sppd->id,
            'creator_id' => $hrUser->id,
            'official_days' => 2,
            'grand_total' => 750000,
            'total_cost' => 750000,
            'status' => 'pending',
        ]);

        $this->actingAs($supUser);
        $this->assertTrue(\App\Filament\Admin\Resources\SppdCostResource::canViewAny());
        $this->assertTrue(\App\Filament\Admin\Resources\SppdCostResource::canView($sppd));

        Livewire::test(ListSppdCosts::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$sppd])
            ->assertTableActionVisible('employee_sign_cost', $sppd)
            ->callTableAction('employee_sign_cost', $sppd)
            ->assertNotified('Biaya SPPD Ditandatangani');

        $this->assertDatabaseHas('document_signatures', [
            'document_type' => SppdCost::class,
            'document_id' => $cost->id,
            'role_type' => 'requester',
        ]);

        // Setelah ditandatangani, tombol Setujui & Tandatangani tidak tampil lagi
        Livewire::test(ListSppdCosts::class)
            ->assertTableActionHidden('employee_sign_cost', $sppd);
    }

    public function test_hr_can_only_edit_official_travel_recap_when_unsubmitted_or_rejected(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        $hrUser = User::factory()->create(['name' => 'HR Recap']);
        $hrUser->assignRole('HR');

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'HR', 'code' => 'HR']);
        $pos = Position::create(['name' => 'HR Officer', 'code' => 'HRO', 'level' => 3]);
        $hrEmp = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'user_id' => $hrUser->id,
            'name' => 'HR Recap',
            'identity_number' => 'EMP-HR-REC',
        ]);

        $recap = \App\Models\OfficialTravelRecap::create([
            'creator_id' => $hrUser->id,
            'period_label' => 'Desember 2026',
            'work_name' => 'Rekap Dinas Desember',
            'total_work_cost' => 1000000,
            'manfee_percent' => 10,
            'manfee_amount' => 100000,
            'grand_total' => 1100000,
        ]);

        $this->actingAs($hrUser);

        // Belum diajukan: HR boleh ubah & tombol Ubah tampil
        $this->assertTrue(\App\Filament\Admin\Resources\OfficialTravelRecapResource::canEdit($recap));
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->assertTableActionVisible('edit', $recap);

        // Sudah diajukan (pending): HR tidak boleh ubah & tombol Ubah hilang
        $policy = \App\Models\ApprovalPolicy::firstOrCreate(
            ['model_type' => \App\Models\OfficialTravelRecap::class],
            ['name' => 'Persetujuan Rekap Dinas']
        );
        $approval = \App\Models\ApprovalRequest::create([
            'document_type' => \App\Models\OfficialTravelRecap::class,
            'document_id' => $recap->id,
            'approval_policy_id' => $policy->id,
            'requester_employee_id' => $hrEmp->id,
            'status' => 'pending',
        ]);

        $this->assertFalse(\App\Filament\Admin\Resources\OfficialTravelRecapResource::canEdit($recap));
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->assertTableActionHidden('edit', $recap);

        // Disetujui: tetap tidak boleh ubah
        $approval->update(['status' => 'approved']);
        $this->assertFalse(\App\Filament\Admin\Resources\OfficialTravelRecapResource::canEdit($recap));

        // Ditolak: boleh ubah lagi & tombol Ubah tampil kembali
        $approval->update(['status' => 'rejected']);
        $this->assertTrue(\App\Filament\Admin\Resources\OfficialTravelRecapResource::canEdit($recap));
        Livewire::test(\App\Filament\Admin\Resources\OfficialTravelRecapResource\Pages\ListOfficialTravelRecaps::class)
            ->assertTableActionVisible('edit', $recap);
    }
}
