<?php

namespace Tests\Support;

use Symfony\Component\Process\Process;

/** Builds small, valid PDF files for tests, and counts pages with qpdf. */
class SamplePdf
{
    public static function make(int $pages = 1, float $width = 595, float $height = 842): string
    {
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = [];
        $next = 4;

        for ($i = 1; $i <= $pages; $i++) {
            $page = $next++;
            $contents = $next++;
            $kids[] = $page.' 0 R';
            $stream = "BT /F1 24 Tf 72 700 Td (Sample letter page {$i}) Tj ET\n";
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$width} {$height}] /Contents {$contents} 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
            $objects[$contents] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);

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

    public static function pageCount(string $file): int
    {
        $process = new Process([(string) (config('tracking.qpdf_path') ?: 'qpdf'), '--show-npages', $file]);
        $process->run();

        return (int) trim($process->getOutput());
    }
}
