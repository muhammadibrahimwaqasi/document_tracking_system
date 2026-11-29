<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use App\Services\PdfQrStamper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SamplePdf;
use Tests\TestCase;

class QrCopyTest extends TestCase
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

    private function register(UploadedFile $scan, string $position = 'top-band'): Document
    {
        $this->actingAs($this->riUser)->post(route('documents.store'), [
            'subject' => 'Land issue',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'qr_position' => $position,
            'scan' => $scan,
        ])->assertSessionHasNoErrors();

        return Document::latest('id')->firstOrFail();
    }

    private function path(string $relative): string
    {
        return realpath(Storage::disk('local')->path($relative));
    }

    public function test_registering_an_image_creates_a_qr_copy_and_keeps_the_original(): void
    {
        $doc = $this->register(UploadedFile::fake()->image('letter.png', 800, 1000));

        $this->assertSame('ready', $doc->stamp_status);
        $this->assertSame('top-band', $doc->stamp_position);
        Storage::disk('local')->assertExists($doc->scan_path);
        Storage::disk('local')->assertExists($doc->stamped_path);

        $this->assertSame(1000, getimagesize(Storage::disk('local')->path($doc->scan_path))[1]);
        $this->assertGreaterThan(1000, getimagesize(Storage::disk('local')->path($doc->stamped_path))[1]);
    }

    public function test_preview_and_download_use_the_qr_copy_and_the_original_on_request(): void
    {
        $doc = $this->register(UploadedFile::fake()->image('letter.png', 800, 1000));

        $preview = $this->actingAs($this->admin)->get(route('documents.preview', $doc))->assertOk();
        $this->assertSame($this->path($doc->stamped_path), $preview->baseResponse->getFile()->getRealPath());

        $original = $this->actingAs($this->admin)->get(route('documents.preview', ['document' => $doc, 'original' => 1]))->assertOk();
        $this->assertSame($this->path($doc->scan_path), $original->baseResponse->getFile()->getRealPath());

        $disposition = $this->actingAs($this->admin)
            ->get(route('documents.scan', ['document' => $doc, 'original' => 1]))
            ->assertOk()
            ->headers->get('Content-Disposition');
        $this->assertStringContainsString($doc->barcode_id.' - Land issue - original.png', $disposition);
    }

    public function test_a_file_that_is_not_a_real_pdf_is_registered_and_keeps_the_original(): void
    {
        $doc = $this->register(UploadedFile::fake()->create('letter.pdf', 100, 'application/pdf'));

        $this->assertSame('failed', $doc->stamp_status);
        $this->assertNull($doc->stamped_path);
        Storage::disk('local')->assertExists($doc->scan_path);

        $this->actingAs($this->admin)->get(route('documents.preview', $doc))->assertOk();
        $this->actingAs($this->admin)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('The QR copy could not be created. The original file is unchanged.');
    }

    public function test_a_real_pdf_gets_the_qr_code_on_its_first_page_only(): void
    {
        if (! app(PdfQrStamper::class)->available()) {
            $this->markTestSkipped('qpdf is not installed on this machine.');
        }

        $doc = $this->register(UploadedFile::fake()->createWithContent('letter.pdf', SamplePdf::make(3)));

        $this->assertSame('ready', $doc->stamp_status, (string) $doc->stamp_error);
        Storage::disk('local')->assertExists($doc->stamped_path);
        $this->assertStringEndsWith('.pdf', $doc->stamped_path);
        $this->assertSame(3, SamplePdf::pageCount(Storage::disk('local')->path($doc->stamped_path)));
        // the original is untouched
        $this->assertSame(SamplePdf::make(3), Storage::disk('local')->get($doc->scan_path));

        $this->actingAs($this->riUser)
            ->post(route('documents.restamp', $doc), ['qr_position' => 'bottom-right'])
            ->assertSessionHasNoErrors();
        $this->assertSame('bottom-right', $doc->fresh()->stamp_position);
        $this->assertSame('ready', $doc->fresh()->stamp_status);
    }

    public function test_the_upload_form_can_register_in_the_background(): void
    {
        $response = $this->actingAs($this->riUser)->post(route('documents.store'), [
            'subject' => 'Land issue',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'scan' => UploadedFile::fake()->image('letter.png', 800, 1000),
        ], ['Accept' => 'application/json']);

        $doc = Document::latest('id')->firstOrFail();
        $response->assertOk()->assertExactJson(['redirect' => route('documents.show', $doc)]);
        $this->assertSame('ready', $doc->stamp_status);

        $this->actingAs($this->riUser)->get(route('documents.show', $doc))
            ->assertSee('Document registered. The QR code was added to the scan.');

        $this->actingAs($this->riUser)->post(route('documents.store'), ['subject' => ''], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['subject', 'source', 'received_on']);
    }

    public function test_changing_the_position_recreates_the_copy_and_records_it(): void
    {
        $doc = $this->register(UploadedFile::fake()->image('letter.png', 800, 1000));
        $firstCopy = $doc->stamped_path;

        $this->actingAs($this->riUser)
            ->post(route('documents.restamp', $doc), ['qr_position' => 'bottom-right'])
            ->assertRedirect(route('documents.show', $doc))
            ->assertSessionHas('tab', 'attachments');

        $doc->refresh();
        $this->assertSame('ready', $doc->stamp_status);
        $this->assertSame('bottom-right', $doc->stamp_position);
        $this->assertNotSame($firstCopy, $doc->stamped_path);
        Storage::disk('local')->assertMissing($firstCopy);
        $this->assertSame(1000, getimagesize(Storage::disk('local')->path($doc->stamped_path))[1]);
        $this->assertSame(1, Movement::where('document_id', $doc->id)->where('action', 'qr_restamped')->count());
    }

    public function test_only_r_and_i_and_the_administrator_can_change_the_position(): void
    {
        $doc = $this->register(UploadedFile::fake()->image('letter.png', 800, 1000));

        $other = User::forceCreate([
            'name' => 'Branch user in R&I',
            'email' => 'other@test.local',
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $this->ri->id,
            'role' => 'branch',
        ]);

        $this->actingAs($other)
            ->post(route('documents.restamp', $doc), ['qr_position' => 'center'])
            ->assertForbidden();
    }

    public function test_an_unknown_position_is_rejected(): void
    {
        $this->actingAs($this->riUser)->post(route('documents.store'), [
            'subject' => 'Land issue',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'qr_position' => 'nowhere',
            'scan' => UploadedFile::fake()->image('letter.png', 800, 1000),
        ])->assertSessionHasErrors('qr_position');

        $this->assertSame(0, Document::count());
    }

    public function test_the_document_page_shows_the_qr_copy_status_and_controls(): void
    {
        $doc = $this->register(UploadedFile::fake()->image('letter.png', 800, 1000));

        $this->actingAs($this->admin)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('QR copy ready. Preview, download and print use this copy.')
            ->assertSee('Download original')
            ->assertSee('Change position');
    }

    public function test_an_older_document_without_a_qr_copy_can_get_one(): void
    {
        $upload = UploadedFile::fake()->image('old.png', 600, 800);
        Storage::disk('local')->put('scans/old.png', file_get_contents($upload->getPathname()));
        $doc = Document::create([
            'barcode_id' => Document::nextBarcodeId(),
            'subject' => 'Old letter',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
            'status' => 'with_dc',
            'current_office_id' => $this->dc->id,
            'created_by' => $this->admin->id,
            'scan_path' => 'scans/old.png',
        ]);

        $this->actingAs($this->admin)->get(route('documents.show', $doc))->assertSee('Create QR copy');

        $this->actingAs($this->admin)
            ->post(route('documents.restamp', $doc), ['qr_position' => 'top-band'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ready', $doc->fresh()->stamp_status);
    }
}
