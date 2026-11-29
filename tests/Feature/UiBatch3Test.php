<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiBatch3Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->admin = User::forceCreate([
            'name' => 'Ahmed Khan',
            'email' => 'admin@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $dc->id,
            'role' => 'admin',
        ]);
    }

    public function test_offices_and_users_screens_have_tabs_and_labels(): void
    {
        $this->actingAs($this->admin)->get(route('admin.offices.index'))
            ->assertOk()
            ->assertSee('Offices & Users')
            ->assertSee('Add office')
            ->assertSee('To keep the history of a branch, set it to inactive instead of deleting it.');

        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Add user')
            ->assertSee('Administrator')
            ->assertSee('Ahmed Khan');
    }

    public function test_office_and_user_forms_show_readable_type_and_role_names(): void
    {
        $this->actingAs($this->admin)->get(route('admin.offices.create'))
            ->assertOk()
            ->assertSee('Mukhtiarkar')
            ->assertSee('Assistant Commissioner');

        $this->actingAs($this->admin)->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('AC / Mukhtiarkar')
            ->assertSee('R&amp;I Operator', false);
    }

    public function test_profile_page_shows_the_account_summary_without_account_deletion(): void
    {
        $this->actingAs($this->admin)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('My profile')
            ->assertSee('Update password')
            ->assertSee('Administrator')
            ->assertDontSee('Delete Account');
    }

    public function test_public_lookup_form_redirects_to_the_tracking_page(): void
    {
        $this->get(route('track.index'))
            ->assertOk()
            ->assertSee('Track document')
            ->assertSee('Enter ID or tracking link');

        $this->get(route('track.index', ['id' => 'dc-2026-000001']))
            ->assertRedirect(route('track.show', ['barcode' => 'DC-2026-000001']));

        $this->get(route('track.index', ['id' => 'https://tracker.example/track/dc-2026-000001']))
            ->assertRedirect(route('track.show', ['barcode' => 'DC-2026-000001']));
    }

    public function test_public_lookup_rejects_garbage_and_the_tracking_page_links_back(): void
    {
        $this->get(route('track.index', ['id' => '@@@']))
            ->assertOk()
            ->assertSee('Please enter a valid document ID.');

        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Secret subject',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'status' => 'with_dc',
            'created_by' => $this->admin->id,
        ]);

        $this->get(route('track.show', $doc->barcode_id))
            ->assertOk()
            ->assertSee('Track another document')
            ->assertDontSee('Secret subject');
    }
}
