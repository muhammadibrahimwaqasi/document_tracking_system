<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Full journeys through the real routes (receive -> forward -> report -> close),
 * so no manual smoke-test script is needed.
 */
class WorkflowHttpTest extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private Office $adc;

    private Office $arms;

    private Office $ac;

    private User $dcUser;

    private User $riUser;

    private User $adcUser;

    private User $armsUser;

    private User $acUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $this->dc->id]);
        $this->adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $this->dc->id]);
        $this->arms = Office::create(['name' => 'Arms', 'type' => 'branch', 'parent_id' => $this->adc->id]);
        $this->ac = Office::create(['name' => 'AC Saddar', 'type' => 'ac']);

        $this->dcUser = $this->makeUser($this->dc, 'admin');
        $this->riUser = $this->makeUser($this->ri, 'ri_operator');
        $this->adcUser = $this->makeUser($this->adc, 'officer');
        $this->armsUser = $this->makeUser($this->arms, 'branch');
        $this->acUser = $this->makeUser($this->ac, 'ac_mukh');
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

    private function newDocument(): Document
    {
        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'HTTP flow',
            'source' => 'KMC',
            'received_on' => now()->toDateString(),
            'status' => 'filed',
            'current_office_id' => $this->ri->id,
            'created_by' => $this->riUser->id,
        ]);
        Movement::create([
            'document_id' => $doc->id,
            'to_office_id' => $this->ri->id,
            'action' => 'register',
            'acted_by' => $this->riUser->id,
        ]);

        return $doc;
    }

    /** R&I -> DC -> ADC-I, all received, through the routes. */
    private function atAdcReceivedViaHttp(Document $doc): void
    {
        $this->actingAs($this->riUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->dc->id, 'remark' => 'For the DC']);
        $this->actingAs($this->dcUser)->post(route('workflow.receive', $doc));
        $this->actingAs($this->dcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->adc->id, 'remark' => 'ADC-I to review']);
        $this->actingAs($this->adcUser)->post(route('workflow.receive', $doc));
    }

    public function test_full_journey_with_an_external_report(): void
    {
        $doc = $this->newDocument();
        $show = route('documents.show', $doc);

        // R&I -> DC
        $this->actingAs($this->riUser)->get($show)->assertOk();
        $this->actingAs($this->riUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->dc->id, 'remark' => 'For the DC'])
            ->assertRedirect($show);

        // DC receives and forwards to ADC-I
        $this->actingAs($this->dcUser)->get($show)->assertOk()->assertSee('Receive');
        $this->actingAs($this->dcUser)->post(route('workflow.receive', $doc))->assertRedirect($show);
        $this->actingAs($this->dcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->adc->id, 'remark' => 'ADC-I to review'])
            ->assertRedirect($show);

        // ADC-I receives; the report request form is visible
        $this->actingAs($this->adcUser)->post(route('workflow.receive', $doc))->assertRedirect($show);
        $this->actingAs($this->adcUser)->get($show)->assertOk()->assertSee('Request report');

        // Report requested from someone outside the system: the document stays put
        $this->actingAs($this->adcUser)
            ->post(route('reports.ask', $doc), ['requested_from' => 'Tehsildar', 'purpose' => 'Site inspection report'])
            ->assertRedirect($show);
        $this->assertTrue($doc->fresh()->awaiting_report);
        $this->actingAs($this->adcUser)->get($show)->assertOk()->assertSee('Awaiting report');

        // Forward must be blocked
        $this->actingAs($this->adcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->arms->id, 'remark' => 'in a hurry'])
            ->assertSessionHasErrors('workflow');
        $this->assertSame($this->adc->id, $doc->fresh()->current_office_id);

        // Report received
        $this->actingAs($this->adcUser)
            ->post(route('reports.receive', $doc), ['note' => 'report received'])
            ->assertRedirect($show);
        $this->assertFalse($doc->fresh()->awaiting_report);

        // Now it can be forwarded to the Arms branch
        $this->actingAs($this->adcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->arms->id, 'remark' => 'sending it on'])
            ->assertRedirect($show);
        $this->assertSame($this->arms->id, $doc->fresh()->current_office_id);

        // The Arms branch receives and closes it
        $this->actingAs($this->armsUser)->post(route('workflow.receive', $doc))->assertRedirect($show);
        $this->actingAs($this->armsUser)->get($show)->assertOk()->assertSee('Close document');
        $this->actingAs($this->armsUser)
            ->post(route('workflow.close', $doc), ['close_remark' => 'work completed'])
            ->assertRedirect($show);

        $this->assertSame('closed', $doc->fresh()->status);
        $this->actingAs($this->dcUser)->get($show)->assertOk()->assertSee('Tracking chain');
    }

    public function test_full_journey_with_an_internal_report(): void
    {
        $doc = $this->newDocument();
        $show = route('documents.show', $doc);
        $this->atAdcReceivedViaHttp($doc);

        // ADC-I asks the Arms branch for a report through the system
        $this->actingAs($this->adcUser)
            ->post(route('reports.ask', $doc), ['requested_from_office_id' => $this->arms->id, 'purpose' => 'Facts please'])
            ->assertRedirect($show);
        $this->assertTrue($doc->fresh()->awaiting_report);

        // The Arms branch sees the request and submits
        $this->actingAs($this->armsUser)->get($show)->assertOk()->assertSee('Report requested from your office');
        $this->actingAs($this->armsUser)
            ->post(route('reports.submit', $doc), ['note' => 'Facts attached'])
            ->assertRedirect($show);

        // ADC-I sees the review UI; the document is still locked
        $this->actingAs($this->adcUser)->get($show)->assertOk()->assertSee('Accept report');
        $this->actingAs($this->adcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->ac->id, 'remark' => 'too early'])
            ->assertSessionHasErrors('workflow');

        // Sent back once, submitted again, then accepted
        $this->actingAs($this->adcUser)
            ->post(route('reports.return', $doc), ['return_remark' => 'Please add dates'])
            ->assertRedirect($show);
        $this->actingAs($this->armsUser)
            ->post(route('reports.submit', $doc), ['note' => 'Facts with dates'])
            ->assertRedirect($show);
        $this->actingAs($this->adcUser)
            ->post(route('reports.accept', $doc), ['note' => 'Thanks'])
            ->assertRedirect($show);
        $this->assertFalse($doc->fresh()->awaiting_report);

        // Now the AC (a shared office) can be sent the document
        $this->actingAs($this->adcUser)
            ->post(route('workflow.forward', $doc), ['to_office_id' => $this->ac->id, 'remark' => 'For the AC'])
            ->assertRedirect($show);
        $this->assertSame($this->ac->id, $doc->fresh()->current_office_id);

        // The whole chain renders, including the report steps
        $this->actingAs($this->dcUser)->get($show)->assertOk()->assertSee('Report sent back');
    }

    public function test_cancelling_a_report_request_over_http(): void
    {
        $doc = $this->newDocument();
        $show = route('documents.show', $doc);
        $this->atAdcReceivedViaHttp($doc);

        $this->actingAs($this->adcUser)
            ->post(route('reports.ask', $doc), ['requested_from_office_id' => $this->arms->id]);
        $this->actingAs($this->adcUser)
            ->post(route('reports.cancel', $doc), ['cancel_remark' => 'Requested by mistake'])
            ->assertRedirect($show);

        $this->assertFalse($doc->fresh()->awaiting_report);
    }
}
