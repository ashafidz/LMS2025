<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Layanan optimasi PDF berbasis Ghostscript (-dSAFER) dengan timeout ketat,
 * penulisan file temporer, verifikasi header %PDF-, syarat hemat minimum,
 * dan atomic replace agar file asli tidak pernah rusak atau hilang.
 */
class PdfOptimizer
{
    public const DEFAULT_TIMEOUT = 60;

    public const DEFAULT_MIN_SAVINGS_PERCENT = 5.0;

    public const DEFAULT_PDF_SETTINGS = '/ebook';

    /** @var array<int, string> */
    private const PROTECTED_FOLDERS = [
        'certificates',
    ];

    private string $gsBinary;

    private int $timeout;

    private float $minSavingsPercent;

    private string $pdfSettings;

    public function __construct(
        ?string $gsBinary = null,
        ?int $timeout = null,
        ?float $minSavingsPercent = null,
        ?string $pdfSettings = null,
    ) {
        $this->gsBinary = $gsBinary ?? (string) config('filesystems.pdf_optimizer.gs_binary', '/usr/bin/gs');
        $this->timeout = max(5, $timeout ?? (int) config('filesystems.pdf_optimizer.timeout', self::DEFAULT_TIMEOUT));
        $this->minSavingsPercent = max(0.0, $minSavingsPercent ?? (float) config('filesystems.pdf_optimizer.min_savings_percent', self::DEFAULT_MIN_SAVINGS_PERCENT));
        $this->pdfSettings = $pdfSettings ?? (string) config('filesystems.pdf_optimizer.pdf_settings', self::DEFAULT_PDF_SETTINGS);
    }

    /**
     * Cek apakah path relatif berada di folder yang dilindungi (mis. certificates).
     */
    public function isProtectedPath(string $relativePath): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        $segments = explode('/', $normalized);

        foreach (self::PROTECTED_FOLDERS as $folder) {
            if (($segments[0] ?? '') === $folder || (($segments[0] ?? '') === 'private' && ($segments[1] ?? '') === $folder)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bangun array argumen Ghostscript yang aman (tanpa interpolasi shell).
     *
     * @return array<int, string>
     */
    public function buildCommand(string $inputPath, string $outputPath): array
    {
        return [
            $this->gsBinary,
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS='.$this->pdfSettings,
            '-dNOPAUSE',
            '-dQUIET',
            '-dBATCH',
            '-dSAFER',
            '-sOutputFile='.$outputPath,
            $inputPath,
        ];
    }

    public function isAvailable(): bool
    {
        return $this->gsBinary !== '' && is_file($this->gsBinary) && is_executable($this->gsBinary);
    }

    /**
     * Optimasi file PDF pada disk Laravel Storage.
     *
     * @return array{
     *     status: 'optimized'|'skipped'|'failed',
     *     reason: ?string,
     *     applied: bool,
     *     original_size: int,
     *     optimized_size: int,
     *     saved_bytes: int,
     *     saved_percent: float
     * }
     */
    public function optimizeStorageFile(
        string $disk,
        string $relativePath,
        bool $apply = true,
        bool $keepOriginals = false,
    ): array {
        if ($this->isProtectedPath($relativePath)) {
            return $this->result('skipped', 'protected_folder', false, 0, 0);
        }

        if (strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)) !== 'pdf') {
            return $this->result('skipped', 'not_pdf', false, 0, 0);
        }

        $storage = Storage::disk($disk);
        if (! $storage->exists($relativePath)) {
            return $this->result('skipped', 'file_missing', false, 0, 0);
        }

        return $this->optimizeFile($storage->path($relativePath), $apply, $keepOriginals);
    }

    /**
     * Optimasi file PDF di path absolut.
     * Bila $apply=false (dry-run), file temporer dihapus dan file asli tidak diubah.
     *
     * @return array{
     *     status: 'optimized'|'skipped'|'failed',
     *     reason: ?string,
     *     applied: bool,
     *     original_size: int,
     *     optimized_size: int,
     *     saved_bytes: int,
     *     saved_percent: float
     * }
     */
    public function optimizeFile(
        string $absolutePath,
        bool $apply = true,
        bool $keepOriginals = false,
    ): array {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return $this->result('failed', 'file_missing', false, 0, 0);
        }

        $originalSize = (int) (@filesize($absolutePath) ?: 0);
        if ($originalSize <= 0 || ! $this->hasPdfHeader($absolutePath)) {
            return $this->result('failed', 'invalid_input_pdf', false, $originalSize, $originalSize);
        }

        if (! $this->isAvailable()) {
            Log::warning('PdfOptimizer: Ghostscript binary tidak tersedia atau tidak executable.', [
                'gs_binary' => $this->gsBinary,
            ]);

            return $this->result('skipped', 'gs_unavailable', false, $originalSize, $originalSize);
        }

        $dir = dirname($absolutePath);
        $tmpOutput = $dir.DIRECTORY_SEPARATOR.basename($absolutePath).'.gs-tmp-'.Str::lower(Str::random(8)).'.pdf';

        try {
            $process = new Process($this->buildCommand($absolutePath, $tmpOutput));
            $process->setTimeout($this->timeout);
            $process->run();

            if (! $process->isSuccessful()) {
                $this->cleanupTemp($tmpOutput);
                $stderr = trim(Str::limit($process->getErrorOutput(), 200));
                Log::warning('PdfOptimizer: Ghostscript gagal memproses PDF.', [
                    'file' => basename($absolutePath),
                    'exit_code' => $process->getExitCode(),
                    'error' => $stderr,
                ]);

                return $this->result('failed', 'gs_failed', false, $originalSize, $originalSize);
            }

            if (! is_file($tmpOutput)) {
                return $this->result('failed', 'invalid_output', false, $originalSize, $originalSize);
            }

            $optimizedSize = (int) (@filesize($tmpOutput) ?: 0);
            if ($optimizedSize <= 0 || ! $this->hasPdfHeader($tmpOutput)) {
                $this->cleanupTemp($tmpOutput);
                Log::warning('PdfOptimizer: Output Ghostscript tidak valid (%PDF- tidak ditemukan atau kosong).', [
                    'file' => basename($absolutePath),
                ]);

                return $this->result('failed', 'invalid_output', false, $originalSize, $originalSize);
            }

            $savedBytes = $originalSize - $optimizedSize;
            $savedPercent = ($savedBytes / $originalSize) * 100.0;

            if ($optimizedSize >= $originalSize || $savedPercent < $this->minSavingsPercent) {
                $this->cleanupTemp($tmpOutput);

                return $this->result('skipped', 'insufficient_savings', false, $originalSize, $optimizedSize);
            }

            if (! $apply) {
                $this->cleanupTemp($tmpOutput);

                return $this->result('optimized', null, false, $originalSize, $optimizedSize);
            }

            if ($keepOriginals) {
                $backupPath = $absolutePath.'.orig';
                if (! is_file($backupPath) && ! @copy($absolutePath, $backupPath)) {
                    $this->cleanupTemp($tmpOutput);
                    Log::warning('PdfOptimizer: Gagal membuat salinan .orig sebelum replace.', [
                        'file' => basename($absolutePath),
                    ]);

                    return $this->result('failed', 'backup_failed', false, $originalSize, $originalSize);
                }
            }

            if (! @rename($tmpOutput, $absolutePath)) {
                $this->cleanupTemp($tmpOutput);
                Log::warning('PdfOptimizer: Gagal mengganti file PDF secara atomik.', [
                    'file' => basename($absolutePath),
                ]);

                return $this->result('failed', 'replace_failed', false, $originalSize, $originalSize);
            }

            return $this->result('optimized', null, true, $originalSize, $optimizedSize);
        } catch (ProcessTimedOutException) {
            $this->cleanupTemp($tmpOutput);
            Log::warning('PdfOptimizer: Ghostscript timeout saat memproses PDF.', [
                'file' => basename($absolutePath),
                'timeout' => $this->timeout,
            ]);

            return $this->result('failed', 'timeout', false, $originalSize, $originalSize);
        } catch (Throwable $e) {
            $this->cleanupTemp($tmpOutput);
            Log::warning('PdfOptimizer: Kesalahan tak terduga saat memproses PDF.', [
                'file' => basename($absolutePath),
                'message' => Str::limit($e->getMessage(), 200),
            ]);

            return $this->result('failed', 'process_error', false, $originalSize, $originalSize);
        }
    }

    private function hasPdfHeader(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $header = fread($handle, 5);
        } finally {
            fclose($handle);
        }

        return $header === '%PDF-';
    }

    private function cleanupTemp(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  'optimized'|'skipped'|'failed'  $status
     * @return array{
     *     status: 'optimized'|'skipped'|'failed',
     *     reason: ?string,
     *     applied: bool,
     *     original_size: int,
     *     optimized_size: int,
     *     saved_bytes: int,
     *     saved_percent: float
     * }
     */
    private function result(
        string $status,
        ?string $reason,
        bool $applied,
        int $originalSize,
        int $optimizedSize,
    ): array {
        $savedBytes = max(0, $originalSize - $optimizedSize);
        $savedPercent = $originalSize > 0 ? round(($savedBytes / $originalSize) * 100.0, 2) : 0.0;

        return [
            'status' => $status,
            'reason' => $reason,
            'applied' => $applied,
            'original_size' => $originalSize,
            'optimized_size' => $optimizedSize,
            'saved_bytes' => $savedBytes,
            'saved_percent' => $savedPercent,
        ];
    }
}
