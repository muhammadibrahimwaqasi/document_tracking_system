<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Visibility checks on the Step 2 document pages. */
class DocumentPagesVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Document $doc;

    private User $dcUser;

    private User $riUser;

    private User $unrelated;

    protected function setUp(): void
    {
        parent::setUp();

        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $dc->id]);
        $adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $dc->id]);
        $est = Office::create(['name' => 'Est', 'type' => 'branch', 'parent_id' => $adc->id]);

        $this->dcUser = $this->makeUser($dc, 'admin');
        $this->riUser = $this->makeUser($ri, 'ri_operator');
        $this->unrelated = $this->makeUser($est, 'branch');

        $this->doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Secret subject',
            'source' => 'KMC',
            'received_on' => now()->toDateString(),
            'status' => 'filed',
            'current_office_id' => $ri->id,
            'created_by' => $this->riUser->id,
        ]);
        Movement::create([
            'document_id' => $this->doc->id,
            'to_office_id' => $ri->id,
            'action' => 'register',
            'acted_by' => $this->riUser->id,
        ]);
        app(DocumentWorkflow::class)->forward($this->doc, $this->riUser, $dc->id, 'For the DC');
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

    public function test_unrelated_user_gets_404(): void
    {
        $this->actingAs($this->unrelated)->get(route('documents.show', $this->doc))->assertNotFound();
        $this->actingAs($this->unrelated)->get(route('documents.qr', $this->doc))->assertNotFound();
        $this->actingAs($this->unrelated)->get(route('documents.scan', $this->doc))->assertNotFound();
    }

    public function test_dc_and_ri_can_open_pages(): void
    {
        $this->actingAs($this->dcUser)->get(route('documents.show', $this->doc))->assertOk();
        $this->actingAs($this->dcUser)->get(route('documents.qr', $this->doc))->assertOk();
        $this->actingAs($this->riUser)->get(route('documents.show', $this->doc))->assertOk();
    }
}
