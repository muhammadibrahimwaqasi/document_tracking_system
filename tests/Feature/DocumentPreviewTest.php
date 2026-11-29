<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use App\Support\DownloadName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentPreviewTest extends TestCase
{
    use RefreshDatabase;

    private Office $dc;

    private Office $ri;

    private User $admin;

    private User $riUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I Branch', 'type' => 'ri', 'parent_id' => $this->dc->id]);
        $this->admin = $this->makeUser($this->dc, 'admin');
        $this->riUser = $this->makeUser($this->ri, 'ri_operator');
    }

    private function makeUser(Office $office, string $role): User
    {
        return User::forceCreate([
            'name' => 'User '.$role,
            'email' => $role.'@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $office->id,
            'role' => $role,
        ]);
    }

    private function documentWithScan(string $path, string $subject = 'Land issue'): Document
    {
        Storage::disk('local')->put($path, 'file contents');

        return Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => $subject,
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'status' => 'with_dc',
            'current_office_id' => $this->dc->id,
            'created_by' => $this->admin->id,
            'scan_path' => $path,
        ]);
    }

    public function test_pdf_preview_is_shown_inline_with_the_right_type(): void
    {
        $doc = $this->documentWithScan('scans/abc123.pdf');

        $response = $this->actingAs($this->admin)->get(route('documents.preview', $doc));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('inline', $disposition);
        $this->assertStringContainsString($doc->barcode_id, $disposition);
    }

    public function test_image_preview_uses_the_image_type(): void
    {
        $doc = $this->documentWithScan('scans/abc123.png');

        $this->actingAs($this->admin)->get(route('documents.preview', $doc))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_other_file_types_are_not_previewed(): void
    {
        $doc = $this->documentWithScan('scans/abc123.exe');

        $this->actingAs($this->admin)->get(route('documents.preview', $doc))->assertNotFound();
    }

    public function test_download_is_named_with_the_id_and_the_subject(): void
    {
        $doc = $this->documentWithScan('scans/abc123.pdf', 'Land issue');

        $disposition = $this->actingAs($this->admin)
            ->get(route('documents.scan', $doc))
            ->assertOk()
            ->headers->get('Content-Disposition');

        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString($doc->barcode_id.' - Land issue.pdf', $disposition);
    }

    public function test_characters_that_are_not_allowed_in_file_names_are_removed(): void
    {
        $this->assertSame(
            'DC-2026-000008 - Plot 12 B urgent.pdf',
            DownloadName::build(['DC-2026-000008', 'Plot 12/B: "urgent"?'], 'PDF')
        );

        $long = DownloadName::build(['DC-2026-000008', str_repeat('a', 300)], 'pdf');
        $this->assertLessThanOrEqual(120, mb_strlen($long));

        $this->assertSame('document.pdf', DownloadName::build(['///'], 'pdf'));
    }

    public function test_a_subject_in_any_script_still_gives_a_valid_header(): void
    {
        $doc = $this->documentWithScan('scans/abc123.pdf', 'زمین کا مسئلہ');

        $this->actingAs($this->admin)->get(route('documents.scan', $doc))->assertOk();
        $this->actingAs($this->admin)->get(route('documents.preview', $doc))->assertOk();
    }

    public function test_unrelated_users_and_guests_cannot_preview(): void
    {
        $doc = $this->documentWithScan('scans/abc123.pdf');
        $adc = Office::create(['name' => 'ADC-I', 'type' => 'adc', 'parent_id' => $this->dc->id]);
        $branch = Office::create(['name' => 'Arms', 'type' => 'branch', 'parent_id' => $adc->id]);
        $stranger = User::forceCreate([
            'name' => 'Stranger',
            'email' => 'stranger@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $branch->id,
            'role' => 'branch',
        ]);

        $this->actingAs($stranger)->get(route('documents.preview', $doc))->assertNotFound();
        $this->post('/logout');
        $this->get(route('documents.preview', $doc))->assertRedirect('/login');
    }

    public function test_attachments_tab_shows_the_preview_and_the_download_name(): void
    {
        $doc = $this->documentWithScan('scans/abc123.pdf');

        $this->actingAs($this->admin)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('Open in new tab')
            ->assertSee(route('documents.preview', $doc), false)
            ->assertSee($doc->barcode_id.' - Land issue.pdf');
    }

    public function test_large_files_are_accepted_but_the_limit_is_configurable(): void
    {
        $fields = [
            'subject' => 'Big file',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
        ];

        // 11 MB used to be rejected (old limit was 10 MB).
        $this->actingAs($this->riUser)->post(route('documents.store'), $fields + [
            'scan' => UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Document::where('subject', 'Big file')->count());

        config(['tracking.max_upload_mb' => 1]);

        $this->actingAs($this->riUser)->post(route('documents.store'), array_merge($fields, ['subject' => 'Too big']) + [
            'scan' => UploadedFile::fake()->create('big.pdf', 2 * 1024, 'application/pdf'),
        ])->assertSessionHasErrors('scan');
        $this->assertSame(0, Document::where('subject', 'Too big')->count());
    }
}
