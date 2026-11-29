<?php

namespace Tests\Feature;

use App\Services\PdfQrStamper;
use App\Services\QrStamper;
use RuntimeException;
use Tests\Support\SamplePdf;
use Tests\TestCase;

class PdfQrStamperTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pdf-stamper-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function needsQpdf(): PdfQrStamper
    {
        $stamper = app(PdfQrStamper::class);
        if (! $stamper->available()) {
            $this->markTestSkipped('qpdf is not installed on this machine.');
        }

        return $stamper;
    }

    private function source(int $pages = 1): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'source.pdf';
        file_put_contents($path, SamplePdf::make($pages));

        return $path;
    }

    public function test_every_position_produces_a_valid_pdf_with_the_same_number_of_pages(): void
    {
        $stamper = $this->needsQpdf();
        $source = $this->source(4);
        $checksum = md5_file($source);

        foreach (QrStamper::POSITIONS as $position) {
            $destination = $this->dir.DIRECTORY_SEPARATOR.$position.'.pdf';

            $stamper->stampPdf($source, $destination, 'DC-2026-000008', $position);

            $this->assertStringStartsWith('%PDF', file_get_contents($destination, false, null, 0, 4), $position);
            $this->assertSame(4, SamplePdf::pageCount($destination), $position);
        }

        // the original file was not modified
        $this->assertSame($checksum, md5_file($source));
    }

    public function test_a_single_page_pdf_is_supported(): void
    {
        $destination = $this->dir.DIRECTORY_SEPARATOR.'out.pdf';

        $this->needsQpdf()->stampPdf($this->source(1), $destination, 'DC-2026-000008', 'top-band');

        $this->assertSame(1, SamplePdf::pageCount($destination));
    }

    public function test_a_file_that_is_not_a_pdf_is_rejected_without_leaking_paths(): void
    {
        $stamper = $this->needsQpdf();
        $path = $this->dir.DIRECTORY_SEPARATOR.'fake.pdf';
        file_put_contents($path, 'plain text');

        try {
            $stamper->stampPdf($path, $this->dir.DIRECTORY_SEPARATOR.'out.pdf', 'DC-2026-000008', 'top-band');
            $this->fail('A file that is not a PDF should be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($this->dir, $e->getMessage());
        }
    }

    public function test_an_unknown_position_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        app(PdfQrStamper::class)->stampPdf($this->source(), $this->dir.DIRECTORY_SEPARATOR.'out.pdf', 'DC-2026-000008', 'nowhere');
    }

    public function test_a_missing_qpdf_program_gives_a_clear_message(): void
    {
        config(['tracking.qpdf_path' => $this->dir.DIRECTORY_SEPARATOR.'no-such-program']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('qpdf program is not installed');

        app(PdfQrStamper::class)->stampPdf($this->source(), $this->dir.DIRECTORY_SEPARATOR.'out.pdf', 'DC-2026-000008', 'top-band');
    }
}
