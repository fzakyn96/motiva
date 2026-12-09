<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\Auth\Login;
use App\Filament\Admin\Resources\DepartmentResource\Pages\ManageDepartments;
use App\Filament\Admin\Resources\EmployeeResource\Pages\ManageEmployees;
use App\Filament\Admin\Resources\PositionResource\Pages\ManagePositions;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Position;
use App\Models\User;
use App\Services\MasterData\CsvImportExportService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MasterDataUsernameImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_navigation_groups_data_pegawai_and_hak_akses_are_collapsed(): void
    {
        $groups = collect(Filament::getPanel('admin')->getNavigationGroups());

        $this->assertCount(7, $groups);
        foreach ($groups as $group) {
            $this->assertTrue($group->isCollapsed(), "Navigation group {$group->getLabel()} should be collapsed.");
        }
    }

    public function test_user_can_login_with_username_or_email(): void
    {
        $user = User::factory()->create([
            'name' => 'Budi Santoso',
            'username' => 'budi.santoso',
            'email' => 'budi@motiva.test',
            'password' => Hash::make('secret123'),
        ]);
        $user->assignRole('Staff');

        Livewire::test(Login::class)
            ->fillForm([
                'login' => 'budi.santoso',
                'password' => 'secret123',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_superadmin_can_manage_username_in_user_resource(): void
    {
        $superadmin = User::factory()->create(['username' => 'superadmin']);
        $superadmin->assignRole('Superadmin');

        $this->actingAs($superadmin);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Akun Baru',
                'username' => 'akun.baru',
                'email' => 'akun.baru@motiva.test',
                'password' => 'password123',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'akun.baru@motiva.test',
            'username' => 'akun.baru',
        ]);
    }

    public function test_import_and_export_actions_exist_and_csv_service_imports_master_data(): void
    {
        $superadmin = User::factory()->create(['username' => 'superadmin']);
        $superadmin->assignRole('Superadmin');
        $this->actingAs($superadmin);

        Livewire::test(ManageDepartments::class)
            ->assertActionExists('export')
            ->assertActionExists('import')
            ->mountAction('import')
            ->assertSee('Download Template Unit Kerja (.xls)');

        Livewire::test(ManagePositions::class)
            ->assertActionExists('export')
            ->assertActionExists('import')
            ->mountAction('import')
            ->assertSee('Download Template Jabatan (.xls)');

        Livewire::test(ManageEmployees::class)
            ->assertActionExists('export')
            ->assertActionExists('import')
            ->mountAction('import')
            ->assertSee('Download Template Import Pegawai (.xlsx)');

        Livewire::test(ManageUsers::class)->assertSuccessful();
        Livewire::test(\App\Filament\Admin\Resources\RoleResource\Pages\ManageRoles::class)->assertSuccessful();
        Livewire::test(\App\Filament\Admin\Resources\PermissionResource\Pages\ManagePermissions::class)->assertSuccessful();

        Organization::create(['name' => 'PT Permata Karya Jasa', 'code' => 'PKJ']);

        Storage::fake('local');
        $service = app(CsvImportExportService::class);

        Storage::disk('local')->put('imports/depts.csv', "kode,nama_unit_kerja,organisasi\nIT,Teknologi Informasi,PT Permata Karya Jasa\n");
        $deptStats = $service->importDepartments('imports/depts.csv');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $deptStats);
        $this->assertDatabaseHas('departments', ['code' => 'IT', 'name' => 'Teknologi Informasi']);

        Storage::disk('local')->put('imports/positions.csv', "kode,nama_jabatan,level\nMGR-IT,Manajer IT,1\n");
        $posStats = $service->importPositions('imports/positions.csv');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $posStats);
        $this->assertDatabaseHas('positions', ['code' => 'MGR-IT', 'name' => 'Manajer IT', 'level' => 1]);

        $targetUser = User::factory()->create(['email' => 'siti@motiva.test', 'username' => null]);
        Storage::disk('local')->put('imports/employees.csv', "nip,nama_pegawai,kode_unit_kerja,kode_jabatan,atasan_langsung,email,username\nPKJ-901,Siti Aminah,IT,MGR-IT,-,siti@motiva.test,siti.aminah\n");
        $empStats = $service->importEmployees('imports/employees.csv');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $empStats);

        $this->assertDatabaseHas('employees', [
            'identity_number' => 'PKJ-901',
            'name' => 'Siti Aminah',
            'user_id' => $targetUser->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'username' => 'siti.aminah',
        ]);

        // Test XLS template generation & import round-trip
        $xlsResponse = $service->streamXlsDownload(
            'template-import-pegawai.xls',
            ['nip', 'nama_pegawai', 'kode_unit_kerja', 'kode_jabatan', 'atasan_langsung', 'email', 'username'],
            [['PKJ-902', 'Andi Wijaya', 'IT', 'MGR-IT', '-', '', '']]
        );
        ob_start();
        $xlsResponse->sendContent();
        $xlsContent = ob_get_clean();

        Storage::disk('local')->put('imports/employees.xls', (string) $xlsContent);
        $xlsStats = $service->importEmployees('imports/employees.xls');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $xlsStats);
        $this->assertDatabaseHas('employees', [
            'identity_number' => 'PKJ-902',
            'name' => 'Andi Wijaya',
        ]);

        // Test dynamic multi-sheet .xlsx template (ZIP/OOXML) & DataValidation dropdowns + round-trip .xlsx import
        $area = \App\Models\WorkArea::create(['department_id' => \App\Models\Department::first()->id, 'code' => 'JKT', 'name' => 'Jakarta']);
        $tplResponse = $service->streamEmployeeImportTemplateXls();
        ob_start();
        $tplResponse->sendContent();
        $tplContent = ob_get_clean();
        $this->assertTrue(str_starts_with((string) $tplContent, "PK\x03\x04"), 'Template must be native .xlsx ZIP archive');

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_tpl_');
        file_put_contents($tmpXlsx, (string) $tplContent);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpXlsx) === true);
        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2Xml = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        @unlink($tmpXlsx);

        $this->assertStringContainsString('<dataValidations', $sheet1Xml);
        $this->assertStringContainsString('Referensi!$E$2:$E$', $sheet1Xml);
        $this->assertStringContainsString('JKT — Jakarta', $sheet2Xml);

        // Round-trip import of the generated .xlsx template directly
        Storage::disk('local')->put('imports/template-roundtrip.xlsx', (string) $tplContent);
        $xlsxStats = $service->importEmployees('imports/template-roundtrip.xlsx');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $xlsxStats);
        $this->assertDatabaseHas('users', ['username' => 'contoh.pegawai']);

        Storage::disk('local')->put(
            'imports/employees-auto-user.csv',
            "nip,nama_pegawai,username,email,role,perusahaan,unit_kerja,area_kerja,jabatan,atasan_langsung,upah_dasar,tunjangan_posisi,pola_lembur\nPKJ-903,Dewi Lestari,dewi.lestari,,Supervisor,PKJ — PT Permata Karya Jasa,IT — Teknologi Informasi,JKT — Jakarta,MGR-IT — Manajer IT,-,5000000,1000000,shift\n"
        );
        $autoStats = $service->importEmployees('imports/employees-auto-user.csv');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0], $autoStats);

        $dewiUser = User::where('username', 'dewi.lestari')->firstOrFail();
        $this->assertTrue($dewiUser->hasRole('Supervisor'));
        $this->assertDatabaseHas('employees', [
            'identity_number' => 'PKJ-903',
            'user_id' => $dewiUser->id,
            'work_area_id' => $area->id,
            'overtime_work_mode' => 'shift',
        ]);

        Livewire::test(ManageEmployees::class)
            ->callAction('create', data: [
                'identity_number' => 'PKJ-904',
                'name' => 'Raka Pratama',
                'organization_id' => Organization::first()->id,
                'department_id' => \App\Models\Department::first()->id,
                'work_area_id' => $area->id,
                'position_id' => \App\Models\Position::first()->id,
                'account_mode' => 'auto',
                'account_username' => 'raka.pratama',
                'account_role' => 'Staff',
                'base_salary' => 4500000,
                'position_allowance' => 500000,
                'overtime_work_mode' => 'non_shift',
            ])
            ->assertHasNoActionErrors();

        $rakaUser = User::where('username', 'raka.pratama')->firstOrFail();
        $this->assertTrue($rakaUser->hasRole('Staff'));
        $this->assertDatabaseHas('employees', [
            'identity_number' => 'PKJ-904',
            'user_id' => $rakaUser->id,
        ]);

        $rakaEmp = Employee::where('identity_number', 'PKJ-904')->firstOrFail();
        Livewire::test(ManageEmployees::class)
            ->callTableAction('edit', $rakaEmp, data: [
                'identity_number' => 'PKJ-904',
                'name' => 'Raka Pratama Updated',
                'organization_id' => Organization::first()->id,
                'department_id' => \App\Models\Department::first()->id,
                'work_area_id' => $area->id,
                'position_id' => \App\Models\Position::first()->id,
                'account_mode' => 'auto',
                'account_username' => 'raka.pratama',
                'account_role' => 'Supervisor',
                'base_salary' => 4500000,
                'position_allowance' => 500000,
                'overtime_work_mode' => 'non_shift',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $rakaEmp->id,
            'name' => 'Raka Pratama Updated',
        ]);
        $this->assertTrue($rakaUser->fresh()->hasRole('Supervisor'));

        // Test HR work-area isolation on Employee list, template, export, and import
        $areaB = \App\Models\WorkArea::create(['department_id' => \App\Models\Department::first()->id, 'code' => 'REG2', 'name' => 'Regional 2']);
        $empB = Employee::create([
            'organization_id' => Organization::first()->id,
            'department_id' => \App\Models\Department::first()->id,
            'work_area_id' => $areaB->id,
            'position_id' => \App\Models\Position::first()->id,
            'name' => 'Pegawai Area B Rahasia',
            'identity_number' => 'REG2-001',
        ]);

        $hrAreaAUser = User::factory()->create(['name' => 'HR Jakarta', 'username' => 'hr.jkt']);
        $hrAreaAUser->assignRole('HR');
        Employee::create([
            'organization_id' => Organization::first()->id,
            'department_id' => \App\Models\Department::first()->id,
            'work_area_id' => $area->id,
            'position_id' => \App\Models\Position::first()->id,
            'user_id' => $hrAreaAUser->id,
            'name' => 'HR Jakarta',
            'identity_number' => 'JKT-HR-01',
        ]);

        $this->actingAs($hrAreaAUser);
        $this->assertSame($area->id, \App\Filament\Admin\Resources\EmployeeResource::getHrWorkAreaId());
        $visibleNips = \App\Filament\Admin\Resources\EmployeeResource::getEloquentQuery()->pluck('identity_number')->all();
        $this->assertContains('PKJ-904', $visibleNips);
        $this->assertNotContains('REG2-001', $visibleNips);

        // Template for HR Area A must NOT include Area B or Area B employees
        $areaATplResponse = $service->streamEmployeeImportTemplateXls($area->id);
        ob_start();
        $areaATplResponse->sendContent();
        $areaATplContent = ob_get_clean();
        $tmpAreaA = tempnam(sys_get_temp_dir(), 'tpl_area_a_');
        file_put_contents($tmpAreaA, (string) $areaATplContent);
        $zipA = new \ZipArchive();
        $this->assertTrue($zipA->open($tmpAreaA) === true);
        $sheet2AreaA = (string) $zipA->getFromName('xl/worksheets/sheet2.xml');
        $zipA->close();
        @unlink($tmpAreaA);

        $this->assertStringContainsString('JKT — Jakarta', $sheet2AreaA);
        $this->assertStringNotContainsString('REG2 — Regional 2', $sheet2AreaA);
        $this->assertStringNotContainsString('Pegawai Area B Rahasia', $sheet2AreaA);

        // Import by HR Area A: cannot overwrite Area B employee and forces new employees into Area A
        Storage::disk('local')->put(
            'imports/hr-area-a.csv',
            "nip,nama_pegawai,username,role,area_kerja\nREG2-001,Hack Area B,hack.b,Staff,REG2\nJKT-NEW-01,Pegawai Baru JKT,pegawai.jkt,Staff,REG2\n"
        );
        $scopedStats = $service->importEmployees('imports/hr-area-a.csv', $area->id);
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 1], $scopedStats);
        $this->assertDatabaseHas('employees', ['identity_number' => 'REG2-001', 'name' => 'Pegawai Area B Rahasia', 'work_area_id' => $areaB->id]);
        $this->assertDatabaseHas('employees', ['identity_number' => 'JKT-NEW-01', 'work_area_id' => $area->id]);
    }
}

