<?php

namespace App\Services\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Layanan terpusat untuk optimasi unggahan gambar:
 * - Resize proporsional (tidak pernah upscale) dan auto-orient EXIF untuk JPEG.
 * - Konversi dan kompresi ke WebP (otomatis strip metadata EXIF/IPTC/XMP).
 * - Fallback aman untuk SVG, GIF animasi, input rusak, atau saat driver GD/WebP tidak tersedia.
 */
class ImageOptimizer
{
    public const DEFAULT_MAX_WIDTH = 1600;

    public const DEFAULT_MAX_HEIGHT = 1600;

    public const DEFAULT_QUALITY = 82;

    public const AVATAR_MAX_DIMENSION = 512;

    public const MAX_PIXELS = 40_000_000;

    /**
     * Optimasi gambar unggahan lalu simpan ke disk target. Mengembalikan path relatif.
     */
    public static function storeOptimized(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxWidth = self::DEFAULT_MAX_WIDTH,
        int $maxHeight = self::DEFAULT_MAX_HEIGHT,
        int $quality = self::DEFAULT_QUALITY,
        bool $convertToWebp = true,
    ): string {
        $directory = trim($directory, '/');
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath) || ! extension_loaded('gd')) {
            return $file->store($directory, $disk);
        }

        $clientExt = strtolower($file->getClientOriginalExtension());
        $clientMime = strtolower((string) $file->getMimeType());
        if ($clientExt === 'svg' || str_contains($clientMime, 'svg')) {
            return $file->store($directory, $disk);
        }

        $info = @getimagesize($realPath);
        if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            return $file->store($directory, $disk);
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $type = (int) ($info[2] ?? 0);

        if (($width * $height) > self::MAX_PIXELS) {
            return $file->store($directory, $disk);
        }

        if ($type === IMAGETYPE_GIF && self::isAnimatedGif($realPath)) {
            return $file->store($directory, $disk);
        }

        $source = self::decode($realPath, $type);
        if (! $source instanceof GdImage) {
            return $file->store($directory, $disk);
        }

        $canvas = null;

        try {
            if ($type === IMAGETYPE_JPEG) {
                $source = self::autoOrientJpeg($source, $realPath);
                $width = imagesx($source);
                $height = imagesy($source);
            }

            if (! imageistruecolor($source)) {
                imagepalettetotruecolor($source);
            }
            imagealphablending($source, true);
            imagesavealpha($source, true);

            $scale = min($maxWidth / max(1, $width), $maxHeight / max(1, $height), 1.0);
            $resized = $scale < 1.0;
            $targetWidth = $resized ? max(1, (int) round($width * $scale)) : $width;
            $targetHeight = $resized ? max(1, (int) round($height * $scale)) : $height;

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if (! $canvas instanceof GdImage) {
                return $file->store($directory, $disk);
            }

            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            [$bytes, $ext] = self::encode($canvas, $type, $quality, $convertToWebp);
            if ($bytes === null || $bytes === '') {
                return $file->store($directory, $disk);
            }

            // Jangan memperbesar file WebP yang sudah optimal bila dimensi tidak diperkecil.
            $originalSize = @filesize($realPath);
            if (! $resized && $type === IMAGETYPE_WEBP && $ext === 'webp' && is_int($originalSize) && strlen($bytes) >= $originalSize) {
                return $file->store($directory, $disk);
            }

            $path = ($directory !== '' ? $directory.'/' : '').Str::uuid().'.'.$ext;
            Storage::disk($disk)->put($path, $bytes);

            return $path;
        } finally {
            if ($canvas instanceof GdImage) {
                imagedestroy($canvas);
            }
            if ($source instanceof GdImage) {
                imagedestroy($source);
            }
        }
    }

    private static function decode(string $path, int $type): GdImage|false
    {
        return match ($type) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_GIF => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            default => false,
        };
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private static function encode(GdImage $canvas, int $originalType, int $quality, bool $convertToWebp): array
    {
        $clampedQuality = max(40, min(95, $quality));

        if ($convertToWebp && function_exists('imagewebp')) {
            ob_start();
            $ok = @imagewebp($canvas, null, $clampedQuality);
            $bytes = ob_get_clean();

            if ($ok && is_string($bytes) && $bytes !== '') {
                return [$bytes, 'webp'];
            }
        }

        if ($originalType === IMAGETYPE_JPEG && function_exists('imagejpeg')) {
            ob_start();
            $ok = @imagejpeg($canvas, null, $clampedQuality);
            $bytes = ob_get_clean();

            return [$ok && is_string($bytes) ? $bytes : null, 'jpg'];
        }

        if ($originalType === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            ob_start();
            $ok = @imagewebp($canvas, null, $clampedQuality);
            $bytes = ob_get_clean();

            return [$ok && is_string($bytes) ? $bytes : null, 'webp'];
        }

        if (function_exists('imagepng')) {
            ob_start();
            $ok = @imagepng($canvas, null, 7);
            $bytes = ob_get_clean();

            return [$ok && is_string($bytes) ? $bytes : null, 'png'];
        }

        return [null, 'png'];
    }

    private static function autoOrientJpeg(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    /**
     * Deteksi GIF animasi: file memiliki lebih dari satu Graphic Control Extension block.
     */
    private static function isAnimatedGif(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $frames = 0;

        try {
            while (! feof($handle) && $frames < 2) {
                $chunk = fread($handle, 1024 * 100);
                if (! is_string($chunk) || $chunk === '') {
                    break;
                }
                $frames += preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $chunk);
            }
        } finally {
            fclose($handle);
        }

        return $frames > 1;
    }
}
