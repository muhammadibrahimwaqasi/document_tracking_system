<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use RuntimeException;

/**
 * Adds a QR code (and the document ID in plain text) to a scanned letter.
 * The source file is never modified; a new file is written.
 *
 * Two styles:
 *  - strip:   a white strip is added above or below the page, so nothing on the letter is covered
 *  - overlay: a white box with the QR code is drawn on the page (it may cover text)
 */
class QrStamper
{
    public const POSITIONS = [
        'top-band', 'bottom-band',
        'top-left', 'top-center', 'top-right',
        'middle-left', 'center', 'middle-right',
        'bottom-left', 'bottom-center', 'bottom-right',
    ];

    /** 5x7 pixel glyphs for the characters used in document IDs (DC-2026-000001). */
    private const GLYPHS = [
        '0' => ['01110', '10001', '10011', '10101', '11001', '10001', '01110'],
        '1' => ['00100', '01100', '00100', '00100', '00100', '00100', '01110'],
        '2' => ['01110', '10001', '00001', '00010', '00100', '01000', '11111'],
        '3' => ['11110', '00001', '00001', '01110', '00001', '00001', '11110'],
        '4' => ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
        '5' => ['11111', '10000', '11110', '00001', '00001', '10001', '01110'],
        '6' => ['00110', '01000', '10000', '11110', '10001', '10001', '01110'],
        '7' => ['11111', '00001', '00010', '00100', '01000', '01000', '01000'],
        '8' => ['01110', '10001', '10001', '01110', '10001', '10001', '01110'],
        '9' => ['01110', '10001', '10001', '01111', '00001', '00010', '01100'],
        'D' => ['11110', '10001', '10001', '10001', '10001', '10001', '11110'],
        'C' => ['01110', '10001', '10000', '10000', '10000', '10001', '01110'],
        '-' => ['00000', '00000', '00000', '11111', '00000', '00000', '00000'],
    ];

    /** @return array<string, array<string, string>> group => [position => label] */
    public static function groupedLabels(): array
    {
        return [
            'Strip (the letter is not covered)' => [
                'top-band' => 'Top strip',
                'bottom-band' => 'Bottom strip',
            ],
            'On the page (may cover text)' => [
                'top-left' => 'Top left',
                'top-center' => 'Top center',
                'top-right' => 'Top right',
                'middle-left' => 'Middle left',
                'center' => 'Center',
                'middle-right' => 'Middle right',
                'bottom-left' => 'Bottom left',
                'bottom-center' => 'Bottom center',
                'bottom-right' => 'Bottom right',
            ],
        ];
    }

    public static function label(string $position): string
    {
        foreach (self::groupedLabels() as $options) {
            if (isset($options[$position])) {
                return $options[$position];
            }
        }

        return $position;
    }

    /** The link stored in the QR code. It always uses the configured official address (APP_URL). */
    public static function urlFor(string $barcodeId): string
    {
        return rtrim((string) config('app.url'), '/').route('track.show', ['barcode' => $barcodeId], false);
    }

    /**
     * @throws RuntimeException when the image cannot be stamped
     */
    public function stampImage(string $source, string $destination, string $barcodeId, string $position): void
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The GD image extension is not installed on the server.');
        }
        if (! in_array($position, self::POSITIONS, true)) {
            throw new RuntimeException('Unknown QR position.');
        }

        @ini_set('memory_limit', '1024M');

        $info = @getimagesize($source);
        if ($info === false) {
            throw new RuntimeException('The image could not be read.');
        }
        [$width, $height, $type] = $info;
        if ($width * $height > 120_000_000) {
            throw new RuntimeException('The image is too large to add a QR code.');
        }

        if ($type === IMAGETYPE_JPEG && (! function_exists('imagecreatefromjpeg') || ! function_exists('imagejpeg'))) {
            throw new RuntimeException('This PHP build cannot process JPEG images (GD is missing JPEG support).');
        }

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            default => false,
        };
        if ($image === false) {
            throw new RuntimeException('Only JPG and PNG images are supported.');
        }

        if ($type === IMAGETYPE_JPEG) {
            $image = $this->applyExifOrientation($image, $source);
        }

        $width = imagesx($image);
        $height = imagesy($image);

        $qr = $this->qrImage(self::urlFor($barcodeId), (int) max(140, min(560, min($width, $height) * 0.16)));
        $qrSide = imagesx($qr);

        $output = str_ends_with($position, '-band')
            ? $this->withStrip($image, $width, $height, $qr, $qrSide, $barcodeId, $position === 'top-band')
            : $this->withOverlay($image, $width, $height, $qr, $qrSide, $barcodeId, $position);

        $saved = $type === IMAGETYPE_JPEG
            ? imagejpeg($output, $destination, 92)
            : (imagesavealpha($output, true) && imagepng($output, $destination, 6));

        if (! $saved) {
            throw new RuntimeException('The QR copy could not be saved.');
        }
    }

    /** A white strip above or below the page holds the QR code and the ID. */
    private function withStrip($image, int $width, int $height, $qr, int $qrSide, string $id, bool $top)
    {
        $pad = max(8, (int) round($qrSide * 0.08));
        $stripHeight = $qrSide + 2 * $pad;

        $out = imagecreatetruecolor($width, $height + $stripHeight);
        $white = imagecolorallocate($out, 255, 255, 255);
        $grey = imagecolorallocate($out, 160, 160, 160);
        imagefilledrectangle($out, 0, 0, $width - 1, $height + $stripHeight - 1, $white);

        $pageY = $top ? $stripHeight : 0;
        $stripY = $top ? 0 : $height;
        imagecopy($out, $image, 0, $pageY, 0, 0, $width, $height);

        imagecopy($out, $qr, $pad, $stripY + $pad, 0, 0, $qrSide, $qrSide);

        $textX = $pad + $qrSide + $pad;
        $length = strlen($id);
        $scale = max(1, min(intdiv($qrSide, 14), intdiv(max(0, $width - $textX - $pad), max(1, $length * 6 - 1))));
        $this->drawText($out, $id, $textX, $stripY + intdiv($stripHeight - 7 * $scale, 2), $scale);

        // thin line between the strip and the page
        $lineY = $top ? $stripHeight - 2 : $height;
        imagefilledrectangle($out, 0, $lineY, $width - 1, $lineY + 1, $grey);

        return $out;
    }

    /** A white box with the QR code and the ID is drawn on the page. */
    private function withOverlay($image, int $width, int $height, $qr, int $qrSide, string $id, string $position)
    {
        $pad = max(6, (int) round($qrSide * 0.05));
        // The ID text should be about as wide as the QR code, never wider than the page allows.
        $glyphUnits = max(1, strlen($id) * 6 - 1);
        $scale = max(1, intdiv((int) round($qrSide * 1.25), $glyphUnits));
        while ($scale > 1 && $glyphUnits * $scale + 2 * $pad > $width * 0.6) {
            $scale--;
        }
        $textWidth = $glyphUnits * $scale;
        $boxW = max($qrSide, $textWidth) + 2 * $pad;
        $boxH = $qrSide + 7 * $scale + 3 * $pad;
        $margin = max(10, (int) round(min($width, $height) * 0.025));

        [$vertical, $horizontal] = match ($position) {
            'center' => ['middle', 'center'],
            default => explode('-', $position),
        };

        $x = match ($horizontal) {
            'left' => $margin,
            'right' => $width - $boxW - $margin,
            default => intdiv($width - $boxW, 2),
        };
        $y = match ($vertical) {
            'top' => $margin,
            'bottom' => $height - $boxH - $margin,
            default => intdiv($height - $boxH, 2),
        };
        $x = max(0, $x);
        $y = max(0, $y);

        $white = imagecolorallocate($image, 255, 255, 255);
        $grey = imagecolorallocate($image, 140, 140, 140);
        imagefilledrectangle($image, $x, $y, $x + $boxW - 1, $y + $boxH - 1, $grey);
        imagefilledrectangle($image, $x + 2, $y + 2, $x + $boxW - 3, $y + $boxH - 3, $white);

        imagecopy($image, $qr, $x + intdiv($boxW - $qrSide, 2), $y + $pad, 0, 0, $qrSide, $qrSide);
        $this->drawText($image, $id, $x + intdiv($boxW - $textWidth, 2), $y + $pad + $qrSide + $pad, $scale);

        return $image;
    }

    /** The QR code as a square image that already includes its quiet zone. */
    private function qrImage(string $content, int $targetSide)
    {
        $matrix = Encoder::encode($content, $this->mediumErrorCorrection(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 3;
        $module = max(2, intdiv($targetSide, $modules + 2 * $quiet));
        $side = $module * ($modules + 2 * $quiet);

        $canvas = imagecreatetruecolor($side, $side);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        $black = imagecolorallocate($canvas, 0, 0, 0);
        imagefilledrectangle($canvas, 0, 0, $side - 1, $side - 1, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $left = ($x + $quiet) * $module;
                    $top = ($y + $quiet) * $module;
                    imagefilledrectangle($canvas, $left, $top, $left + $module - 1, $top + $module - 1, $black);
                }
            }
        }

        return $canvas;
    }

    /** Works with both the class-style and the enum-style ErrorCorrectionLevel of bacon-qr-code. */
    private function mediumErrorCorrection()
    {
        return defined(ErrorCorrectionLevel::class.'::M')
            ? constant(ErrorCorrectionLevel::class.'::M')
            : ErrorCorrectionLevel::M();
    }

    private function drawText($image, string $text, int $x, int $y, int $scale): void
    {
        $black = imagecolorallocate($image, 0, 0, 0);

        foreach (str_split(strtoupper($text)) as $index => $char) {
            $glyph = self::GLYPHS[$char] ?? null;
            if ($glyph === null) {
                continue;
            }
            foreach ($glyph as $row => $bits) {
                foreach (str_split($bits) as $col => $bit) {
                    if ($bit === '1') {
                        $px = $x + ($index * 6 + $col) * $scale;
                        $py = $y + $row * $scale;
                        imagefilledrectangle($image, $px, $py, $px + $scale - 1, $py + $scale - 1, $black);
                    }
                }
            }
        }
    }

    private function applyExifOrientation($image, string $source)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($source);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated !== false ? $rotated : $image;
    }
}
