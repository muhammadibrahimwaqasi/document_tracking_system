<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use App\Services\PdfQrStamper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SamplePdf;
use Tests\TestCase;

class ChunkedUploadTest extends TestCase
{
    use RefreshDatabase;

    private Office $ri;

    private User $riUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $this->ri = Office::create(['name' => 'R&I Branch', 'type' => 'ri', 'parent_id' => $dc->id]);
        $this->riUser = $this->makeUser($this->ri, 'ri_operator', 'ri@test.local');
    }

    private function makeUser(Office $office, string $role, string $email): User
    {
        return User::forceCreate([
            'name' => 'User '.$role,
            'email' => $email,
            'password' => 'secret-pass-123',
            'email_verified_at' => now(),
            'office_id' => $office->id,
            'role' => $role,
        ]);
    }

    private function png(): string
    {
        $upload = UploadedFile::fake()->image('letter.png', 800, 1000);

        return file_get_contents($upload->getPathname());
    }

    /** Starts an upload and returns the JSON answer. */
    private function start(string $name, int $size, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->riUser)->postJson(route('uploads.start'), ['name' => $name, 'size' => $size]);
    }

    private function sendPart(string $id, int $index, string $bytes, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->riUser)->post(
            route('uploads.chunk', ['upload' => $id]),
            ['index' => $index, 'chunk' => UploadedFile::fake()->createWithContent('blob', $bytes)],
            ['Accept' => 'application/json']
        );
    }

    /** Uploads the content in the given number of parts and returns the upload id. */
    private function uploadInParts(string $name, string $content, int $parts = 3): string
    {
        $id = $this->start($name, strlen($content))->assertOk()->json('id');

        foreach (str_split($content, (int) ceil(strlen($content) / $parts)) as $index => $bytes) {
            $this->sendPart($id, $index, $bytes)->assertOk();
        }

        return $id;
    }

    private function register(array $extra)
    {
        return $this->actingAs($this->riUser)->postJson(route('documents.store'), $extra + [
            'subject' => 'Land issue',
            'source' => 'Citizen',
            'received_on' => now()->toDateString(),
        ]);
    }

    public function test_an_image_sent_in_parts_is_joined_registered_and_gets_the_qr_code(): void
    {
        $content = $this->png();
        $id = $this->uploadInParts('letter.png', $content, 3);

        $this->register(['upload_id' => $id])->assertOk();

        $doc = Document::firstOrFail();
        $this->assertStringEndsWith('.png', $doc->scan_path);
        $this->assertSame($content, Storage::disk('local')->get($doc->scan_path));
        $this->assertSame('ready', $doc->stamp_status);
        $this->assertSame([], Storage::disk('local')->directories('chunks'));
    }

    public function test_a_pdf_sent_in_parts_gets_the_qr_code(): void
    {
        if (! app(PdfQrStamper::class)->available()) {
            $this->markTestSkipped('qpdf is not installed on this machine.');
        }

        $content = SamplePdf::make(5);
        $id = $this->uploadInParts('big.pdf', $content, 4);

        $this->register(['upload_id' => $id])->assertOk();

        $doc = Document::firstOrFail();
        $this->assertSame($content, Storage::disk('local')->get($doc->scan_path));
        $this->assertSame('ready', $doc->stamp_status, (string) $doc->stamp_error);
        $this->assertSame(5, SamplePdf::pageCount(Storage::disk('local')->path($doc->stamped_path)));
    }

    public function test_the_start_answer_tells_the_form_where_and_how_to_send_parts(): void
    {
        config(['tracking.upload_chunk_mb' => 8]);

        $response = $this->start('letter.pdf', 1000)->assertOk();

        $this->assertSame(8 * 1048576, $response->json('chunk_size'));
        $this->assertSame(route('uploads.chunk', ['upload' => $response->json('id')]), $response->json('url'));
    }

    public function test_a_repeated_part_is_ignored_and_a_skipped_part_is_refused(): void
    {
        $id = $this->start('letter.png', 9)->json('id');

        $this->sendPart($id, 0, 'abc')->assertOk()->assertJson(['received' => 3]);
        $this->sendPart($id, 0, 'abc')->assertOk()->assertJson(['received' => 3]); // retry
        $this->sendPart($id, 2, 'ghi')->assertStatus(409);
        $this->sendPart($id, 1, 'def')->assertOk()->assertJson(['received' => 6]);
    }

    public function test_more_data_than_announced_is_refused(): void
    {
        $id = $this->start('letter.png', 4)->json('id');

        $this->sendPart($id, 0, 'abc')->assertOk();
        $this->sendPart($id, 1, 'defgh')->assertStatus(422);
    }

    public function test_a_part_larger_than_the_part_size_is_refused(): void
    {
        config(['tracking.upload_chunk_mb' => 1]);
        $id = $this->start('letter.png', 3 * 1048576)->json('id');

        $this->sendPart($id, 0, str_repeat('a', 1048577))->assertStatus(422);
    }

    public function test_the_type_and_size_are_checked_before_anything_is_sent(): void
    {
        $this->start('virus.exe', 1000)->assertStatus(422)->assertJsonValidationErrors('scan');
        $this->start('letter.pdf', 0)->assertStatus(422);

        config(['tracking.max_upload_mb' => 1]);
        $this->start('letter.pdf', 2 * 1048576)->assertStatus(422)->assertJsonValidationErrors('scan');
    }

    public function test_an_unfinished_upload_cannot_be_registered(): void
    {
        $id = $this->start('letter.png', 100)->json('id');
        $this->sendPart($id, 0, 'only a few bytes')->assertOk();

        $this->register(['upload_id' => $id])->assertStatus(422)->assertJsonValidationErrors('scan');
        $this->assertSame(0, Document::count());
    }

    public function test_the_real_content_decides_the_type(): void
    {
        $id = $this->uploadInParts('letter.pdf', 'This is plain text, not a PDF at all.', 2);

        $this->register(['upload_id' => $id])->assertStatus(422)->assertJsonValidationErrors('scan');
        $this->assertSame(0, Document::count());
        $this->assertSame([], Storage::disk('local')->directories('chunks'));
        $this->assertSame([], Storage::disk('local')->allFiles('scans'));
    }

    public function test_the_upload_survives_a_mistake_in_another_field(): void
    {
        $id = $this->uploadInParts('letter.png', $this->png(), 2);

        // subject is missing: the scan must still be there for the second attempt
        $this->actingAs($this->riUser)->postJson(route('documents.store'), ['upload_id' => $id])->assertStatus(422);
        $this->assertCount(1, Storage::disk('local')->directories('chunks'));

        $this->register(['upload_id' => $id])->assertOk();
        $this->assertSame(1, Document::count());
    }

    public function test_another_user_cannot_add_to_or_use_someone_elses_upload(): void
    {
        $other = $this->makeUser($this->ri, 'ri_operator', 'other@test.local');
        $id = $this->start('letter.png', 6)->json('id');
        $this->sendPart($id, 0, 'abc')->assertOk();

        $this->sendPart($id, 1, 'def', $other)->assertNotFound();
        $this->actingAs($other)->postJson(route('documents.store'), [
            'subject' => 'Land issue', 'source' => 'Citizen', 'received_on' => now()->toDateString(), 'upload_id' => $id,
        ])->assertNotFound();

        $this->sendPart('not-a-real-id', 0, 'abc')->assertNotFound();
    }

    public function test_only_r_and_i_and_the_administrator_can_upload(): void
    {
        $adc = Office::create(['name' => 'ADC-I', 'type' => 'adc']);
        $branch = $this->makeUser($adc, 'branch', 'branch@test.local');

        $this->start('letter.png', 10, $branch)->assertForbidden();

        $this->post('/logout');
        $this->postJson(route('uploads.start'), ['name' => 'letter.png', 'size' => 10])->assertUnauthorized();
    }

    public function test_abandoned_uploads_are_removed_after_a_day(): void
    {
        $old = $this->start('old.png', 10)->json('id');
        touch(Storage::disk('local')->path('chunks/'.$old.'/meta.json'), now()->subDays(2)->getTimestamp());

        $new = $this->start('new.png', 10)->json('id');

        $this->assertSame(['chunks/'.$new], Storage::disk('local')->directories('chunks'));
    }

    public function test_the_form_knows_the_upload_address(): void
    {
        $this->actingAs($this->riUser)->get(route('documents.create'))
            ->assertOk()
            ->assertSee('\/documents\/uploads', false)
            ->assertSee('Uploading the scan')
            ->assertSee('up to 500 MB');
    }
}
