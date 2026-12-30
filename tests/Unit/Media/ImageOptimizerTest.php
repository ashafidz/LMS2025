<?php

namespace Tests\Unit\Media;

use App\Services\Media\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOptimizerTest extends TestCase
{
    public function test_large_png_is_resized_converted_to_webp_and_significantly_smaller(): void
    {
        Storage::fake('public');

        $tmp = $this->createLargeNoisyPng(2400, 1800);
        $originalSize = filesize($tmp);

        try {
            $upload = new UploadedFile($tmp, 'diagram.png', 'image/png', null, true);
            $storedPath = ImageOptimizer::storeOptimized($upload, 'assessment-images/1', 'public');

            $this->assertStringStartsWith('assessment-images/1/', $storedPath);
            $this->assertStringEndsWith('.webp', $storedPath);
            Storage::disk('public')->assertExists($storedPath);

            $fullPath = Storage::disk('public')->path($storedPath);
            $info = getimagesize($fullPath);

            $this->assertIsArray($info);
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
            $this->assertLessThanOrEqual(1600, $info[0]);
            $this->assertSame(1600, $info[0]);
            $this->assertSame(1200, $info[1]);
            $this->assertLessThan((int) ($originalSize * 0.5), filesize($fullPath));
        } finally {
            @unlink($tmp);
        }
    }

    public function test_small_image_is_not_upscaled_and_converted_to_webp(): void
    {
        Storage::fake('public');

        $upload = UploadedFile::fake()->image('small.jpg', 400, 300);
        $storedPath = ImageOptimizer::storeOptimized($upload, 'thumbnails', 'public', 1600, 1200);

        $this->assertStringEndsWith('.webp', $storedPath);
        $info = getimagesize(Storage::disk('public')->path($storedPath));

        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertSame(400, $info[0]);
        $this->assertSame(300, $info[1]);
    }

    public function test_convert_to_webp_false_resizes_and_keeps_png_for_pdf_assets(): void
    {
        Storage::fake('public');

        $upload = UploadedFile::fake()->image('logo.png', 1600, 800);
        $storedPath = ImageOptimizer::storeOptimized($upload, 'logos', 'public', 800, 800, 85, false);

        $this->assertStringEndsWith('.png', $storedPath);
        $info = getimagesize(Storage::disk('public')->path($storedPath));

        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertSame(800, $info[0]);
        $this->assertSame(400, $info[1]);
    }

    public function test_animated_gif_is_preserved_without_converting_to_webp(): void
    {
        Storage::fake('public');

        // Minimal 2-frame animated GIF89a (1x1)
        $animatedGif = base64_decode(
            'R0lGODlhAQABAIABAP///wAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='
        );
        // Duplicate the graphic control + image descriptor block to make 2 frames
        $twoFrameGif = substr($animatedGif, 0, -1)
            ."\x21\xF9\x04\x01\x0A\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x4C\x01\x00\x3B";

        $tmp = tempnam(sys_get_temp_dir(), 'anim_gif_');
        file_put_contents($tmp, $twoFrameGif);

        try {
            $upload = new UploadedFile($tmp, 'anim.gif', 'image/gif', null, true);
            $storedPath = ImageOptimizer::storeOptimized($upload, 'question-images/1', 'public');

            $this->assertStringEndsWith('.gif', $storedPath);
            Storage::disk('public')->assertExists($storedPath);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_corrupt_image_falls_back_safely_without_throwing(): void
    {
        Storage::fake('public');

        $tmp = tempnam(sys_get_temp_dir(), 'corrupt_img_');
        file_put_contents($tmp, 'not-a-valid-image-binary');

        try {
            $upload = new UploadedFile($tmp, 'broken.png', 'image/png', null, true);
            $storedPath = ImageOptimizer::storeOptimized($upload, 'thumbnails', 'public');

            $this->assertNotEmpty($storedPath);
            Storage::disk('public')->assertExists($storedPath);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_optimize_existing_skips_already_optimal_webp_and_missing_file(): void
    {
        $missing = ImageOptimizer::optimizeExisting('/tmp/non-existent-image-'.uniqid().'.png');
        $this->assertSame('failed', $missing['status']);
        $this->assertSame('file_missing', $missing['reason']);

        $img = imagecreatetruecolor(400, 300);
        $tmpWebp = tempnam(sys_get_temp_dir(), 'opt_webp_').'.webp';
        imagewebp($img, $tmpWebp, 82);
        imagedestroy($img);

        try {
            $res = ImageOptimizer::optimizeExisting($tmpWebp, 1600, 1200);
            $this->assertSame('skipped', $res['status']);
            $this->assertSame('already_optimal', $res['reason']);
        } finally {
            @unlink($tmpWebp);
        }
    }

    public function test_optimize_existing_skips_when_output_is_not_smaller(): void
    {
        // 1x1 solid PNG sangat kecil (~67 bytes); WebP header lebih besar atau sama.
        $img = imagecreatetruecolor(1, 1);
        $tmpPng = tempnam(sys_get_temp_dir(), 'tiny_png_').'.png';
        imagepng($img, $tmpPng, 9);
        imagedestroy($img);

        try {
            $res = ImageOptimizer::optimizeExisting($tmpPng, 1600, 1600, 95, true);
            if ($res['status'] === 'skipped') {
                $this->assertSame('larger_than_original', $res['reason']);
            } else {
                $this->assertLessThan($res['original_size'], $res['optimized_size']);
            }
        } finally {
            @unlink($tmpPng);
        }
    }

    private function createLargeNoisyPng(int $width, int $height): string
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 8) {
                $color = imagecolorallocate($img, ($x * 7 + $y) % 256, ($y * 5 + $x) % 256, ($x + $y * 3) % 256);
                imagefilledrectangle($img, $x, $y, min($width - 1, $x + 7), min($height - 1, $y + 3), $color);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'large_png_').'.png';
        imagepng($img, $tmp, 0);
        imagedestroy($img);

        return $tmp;
    }
}
