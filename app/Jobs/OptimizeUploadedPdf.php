<?php

namespace App\Jobs;

use App\Services\Media\PdfOptimizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengoptimasi file PDF yang baru diunggah secara asinkron di background queue
 * agar request upload siswa/instruktur tidak terblokir dan tidak pernah gagal
 * bila Ghostscript tidak tersedia atau file PDF tidak dapat dikompresi.
 */
class OptimizeUploadedPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(
        public readonly string $disk,
        public readonly string $path,
    ) {}

    public function handle(PdfOptimizer $optimizer): void
    {
        if (strtolower(pathinfo($this->path, PATHINFO_EXTENSION)) !== 'pdf') {
            return;
        }

        if ($optimizer->isProtectedPath($this->path)) {
            return;
        }

        try {
            $optimizer->optimizeStorageFile($this->disk, $this->path, apply: true, keepOriginals: false);
        } catch (Throwable $e) {
            Log::warning('OptimizeUploadedPdf: gagal memproses file.', [
                'disk' => $this->disk,
                'path' => $this->path,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
