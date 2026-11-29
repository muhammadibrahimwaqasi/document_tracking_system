<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\Report;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\ReportWorkflow;
use App\Support\DocumentVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Reports requested from an office inside the system (branch, AC, Mukhtiarkar). */
class InternalReportTest extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private Office $adc;

    private Office $arms;

    private Office $est;

    private Office $ac;

    private Office $mukh;

    private User $dcUser;

    private User $riUser;

    private User $adcUser;

    private User $armsUser;

    private User $estUser;

    private User $acUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $this->dc->id]);
        $this->adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $this->dc->id]);
        $this->arms = Office::create(['name' => 'Arms', 'type' => 'branch', 'parent_id' => $this->adc->id]);
        $this->est = Office::create(['name' => 'Est', 'type' => 'branch', 'parent_id' => $this->adc->id]);
        $this->ac = Office::create(['name' => 'AC Saddar', 'type' => 'ac']);
        $this->mukh = Office::create(['name' => 'Mukhtiarkar Gulshan', 'type' => 'mukh']); // has no user

        $this->dcUser = $this->makeUser($this->dc, 'admin');
        $this->riUser = $this->makeUser($this->ri, 'ri_operator');
        $this->adcUser = $this->makeUser($this->adc, 'officer');
        $this->armsUser = $this->makeUser($this->arms, 'branch');
        $this->estUser = $this->makeUser($this->est, 'branch');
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

    private function wf(): DocumentWorkflow
    {
        return app(DocumentWorkflow::class);
    }

    private function reports(): ReportWorkflow
    {
        return app(ReportWorkflow::class);
    }

    private function atAdcReceived(): Document
    {
        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Test',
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

        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'For the DC');
        $this->wf()->receive($doc->fresh(), $this->dcUser);
        $this->wf()->forward($doc->fresh(), $this->dcUser, $this->adc->id, 'ADC-I to review');
        $this->wf()->receive($doc->fresh(), $this->adcUser);

        return $doc->fresh();
    }

    private function requestFromArms(Document $doc): Report
    {
        return $this->reports()->requestReport($doc, $this->adcUser, $this->arms->id, null, 'Need the facts');
    }

    public function test_request_gives_target_office_access_and_locks_the_document(): void
    {
        $doc = $this->atAdcReceived();
        $report = $this->requestFromArms($doc);

        $this->assertSame($this->arms->id, $report->requested_from_office_id);
        $this->assertSame('Arms', $report->requested_from);
        $this->assertTrue($doc->fresh()->awaiting_report);

        $sees = fn (User $u) => DocumentVisibility::apply(Document::query(), $u)->whereKey($doc->id)->exists();
        $this->assertTrue($sees($this->armsUser));
        $this->assertFalse($sees($this->estUser));

        $this->expectException(ValidationException::class);
        $this->wf()->forward($doc->fresh(), $this->adcUser, $this->ac->id, 'x');
    }

    public function test_only_offices_with_users_in_allowed_types_can_be_asked(): void
    {
        $doc = $this->atAdcReceived();

        // Mukhtiarkar has no user; DC, R&I and the officer itself are not allowed types.
        foreach ([$this->mukh->id, $this->dc->id, $this->ri->id, $this->adc->id] as $officeId) {
            try {
                $this->reports()->requestReport($doc->fresh(), $this->adcUser, $officeId, null, null);
                $this->fail('Office '.$officeId.' should have been rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('workflow', $e->errors());
            }
        }

        $this->assertFalse($doc->fresh()->awaiting_report);
    }

    public function test_only_the_requested_office_can_submit(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        try {
            $this->reports()->submitReport($doc->fresh(), $this->estUser, null, 'Not my report');
            $this->fail('Another office must not be able to submit.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('workflow', $e->errors());
        }

        $report = $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'Facts attached');

        $this->assertNotNull($report->submitted_at);
        $this->assertSame($this->armsUser->id, $report->submitted_by);
        $this->assertNull($report->received_at);
        // Submitting alone does not unlock the document.
        $this->assertTrue($doc->fresh()->awaiting_report);
    }

    public function test_submit_needs_a_file_or_a_note(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        $this->expectException(ValidationException::class);
        $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, '   ');
    }

    public function test_document_stays_locked_until_the_requester_accepts(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);
        $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'Facts attached');

        try {
            $this->wf()->forward($doc->fresh(), $this->adcUser, $this->ac->id, 'too early');
            $this->fail('Forward must stay blocked until the report is accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('workflow', $e->errors());
        }

        $report = $this->reports()->acceptReport($doc->fresh(), $this->adcUser, 'Looks fine');

        $this->assertNotNull($report->received_at);
        $this->assertFalse($doc->fresh()->awaiting_report);
        $this->assertSame(1, Movement::where('document_id', $doc->id)->where('action', 'report_received')->count());

        $this->wf()->forward($doc->fresh(), $this->adcUser, $this->ac->id, 'For the AC');
        $this->assertSame($this->ac->id, $doc->fresh()->current_office_id);
    }

    public function test_cannot_accept_before_submission_or_by_another_office(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        try {
            $this->reports()->acceptReport($doc->fresh(), $this->adcUser, null);
            $this->fail('Nothing has been submitted yet.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('workflow', $e->errors());
        }

        $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'Facts attached');

        $this->expectException(ValidationException::class);
        $this->reports()->acceptReport($doc->fresh(), $this->armsUser, null);
    }

    public function test_sending_back_clears_the_submission_and_keeps_the_lock(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);
        $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'First draft');

        $report = $this->reports()->returnReport($doc->fresh(), $this->adcUser, 'Please add dates');

        $this->assertNull($report->submitted_at);
        $this->assertTrue($doc->fresh()->awaiting_report);
        $this->assertSame(1, Movement::where('document_id', $doc->id)->where('action', 'report_returned')->count());

        $second = $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'Second draft with dates');
        $this->assertNotNull($second->submitted_at);
    }

    public function test_cancelling_unlocks_the_document(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        $report = $this->reports()->cancelReport($doc->fresh(), $this->adcUser, 'Requested by mistake');

        $this->assertNotNull($report->cancelled_at);
        $this->assertFalse($doc->fresh()->awaiting_report);

        $this->wf()->forward($doc->fresh(), $this->adcUser, $this->ac->id, 'For the AC');
        $this->assertSame($this->ac->id, $doc->fresh()->current_office_id);
    }

    public function test_cannot_close_while_a_report_is_open(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        $this->expectException(ValidationException::class);
        $this->reports()->close($doc->fresh(), $this->adcUser, 'too early');
    }

    public function test_external_receive_is_refused_for_an_internal_request(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        $this->expectException(ValidationException::class);
        $this->reports()->receiveReport($doc->fresh(), $this->adcUser, null, 'skipping the office');
    }

    public function test_submitted_file_download_respects_visibility(): void
    {
        Storage::fake('local');

        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);
        $report = $this->reports()->submitReport(
            $doc->fresh(),
            $this->armsUser,
            UploadedFile::fake()->create('facts.pdf', 40, 'application/pdf'),
            null
        );

        Storage::disk('local')->assertExists($report->submitted_file_path);

        $this->actingAs($this->armsUser)->get(route('reports.download', $report))->assertOk();
        $this->actingAs($this->adcUser)->get(route('reports.download', $report))->assertOk();
        $this->actingAs($this->estUser)->get(route('reports.download', $report))->assertNotFound();
    }

    public function test_dashboard_shows_the_new_report_cards(): void
    {
        $doc = $this->atAdcReceived();
        $this->requestFromArms($doc);

        $this->actingAs($this->armsUser)->get('/dashboard')->assertOk()->assertSee('Reports to submit');

        $this->reports()->submitReport($doc->fresh(), $this->armsUser, null, 'Facts attached');

        $this->actingAs($this->adcUser)->get('/dashboard')->assertOk()->assertSee('Reports to review');
    }
}
