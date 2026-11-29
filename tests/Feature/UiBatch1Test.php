<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiBatch1Test extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Office $office, string $role): User
    {
        return User::forceCreate([
            'name' => 'Ahmed Khan '.$role,
            'email' => $role.$office->id.'@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $office->id,
            'role' => $role,
        ]);
    }

    public function test_login_page_uses_the_new_design_and_has_no_register_link(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertSee('Track. Manage. Serve.')
            ->assertSee('Contact your administrator')
            ->assertDontSee('Register');
    }

    public function test_dashboard_shows_sidebar_cards_and_recent_documents(): void
    {
        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $admin = $this->makeUser($dc, 'admin');
        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Land issue',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'status' => 'with_dc',
            'current_office_id' => $dc->id,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Recent documents')
            ->assertSee($doc->barcode_id)
            ->assertSee('Land issue')
            ->assertSee('With DC')
            ->assertSee('Office summary')
            ->assertSee('Offices & Users')
            ->assertSee('Search by ID, subject, source or file number');
    }

    public function test_search_box_and_admin_menu_are_hidden_from_branch_users(): void
    {
        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $dc->id]);
        $arms = Office::create(['name' => 'Arms', 'type' => 'branch', 'parent_id' => $adc->id]);
        $user = $this->makeUser($arms, 'branch');

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Search by ID, subject, source or file number')
            ->assertDontSee('Offices & Users')
            ->assertDontSee('New document')
            ->assertSee('Scan');
    }

    public function test_public_tracking_page_uses_the_public_layout(): void
    {
        $this->get(route('track.show', 'DC-2026-999999'))
            ->assertNotFound()
            ->assertSee('skyline.webp')
            ->assertSee('No document found');
    }
}
