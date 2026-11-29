<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackPageTest extends TestCase
{
    use RefreshDatabase;

    private Document $doc;

    private User $dcUser;

    private User $unrelated;

    protected function setUp(): void
    {
        parent::setUp();

        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $dc->id]);
        $adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $dc->id]);
        $est = Office::create(['name' => 'Est', 'type' => 'branch', 'parent_id' => $adc->id]);

        $this->dcUser = $this->makeUser($dc, 'admin');
        $riUser = $this->makeUser($ri, 'ri_operator');
        $this->unrelated = $this->makeUser($est, 'branch');

        $this->doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Secret subject',
            'source' => 'KMC',
            'received_on' => now()->toDateString(),
            'status' => 'filed',
            'current_office_id' => $ri->id,
            'created_by' => $riUser->id,
        ]);
        Movement::create([
            'document_id' => $this->doc->id,
            'to_office_id' => $ri->id,
            'action' => 'register',
            'acted_by' => $riUser->id,
        ]);
        app(DocumentWorkflow::class)->forward($this->doc, $riUser, $dc->id, 'Private remark text');
    }

    private function makeUser(Office $office, string $role): User
    {
        return User::forceCreate([
            'name' => $role.$office->id,
            'email' => "u{$office->id}@test.local",
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $office->id,
            'role' => $role,
        ]);
    }

    public function test_guest_sees_limited_status_only(): void
    {
        $this->get(route('track.show', $this->doc->barcode_id))
            ->assertOk()
            ->assertSee($this->doc->barcode_id)
            ->assertSee('With the DC Office')
            ->assertDontSee('Secret subject')
            ->assertDontSee('KMC')
            ->assertDontSee('Private remark text');
    }

    public function test_unknown_id_gives_404_with_message(): void
    {
        $this->get(route('track.show', 'DC-2026-999999'))
            ->assertNotFound()
            ->assertSee('No document found');
    }

    public function test_lowercase_id_works(): void
    {
        $this->get(route('track.show', strtolower($this->doc->barcode_id)))->assertOk();
    }

    public function test_staff_with_access_is_redirected_to_full_page(): void
    {
        $this->actingAs($this->dcUser)
            ->get(route('track.show', $this->doc->barcode_id))
            ->assertRedirect(route('documents.show', $this->doc));
    }

    public function test_unrelated_staff_sees_only_public_page(): void
    {
        $this->actingAs($this->unrelated)
            ->get(route('track.show', $this->doc->barcode_id))
            ->assertOk()
            ->assertDontSee('Secret subject');
    }
}
