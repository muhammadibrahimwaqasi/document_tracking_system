<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_user_cannot_access_admin_or_ri_screens(): void
    {
        $branch = User::factory()->create(['role' => 'branch']);

        $this->actingAs($branch)->get(route('admin.offices.index'))->assertForbidden();
        $this->actingAs($branch)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($branch)->get(route('documents.index'))->assertForbidden();
        $this->actingAs($branch)->get(route('documents.create'))->assertForbidden();
    }

    public function test_admin_can_access_admin_screens(): void
    {
        Office::create(['name' => 'DC', 'type' => 'dc']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.offices.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('documents.index'))->assertOk();
    }

    public function test_ri_operator_can_access_documents(): void
    {
        Office::create(['name' => 'DC', 'type' => 'dc']);
        $ri = Office::create(['name' => 'R&I', 'type' => 'ri']);
        $operator = User::factory()->create(['role' => 'ri_operator', 'office_id' => $ri->id]);

        $this->actingAs($operator)->get(route('documents.index'))->assertOk();
        $this->actingAs($operator)->get(route('documents.create'))->assertOk();
    }

    public function test_inactive_user_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => false]);

        $this->actingAs($admin)->get(route('admin.offices.index'))->assertForbidden();
    }
}
