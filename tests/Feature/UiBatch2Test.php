<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiBatch2Test extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I Branch', 'type' => 'ri', 'parent_id' => $this->dc->id]);
        $this->admin = $this->makeUser($this->dc, 'admin');
    }

    private function makeUser(Office $office, string $role): User
    {
        return User::forceCreate([
            'name' => 'User '.$role.$office->id,
            'email' => $role.$office->id.'@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $office->id,
            'role' => $role,
        ]);
    }

    private function makeDocument(Office $holder, string $subject, string $status = 'filed'): Document
    {
        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => $subject,
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'status' => $status,
            'current_office_id' => $holder->id,
            'created_by' => $this->admin->id,
        ]);
        Movement::create([
            'document_id' => $doc->id,
            'to_office_id' => $holder->id,
            'action' => 'register',
            'remark' => 'Registered at R&I.',
            'acted_by' => $this->admin->id,
        ]);

        return $doc;
    }

    public function test_documents_list_has_status_and_office_filters(): void
    {
        $atRi = $this->makeDocument($this->ri, 'Road complaint');
        $atDc = $this->makeDocument($this->dc, 'Water supply', 'with_dc');

        $this->actingAs($this->admin)->get(route('documents.index'))
            ->assertOk()
            ->assertSee('All statuses')
            ->assertSee('All offices')
            ->assertSee('New document')
            ->assertSee($atRi->barcode_id)
            ->assertSee($atDc->barcode_id);

        $this->actingAs($this->admin)->get(route('documents.index', ['office' => $this->dc->id]))
            ->assertOk()
            ->assertSee($atDc->barcode_id)
            ->assertDontSee($atRi->barcode_id);
    }

    public function test_new_document_form_has_the_upload_area(): void
    {
        $this->actingAs($this->admin)->get(route('documents.create'))
            ->assertOk()
            ->assertSee('Register document')
            ->assertSee('Drag and drop a file here, or click to upload')
            ->assertSee('Choose existing')
            ->assertSee('Create new');
    }

    public function test_document_page_has_all_tabs_and_side_panel(): void
    {
        $doc = $this->makeDocument($this->ri, 'Land issue');

        $this->actingAs($this->admin)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('Details')
            ->assertSee('Tracking chain')
            ->assertSee('Actions')
            ->assertSee('Remarks')
            ->assertSee('Attachments')
            ->assertSee('Print label')
            ->assertSee('QR label')
            ->assertSee('Registered at R&amp;I.', false)
            ->assertSee('No scan attached.');
    }

    public function test_scan_page_is_restyled(): void
    {
        $this->actingAs($this->admin)->get(route('scan.index'))
            ->assertOk()
            ->assertSee('Scan document')
            ->assertSee('Scan with camera')
            ->assertSee('id="cam-btn"', false);
    }
}
