<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Adds a QR code (and the document ID) to the FIRST page of a PDF. All other pages are copied unchanged.
 * The source file is never modified; a new file is written.
 *
 * The work is done by the free "qpdf" program, so very large files are handled without loading them
 * into PHP's memory:
 *   1. page 1 is copied out of the source,
 *   2. qpdf places page 1 on a blank page of the same size (shrunk slightly for a strip, so nothing is covered),
 *   3. a small one-page PDF with the QR code is generated here and laid over it,
 *   4. qpdf joins the new page 1 with pages 2..n of the source.
 */
class PdfQrStamper
{
    /** Character widths of Helvetica-Bold (per 1000 units) for the characters used in IDs. */
    private const BOLD_WIDTHS = ['-' => 333, 'C' => 722, 'D' => 722];

    public function available(): bool
    {
        try {
            $process = new Process([$this->binary(), '--version']);
            $process->setTimeout(15);
            $process->run();

            return $process->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @throws RuntimeException when the PDF cannot be stamped
     */
    public function stampPdf(string $source, string $destination, string $barcodeId, string $position): void
    {
        if (! in_array($position, QrStamper::POSITIONS, true)) {
            throw new RuntimeException('Unknown QR position.');
        }
        if (! $this->available()) {
            throw new RuntimeException('The qpdf program is not installed on the server, so a QR code cannot be added to PDF files.');
        }

        @set_time_limit(900);

        $work = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'qr-pdf-'.bin2hex(random_bytes(8));
        if (! @mkdir($work, 0700, true) && ! is_dir($work)) {
            throw new RuntimeException('A temporary folder could not be created.');
        }

        try {
            $pages = (int) trim($this->qpdf(['--show-npages', $source], 'The PDF could not be read (it may be damaged or password protected).'));
            if ($pages < 1) {
                throw new RuntimeException('The PDF has no pages.');
            }

            $firstPage = $work.DIRECTORY_SEPARATOR.'page1.pdf';
            $this->qpdf(['--decrypt', $source, '--pages', '.', '1', '--', $firstPage], 'The first page could not be read.');

            [$width, $height] = $this->pageSize($firstPage);

            [$content, $area] = $this->stampContent($width, $height, $barcodeId, $position);
            $failure = 'The QR code could not be placed on the first page.';

            // The letter goes into $area of a blank page (qpdf fits it there, keeping its proportions).
            $blank = $work.DIRECTORY_SEPARATOR.'blank.pdf';
            file_put_contents($blank, $this->onePagePdf($width, $height, '', $area));
            $placed = $work.DIRECTORY_SEPARATOR.'placed.pdf';
            $this->qpdf([$blank, '--underlay', $firstPage, '--from=1', '--to=1', '--', $placed], $failure);

            if ($area !== null) {
                $placed = $this->withoutTrimBox($placed, $work, $failure);
            }

            $stamp = $work.DIRECTORY_SEPARATOR.'stamp.pdf';
            file_put_contents($stamp, $this->onePagePdf($width, $height, $content, null));
            $stamped = $work.DIRECTORY_SEPARATOR.'stamped.pdf';
            $this->qpdf([$placed, '--overlay', $stamp, '--from=1', '--to=1', '--', $stamped], $failure);

            $result = $stamped;
            if ($pages > 1) {
                $result = $work.DIRECTORY_SEPARATOR.'result.pdf';
                $this->qpdf(['--empty', '--pages', $stamped, '1', $source, '2-z', '--', $result], 'The pages could not be joined.');
            }

            if (! @copy($result, $destination)) {
                throw new RuntimeException('The QR copy could not be saved.');
            }
        } finally {
            foreach (glob($work.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($work);
        }
    }

    private function binary(): string
    {
        return (string) (config('tracking.qpdf_path') ?: 'qpdf');
    }

    /** Runs qpdf. Exit code 3 means "finished with warnings" and is accepted. */
    private function qpdf(array $arguments, string $failure): string
    {
        $process = new Process([$this->binary(), ...$arguments]);
        $process->setTimeout(900);
        $process->run();

        if (! in_array($process->getExitCode(), [0, 3], true)) {
            $detail = trim(preg_replace('/\s+/', ' ', $process->getErrorOutput()) ?? '');

            // The technical detail goes to the log only (it contains server paths).
            throw new RuntimeException($failure, 0, new RuntimeException(mb_substr($detail, 0, 500)));
        }

        return $process->getOutput();
    }

    /**
     * Visible size of the (single) page in points, as it is shown on screen (rotation applied).
     *
     * @return array{0: float, 1: float}
     */
    private function pageSize(string $file): array
    {
        $json = json_decode($this->qpdf(['--json=2', '--json-stream-data=none', '--json-key=qpdf', $file], 'The page size could not be read.'), true);
        $objects = $json['qpdf'][1] ?? [];

        foreach ($objects as $object) {
            $page = $object['value'] ?? null;
            if (! is_array($page) || ($page['/Type'] ?? null) !== '/Page') {
                continue;
            }

            $box = null;
            foreach (['/TrimBox', '/CropBox', '/MediaBox'] as $key) {
                $candidate = $this->resolve($page[$key] ?? null, $objects);
                if (is_array($candidate) && count($candidate) === 4) {
                    $box = array_map(fn ($n) => (float) $this->resolve($n, $objects), $candidate);
                    break;
                }
            }
            if ($box === null) {
                break;
            }

            $width = abs($box[2] - $box[0]);
            $height = abs($box[3] - $box[1]);
            $rotate = (int) $this->resolve($page['/Rotate'] ?? 0, $objects);
            if (abs($rotate) % 180 === 90) {
                [$width, $height] = [$height, $width];
            }
            if ($width < 72 || $height < 72) {
                break;
            }

            return [$width, $height];
        }

        throw new RuntimeException('The page size could not be read.');
    }

    /** Follows an indirect reference ("12 0 R") in qpdf's JSON output. */
    private function resolve(mixed $value, array $objects): mixed
    {
        if (is_string($value) && preg_match('/^\d+ \d+ R$/', $value)) {
            return $objects['obj:'.$value]['value'] ?? null;
        }

        return $value;
    }

    /** Removes the helper TrimBox from the single page, so the whole page is used again. */
    private function withoutTrimBox(string $file, string $work, string $failure): string
    {
        $json = json_decode($this->qpdf(['--json=2', '--json-stream-data=none', '--json-key=qpdf', $file], $failure), true);

        foreach ($json['qpdf'][1] ?? [] as $key => $object) {
            $page = $object['value'] ?? null;
            if (is_array($page) && ($page['/Type'] ?? null) === '/Page') {
                unset($page['/TrimBox']);

                $patch = $work.DIRECTORY_SEPARATOR.'patch.json';
                file_put_contents($patch, json_encode(['qpdf' => [['jsonversion' => 2, 'pdfversion' => '1.4'], [$key => ['value' => $page]]]]));

                $result = $work.DIRECTORY_SEPARATOR.'unboxed.pdf';
                $this->qpdf([$file, '--update-from-json='.$patch, $result], $failure);

                return $result;
            }
        }

        throw new RuntimeException($failure);
    }

    /**
     * Drawing commands for the QR code and the ID, and the area of the page that the letter may use
     * (null = the whole page; for a strip, the page minus the strip).
     *
     * @return array{0: string, 1: array<int, float>|null}
     */
    private function stampContent(float $w, float $h, string $id, string $position): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', strtoupper($id)) ?? '';
        $ops = [];
        $trim = null;

        if (str_ends_with($position, '-band')) {
            $strip = min($h * 0.2, max(64.0, min(100.0, max($w, $h) * 0.10)));
            $top = $position === 'top-band';
            $y0 = $top ? $h - $strip : 0.0;
            $trim = $top ? [0.0, 0.0, $w, $h - $strip] : [0.0, $strip, $w, $h];

            $pad = $strip * 0.10;
            $qr = $strip - 2 * $pad;
            $qrX = $pad * 1.5;

            $ops[] = '1 g';
            $ops[] = $this->rect(0, $y0, $w, $strip).' f';
            $ops[] = $this->qrOps($id, $qrX, $y0 + $pad, $qr);

            $textX = $qrX + $qr + $pad * 1.5;
            $room = max(10.0, $w - $textX - $pad);
            $size = min($strip * 0.30, $room / max(0.001, $this->boldWidth($id, 1)));
            $ops[] = $this->text($id, $textX, $y0 + $strip * 0.50, $size, 'F1');
            $caption = 'Scan the code to track this document';
            $captionSize = min($strip * 0.13, $room / (strlen($caption) * 0.5));
            $ops[] = $this->text($caption, $textX, $y0 + $strip * 0.26, $captionSize, 'F2');

            $lineY = $top ? $y0 : $strip;
            $ops[] = '0.6 G 0.7 w '.$this->n($pad).' '.$this->n($lineY).' m '.$this->n($w - $pad).' '.$this->n($lineY).' l S';
        } else {
            $short = min($w, $h);
            $qr = max(70.0, min(130.0, $short * 0.17));
            $pad = $qr * 0.07;
            $size = $qr * 0.105;
            $boxW = $qr + 2 * $pad;
            $boxH = $qr + $size + 3 * $pad;
            $margin = $short * 0.03;

            [$vertical, $horizontal] = $position === 'center' ? ['middle', 'center'] : explode('-', $position);

            $x = match ($horizontal) {
                'left' => $margin,
                'right' => $w - $boxW - $margin,
                default => ($w - $boxW) / 2,
            };
            $y = match ($vertical) {
                'top' => $h - $boxH - $margin,
                'bottom' => $margin,
                default => ($h - $boxH) / 2,
            };

            $ops[] = '1 g 0.55 G 0.8 w '.$this->rect($x, $y, $boxW, $boxH).' B';
            $ops[] = $this->qrOps($id, $x + $pad, $y + $boxH - $pad - $qr, $qr);
            $ops[] = $this->text($id, $x + ($boxW - $this->boldWidth($id, $size)) / 2, $y + $pad, $size, 'F1');
        }

        return [implode("\n", $ops)."\n", $trim];
    }

    /** A minimal one-page PDF with the given drawing commands. */
    private function onePagePdf(float $w, float $h, string $content, ?array $trimBox): string
    {
        $boxes = '/MediaBox [0 0 '.$this->n($w).' '.$this->n($h).']';
        if ($trimBox !== null) {
            $boxes .= ' /TrimBox ['.implode(' ', array_map(fn ($v) => $this->n($v), $trimBox)).']';
        }

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R '.$boxes.' /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>',
            4 => '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /** Black squares of the QR code inside a white square of the given side (quiet zone included). */
    private function qrOps(string $id, float $x, float $y, float $side): string
    {
        $matrix = Encoder::encode(QrStamper::urlFor($id), $this->mediumErrorCorrection(), 'UTF-8')->getMatrix();
        $count = $matrix->getWidth();
        $quiet = 2;
        $module = $side / ($count + 2 * $quiet);

        $ops = ['1 g '.$this->rect($x, $y, $side, $side).' f', '0 g'];

        for ($row = 0; $row < $count; $row++) {
            $runStart = null;
            for ($col = 0; $col <= $count; $col++) {
                $dark = $col < $count && $matrix->get($col, $row) === 1;
                if ($dark && $runStart === null) {
                    $runStart = $col;
                } elseif (! $dark && $runStart !== null) {
                    // PDF's origin is the bottom-left corner, so rows are drawn from the top down.
                    $ops[] = $this->rect(
                        $x + ($runStart + $quiet) * $module,
                        $y + $side - ($row + 1 + $quiet) * $module,
                        ($col - $runStart) * $module,
                        $module
                    );
                    $runStart = null;
                }
            }
        }
        $ops[] = 'f';

        return implode("\n", $ops);
    }

    /** Works with both the class-style and the enum-style ErrorCorrectionLevel of bacon-qr-code. */
    private function mediumErrorCorrection()
    {
        return defined(ErrorCorrectionLevel::class.'::M')
            ? constant(ErrorCorrectionLevel::class.'::M')
            : ErrorCorrectionLevel::M();
    }

    private function text(string $text, float $x, float $y, float $size, string $font): string
    {
        $safe = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);

        return '0 g BT /'.$font.' '.$this->n($size).' Tf '.$this->n($x).' '.$this->n($y).' Td ('.$safe.') Tj ET';
    }

    private function boldWidth(string $text, float $size): float
    {
        $units = 0;
        foreach (str_split($text) as $char) {
            $units += self::BOLD_WIDTHS[$char] ?? 556; // digits are 556
        }

        return $units / 1000 * $size;
    }

    private function rect(float $x, float $y, float $w, float $h): string
    {
        return $this->n($x).' '.$this->n($y).' '.$this->n($w).' '.$this->n($h).' re';
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') ?: '0';
    }
}
