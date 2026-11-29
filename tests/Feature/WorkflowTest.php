<?php

namespace Tests\Feature;

use App\Http\Controllers\ScanController;
use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Support\DocumentQueries;
use App\Support\DocumentVisibility;
use App\Support\ForwardRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private Office $adc;

    private Office $arms;

    private Office $est;

    private Office $ac;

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

    private function atDcReceived(): Document
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'For the DC');
        $this->wf()->receive($doc->fresh(), $this->dcUser);

        return $doc->fresh();
    }

    public function test_only_target_office_can_receive(): void
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'ok');

        $this->expectException(HttpException::class);
        $this->wf()->receive($doc->fresh(), $this->adcUser);
    }

    public function test_target_office_receives_and_time_is_recorded(): void
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'ok');
        $this->wf()->receive($doc->fresh(), $this->dcUser);

        $m = Movement::where('document_id', $doc->id)->where('action', 'forward')->first();
        $this->assertNotNull($m->received_at);
        $this->assertSame($this->dcUser->id, $m->received_by);
    }

    public function test_cannot_forward_without_receiving(): void
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'ok');

        $this->expectException(ValidationException::class);
        $this->wf()->forward($doc->fresh(), $this->dcUser, $this->adc->id, 'ok');
    }

    public function test_cannot_forward_while_awaiting_report(): void
    {
        $doc = $this->atDcReceived();
        $doc->update(['awaiting_report' => true]);

        $this->expectException(ValidationException::class);
        $this->wf()->forward($doc->fresh(), $this->dcUser, $this->adc->id, 'ok');
    }

    public function test_forward_rules(): void
    {
        $dc = ForwardRules::targetsFor($this->dc)->pluck('id');
        $this->assertTrue($dc->contains($this->adc->id));
        $this->assertFalse($dc->contains($this->arms->id));

        $arms = ForwardRules::targetsFor($this->arms)->pluck('id');
        $this->assertTrue($arms->contains($this->adc->id));
        $this->assertTrue($arms->contains($this->ac->id));
        $this->assertFalse($arms->contains($this->est->id));
    }

    public function test_return_to_sender_is_recorded_as_return(): void
    {
        $doc = $this->atDcReceived();
        $this->wf()->forward($doc, $this->dcUser, $this->adc->id, 'please review');
        $this->wf()->receive($doc->fresh(), $this->adcUser);
        $m = $this->wf()->forward($doc->fresh(), $this->adcUser, $this->dc->id, 'returning it');

        $this->assertSame('return', $m->action);
    }

    public function test_visibility(): void
    {
        $doc = $this->atDcReceived();
        $this->wf()->forward($doc, $this->dcUser, $this->adc->id, 'ok');
        $this->wf()->receive($doc->fresh(), $this->adcUser);
        $this->wf()->forward($doc->fresh(), $this->adcUser, $this->arms->id, 'ok');

        $sees = fn (User $u) => DocumentVisibility::apply(Document::query(), $u)->whereKey($doc->id)->exists();

        $this->assertTrue($sees($this->dcUser));
        $this->assertTrue($sees($this->adcUser));
        $this->assertTrue($sees($this->armsUser));
        $this->assertFalse($sees($this->estUser));
    }

    public function test_queries_and_dashboard(): void
    {
        $doc = $this->newDocument();
        $this->wf()->forward($doc, $this->riUser, $this->dc->id, 'ok');

        $this->assertSame(1, DocumentQueries::pendingReceive($this->dc->id)->count());
        $this->assertSame(0, DocumentQueries::held($this->dc->id)->count());

        $this->wf()->receive($doc->fresh(), $this->dcUser);

        $this->assertSame(0, DocumentQueries::pendingReceive($this->dc->id)->count());
        $this->assertSame(1, DocumentQueries::held($this->dc->id)->count());

        $this->actingAs($this->dcUser)->get('/dashboard')->assertOk();
    }

    public function test_scan_extracts_id(): void
    {
        $this->assertSame('DC-2026-000001', ScanController::extractId('https://x.pk/track/dc-2026-000001'));
        $this->assertSame('DC-2026-000001', ScanController::extractId(' dc-2026-000001 '));
    }

    public function test_offices_without_active_users_are_not_offered(): void
    {
        $empty = Office::create(['name' => 'Empty Branch', 'type' => 'branch', 'parent_id' => $this->adc->id]);

        $this->assertFalse(ForwardRules::targetsFor($this->adc)->pluck('id')->contains($empty->id));

        $user = $this->makeUser($empty, 'branch');
        $this->assertTrue(ForwardRules::targetsFor($this->adc)->pluck('id')->contains($empty->id));

        $user->forceFill(['is_active' => false])->save();
        $this->assertFalse(ForwardRules::targetsFor($this->adc)->pluck('id')->contains($empty->id));
    }

    public function test_shared_offices_are_available_to_every_officer_and_branch(): void
    {
        $mukh = Office::create(['name' => 'Mukhtiarkar Gulshan', 'type' => 'mukh']);
        $this->makeUser($mukh, 'ac_mukh');

        foreach ([$this->adc, $this->arms, $this->est] as $office) {
            $ids = ForwardRules::targetsFor($office)->pluck('id');
            $this->assertTrue($ids->contains($this->ac->id), $office->name.' should reach the AC');
            $this->assertTrue($ids->contains($mukh->id), $office->name.' should reach the Mukhtiarkar');
        }
    }

    public function test_ac_and_mukh_have_no_targets_without_a_sender(): void
    {
        $this->assertTrue(ForwardRules::targetsFor($this->ac)->isEmpty());
    }
}
