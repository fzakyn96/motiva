<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkArea;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserCreationFromEmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_user_linked_to_employee_with_autofilled_fields(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $admin = User::factory()->create(['name' => 'Super Admin']);
        $admin->assignRole('Superadmin');

        $org = Organization::create(['name' => 'PT Motiva', 'code' => 'MTV']);
        $dept = Department::create(['organization_id' => $org->id, 'name' => 'Operasional', 'code' => 'OPS']);
        $area = WorkArea::create(['department_id' => $dept->id, 'name' => 'Jakarta', 'code' => 'JKT']);
        $spvPos = Position::create(['name' => 'Supervisor Lapangan', 'code' => 'SPV', 'level' => 2]);

        $employee = Employee::create([
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'work_area_id' => $area->id,
            'position_id' => $spvPos->id,
            'name' => 'Budi Santoso',
            'identity_number' => 'EMP-999',
        ]);

        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)
            ->mountAction('create')
            ->setActionData([
                'employee_id' => $employee->id,
            ])
            ->assertActionDataSet([
                'name' => 'Budi Santoso',
                'username' => 'budi.santoso',
                'email' => 'budi.santoso@motiva.local',
            ])
            ->setActionData([
                'password' => 'rahasia123',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $createdUser = User::where('username', 'budi.santoso')->firstOrFail();
        $this->assertSame('Budi Santoso', $createdUser->name);
        $this->assertSame('budi.santoso@motiva.local', $createdUser->email);
        $this->assertTrue(Hash::check('rahasia123', $createdUser->password));
        $this->assertTrue($createdUser->hasRole('Supervisor'));
        $this->assertSame((int) $createdUser->id, (int) $employee->fresh()->user_id);
    }
}
