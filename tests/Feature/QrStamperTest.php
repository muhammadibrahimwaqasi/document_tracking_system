<?php

namespace Tests\Feature;

use App\Services\QrStamper;
use RuntimeException;
use Tests\TestCase;

class QrStamperTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/qr-stamper-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function source(string $type = 'png'): string
    {
        $image = imagecreatetruecolor(800, 1000);
        imagefilledrectangle($image, 0, 0, 799, 999, imagecolorallocate($image, 200, 200, 200));
        $path = $this->dir.'/source.'.$type;
        $type === 'png' ? imagepng($image, $path) : imagejpeg($image, $path, 90);

        return $path;
    }

    private function load(string $path)
    {
        return imagecreatefromstring(file_get_contents($path));
    }

    /** Number of near-black pixels inside a rectangle. */
    private function darkPixels($image, int $x1, int $y1, int $x2, int $y2): int
    {
        $count = 0;
        for ($y = $y1; $y < $y2; $y++) {
            for ($x = $x1; $x < $x2; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                if ((($rgb >> 16) & 255) < 60 && (($rgb >> 8) & 255) < 60 && ($rgb & 255) < 60) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public function test_a_top_strip_adds_height_and_leaves_the_letter_untouched(): void
    {
        $source = $this->source();
        $checksum = md5_file($source);
        $destination = $this->dir.'/out.png';

        (new QrStamper)->stampImage($source, $destination, 'DC-2026-000008', 'top-band');

        [$width, $height] = getimagesize($destination);
        $this->assertSame(800, $width);
        $this->assertGreaterThan(1000, $height);

        $image = $this->load($destination);
        $strip = $height - 1000;
        $this->assertGreaterThan(100, $this->darkPixels($image, 0, 0, 800, $strip));
        // the letter itself (grey) is below the strip, unchanged
        $this->assertSame(200, (imagecolorat($image, 400, $height - 10) >> 16) & 255);
        // the original file was not modified
        $this->assertSame($checksum, md5_file($source));
    }

    public function test_a_bottom_strip_keeps_the_letter_at_the_top(): void
    {
        $destination = $this->dir.'/out.png';

        (new QrStamper)->stampImage($this->source(), $destination, 'DC-2026-000008', 'bottom-band');

        [, $height] = getimagesize($destination);
        $image = $this->load($destination);

        $this->assertGreaterThan(1000, $height);
        $this->assertSame(200, (imagecolorat($image, 400, 10) >> 16) & 255);
        $this->assertGreaterThan(100, $this->darkPixels($image, 0, 1000, 800, $height));
    }

    public function test_every_position_on_the_page_keeps_the_size_and_draws_a_code_in_the_right_area(): void
    {
        $regions = [
            'top-left' => [0, 0, 400, 500],
            'top-center' => [200, 0, 600, 500],
            'top-right' => [400, 0, 800, 500],
            'middle-left' => [0, 250, 400, 750],
            'center' => [200, 250, 600, 750],
            'middle-right' => [400, 250, 800, 750],
            'bottom-left' => [0, 500, 400, 1000],
            'bottom-center' => [200, 500, 600, 1000],
            'bottom-right' => [400, 500, 800, 1000],
        ];

        foreach ($regions as $position => [$x1, $y1, $x2, $y2]) {
            $destination = $this->dir.'/'.$position.'.png';

            (new QrStamper)->stampImage($this->source(), $destination, 'DC-2026-000008', $position);

            $this->assertSame([800, 1000], array_slice(getimagesize($destination), 0, 2), $position);
            $this->assertGreaterThan(100, $this->darkPixels($this->load($destination), $x1, $y1, $x2, $y2), $position);
        }
    }

    public function test_jpeg_files_are_supported(): void
    {
        if (! function_exists('imagejpeg') || ! function_exists('imagecreatefromjpeg')) {
            $this->markTestSkipped("This PHP build's GD has no JPEG support.");
        }

        $destination = $this->dir.'/out.jpg';

        (new QrStamper)->stampImage($this->source('jpg'), $destination, 'DC-2026-000008', 'top-band');

        $this->assertSame(IMAGETYPE_JPEG, getimagesize($destination)[2]);
    }

    public function test_an_unknown_position_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        (new QrStamper)->stampImage($this->source(), $this->dir.'/out.png', 'DC-2026-000008', 'nowhere');
    }

    public function test_a_file_that_is_not_an_image_is_rejected(): void
    {
        $path = $this->dir.'/not-an-image.png';
        file_put_contents($path, 'plain text');

        $this->expectException(RuntimeException::class);

        (new QrStamper)->stampImage($path, $this->dir.'/out.png', 'DC-2026-000008', 'top-band');
    }

    public function test_the_code_points_to_the_official_address(): void
    {
        config(['app.url' => 'https://tracker.example.gov.pk/']);

        $this->assertSame('https://tracker.example.gov.pk/track/DC-2026-000008', QrStamper::urlFor('DC-2026-000008'));
    }
}
