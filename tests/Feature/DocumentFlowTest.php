<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_creation_flow_creates_barcode_case_file_and_register_movement(): void
    {
        Storage::fake('local');

        [$dc, $ri] = $this->createOffices();
        $operator = User::factory()->create(['role' => 'ri_operator', 'office_id' => $ri->id]);

        $response = $this->actingAs($operator)->post(route('documents.store'), [
            'subject' => 'Land dispute application',
            'source' => 'Citizen',
            'received_on' => '2026-10-23',
            'description' => 'Received at counter.',
            'new_case_file_file_no' => 'CF-0001',
            'new_case_file_subject' => 'Land dispute',
            'new_case_file_concern_office_id' => $dc->id,
            'scan' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'),
        ]);

        $document = Document::firstOrFail();

        $response->assertRedirect(route('documents.show', $document));

        $this->assertMatchesRegularExpression('/^DC-\d{4}-\d{6}$/', $document->barcode_id);
        $this->assertSame('filed', $document->status);
        $this->assertSame($ri->id, $document->current_office_id);
        $this->assertSame($operator->id, $document->created_by);
        $this->assertSame('CF-0001', $document->caseFile?->file_no);

        $this->assertDatabaseHas('case_files', [
            'file_no' => 'CF-0001',
            'subject' => 'Land dispute',
            'concern_office_id' => $dc->id,
        ]);

        $this->assertDatabaseHas('movements', [
            'document_id' => $document->id,
            'action' => 'register',
            'to_office_id' => $ri->id,
            'acted_by' => $operator->id,
        ]);

        $this->assertNotNull($document->scan_path);
        Storage::disk('local')->assertExists($document->scan_path);
    }

    public function test_barcode_ids_are_unique_and_sequential(): void
    {
        [$dc, $ri] = $this->createOffices();
        $operator = User::factory()->create(['role' => 'ri_operator', 'office_id' => $ri->id]);

        $first = Document::nextBarcodeId();
        $second = Document::nextBarcodeId();

        $this->assertMatchesRegularExpression('/^DC-\d{4}-\d{6}$/', $first);
        $this->assertMatchesRegularExpression('/^DC-\d{4}-\d{6}$/', $second);
        $this->assertNotSame($first, $second);

        Document::create([
            'barcode_id' => $first,
            'direction' => 'inward',
            'subject' => 'First',
            'source' => 'Test',
            'received_on' => now()->toDateString(),
            'status' => 'filed',
            'current_office_id' => $ri->id,
            'created_by' => $operator->id,
        ]);

        $this->assertDatabaseHas('documents', ['barcode_id' => $first]);
        $this->assertDatabaseMissing('documents', ['barcode_id' => $second]);
    }

    public function test_ri_operator_can_forward_document_to_dc_with_remark(): void
    {
        [$dc, $ri] = $this->createOffices();
        $operator = User::factory()->create(['role' => 'ri_operator', 'office_id' => $ri->id]);
        $document = $this->createDocument($ri, $operator);
        $this->registerTransfer($document, $ri, $operator);

        $response = $this->actingAs($operator)->post(route('workflow.forward', $document), [
            'to_office_id' => $dc->id,
            'remark' => 'Submitted for orders.',
        ]);

        $response->assertRedirect(route('documents.show', $document));
        $response->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertSame('with_dc', $document->status);
        $this->assertSame($dc->id, $document->current_office_id);

        $movement = Movement::where('document_id', $document->id)
            ->where('action', 'forward')
            ->firstOrFail();

        $this->assertSame($ri->id, $movement->from_office_id);
        $this->assertSame($dc->id, $movement->to_office_id);
        $this->assertSame('Submitted for orders.', $movement->remark);
        $this->assertNull($movement->received_at);
    }

    public function test_forward_requires_a_remark(): void
    {
        [$dc, $ri] = $this->createOffices();
        $operator = User::factory()->create(['role' => 'ri_operator', 'office_id' => $ri->id]);
        $document = $this->createDocument($ri, $operator);
        $this->registerTransfer($document, $ri, $operator);

        $this->actingAs($operator)
            ->post(route('workflow.forward', $document), ['to_office_id' => $dc->id])
            ->assertSessionHasErrors('remark');

        $this->assertSame('filed', $document->fresh()->status);
        $this->assertDatabaseMissing('movements', [
            'document_id' => $document->id,
            'action' => 'forward',
        ]);
    }

    /**
     * @return array{0: Office, 1: Office}
     */
    private function createOffices(): array
    {
        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $ri = Office::create(['name' => 'R&I', 'type' => 'ri', 'parent_id' => $dc->id]);
        User::factory()->create(['role' => 'admin', 'office_id' => $dc->id, 'is_active' => true]);

        return [$dc, $ri];
    }

    private function createDocument(Office $ri, User $operator): Document
    {
        return Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'direction' => 'inward',
            'subject' => 'Test document',
            'source' => 'Test source',
            'received_on' => now()->toDateString(),
            'status' => 'filed',
            'current_office_id' => $ri->id,
            'created_by' => $operator->id,
        ]);
    }

    private function registerTransfer(Document $document, Office $office, User $actor): Movement
    {
        return Movement::create([
            'document_id' => $document->id,
            'to_office_id' => $office->id,
            'action' => 'register',
            'acted_by' => $actor->id,
            'sent_at' => now(),
        ]);
    }
}
