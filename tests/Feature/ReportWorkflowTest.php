<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\ReportWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Reports requested from someone outside the system, and closing a document. */
class ReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private Office $adc;

    private Office $arms;

    private Office $est;

    private User $dcUser;

    private User $riUser;

    private User $adcUser;

    private User $armsUser;

    private User $estUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $this->dc->id]);
        $this->adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $this->dc->id]);
        $this->arms = Office::create(['name' => 'Arms', 'type' => 'branch', 'parent_id' => $this->adc->id]);
        $this->est = Office::create(['name' => 'Est', 'type' => 'branch', 'parent_id' => $this->adc->id]);

        $this->dcUser = $this->makeUser($this->dc, 'admin');
        $this->riUser = $this->makeUser($this->ri, 'ri_operator');
        $this->adcUser = $this->makeUser($this->adc, 'officer');
        $this->armsUser = $this->makeUser($this->arms, 'branch');
        $this->estUser = $this->makeUser($this->est, 'branch');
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

    private function newDocument(): Document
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

        return $doc;
    }

    /** R&I -> DC (received) -> ADC-I (received) */
    private function atAdcReceived(): Document
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'For the DC');
        $this->wf()->receive($doc->fresh(), $this->dcUser);
        $this->wf()->forward($doc->fresh(), $this->dcUser, $this->adc->id, 'ADC-I to review');
        $this->wf()->receive($doc->fresh(), $this->adcUser);

        return $doc->fresh();
    }

    public function test_external_report_blocks_forward_until_received(): void
    {
        $doc = $this->atAdcReceived();
        $this->reports()->requestReport($doc, $this->adcUser, null, 'Tehsildar Saddar', 'Site inspection report');

        $doc = $doc->fresh();
        $this->assertTrue($doc->awaiting_report);
        $this->assertSame(1, Movement::where('document_id', $doc->id)->where('action', 'report_request')->count());

        try {
            $this->wf()->forward($doc, $this->adcUser, $this->arms->id, 'ok');
            $this->fail('Forward should have been blocked.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('report', $e->errors()['workflow'][0]);
        }

        $this->reports()->receiveReport($doc, $this->adcUser, null, 'report received');
        $this->assertFalse($doc->fresh()->awaiting_report);

        $this->wf()->forward($doc->fresh(), $this->adcUser, $this->arms->id, 'sending it on');
        $this->assertSame($this->arms->id, $doc->fresh()->current_office_id);
    }

    public function test_external_request_needs_a_name(): void
    {
        $doc = $this->atAdcReceived();

        $this->expectException(ValidationException::class);
        $this->reports()->requestReport($doc, $this->adcUser, null, '   ', null);
    }

    public function test_ri_cannot_request_report(): void
    {
        $doc = $this->newDocument();

        $this->expectException(ValidationException::class);
        $this->reports()->requestReport($doc, $this->riUser, null, 'X', null);
    }

    public function test_only_holder_can_request_report(): void
    {
        $doc = $this->atAdcReceived();

        $this->expectException(ValidationException::class);
        $this->reports()->requestReport($doc, $this->estUser, null, 'X', null);
    }

    public function test_close_sets_status_and_blocks_forward(): void
    {
        $doc = $this->atAdcReceived();
        $this->reports()->close($doc, $this->adcUser, 'work completed');

        $doc = $doc->fresh();
        $this->assertSame('closed', $doc->status);

        $this->expectException(ValidationException::class);
        $this->wf()->forward($doc, $this->adcUser, $this->dc->id, 'x');
    }

    public function test_cannot_close_while_awaiting_report(): void
    {
        $doc = $this->atAdcReceived();
        $this->reports()->requestReport($doc, $this->adcUser, null, 'Tehsildar', null);

        $this->expectException(ValidationException::class);
        $this->reports()->close($doc->fresh(), $this->adcUser, 'in a hurry');
    }

    public function test_external_report_file_download_respects_visibility(): void
    {
        Storage::fake('local');

        $doc = $this->atAdcReceived();
        $this->reports()->requestReport($doc, $this->adcUser, null, 'Tehsildar', null);
        $report = $this->reports()->receiveReport(
            $doc->fresh(),
            $this->adcUser,
            UploadedFile::fake()->create('r.pdf', 50, 'application/pdf'),
            null
        );

        Storage::disk('local')->assertExists($report->file_path);

        $this->actingAs($this->estUser)->get(route('reports.download', $report))->assertNotFound();
        $this->actingAs($this->adcUser)->get(route('reports.download', $report))->assertOk();
    }
}
