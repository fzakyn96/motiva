<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\MemoApprovalResource\Pages\ListMemoApprovals;
use App\Filament\Admin\Resources\OfficialTravelApprovalResource\Pages\ListOfficialTravelApprovals;
use App\Filament\Admin\Resources\OvertimeApprovalResource\Pages\ListOvertimeApprovals;
use App\Filament\Admin\Resources\SppdApprovalResource\Pages\ListSppdApprovals;
use App\Filament\Admin\Resources\SppdCostApprovalResource\Pages\ListSppdCostApprovals;
use App\Filament\Admin\Resources\TransportAccommodationApprovalResource\Pages\ListTransportAccommodationApprovals;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalTabsAndWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function actingAdminUser(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('Superadmin');

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    public function test_memo_and_sppd_approvals_do_not_render_overview_cards(): void
    {
        $user = $this->actingAdminUser();

        Livewire::actingAs($user)
            ->test(ListMemoApprovals::class)
            ->assertSuccessful()
            ->assertDontSee('Total Memo')
            ->assertDontSee('Menunggu Approval');

        Livewire::actingAs($user)
            ->test(ListSppdApprovals::class)
            ->assertSuccessful()
            ->assertDontSee('Total SPPD')
            ->assertDontSee('Menunggu Approval');
    }

    public function test_other_approval_pages_render_status_tabs(): void
    {
        $user = $this->actingAdminUser();

        $pages = [
            ListSppdCostApprovals::class,
            ListTransportAccommodationApprovals::class,
            ListOfficialTravelApprovals::class,
            ListOvertimeApprovals::class,
        ];

        foreach ($pages as $pageClass) {
            Livewire::actingAs($user)
                ->test($pageClass)
                ->assertSuccessful()
                ->assertSet('activeTab', 'pending')
                ->assertSeeHtml('Menunggu Persetujuan')
                ->assertSeeHtml('Disetujui')
                ->assertSeeHtml('Ditolak')
                ->assertSeeHtml('Semua')
                ->set('activeTab', 'approved')
                ->assertSet('activeTab', 'approved');
        }
    }
}
