<?php

namespace App\Console\Commands;

use App\Services\Media\PdfOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class OptimizePdfs extends Command
{
    protected $signature = 'media:optimize-pdfs
        {--dry-run : Simulasi tanpa mengubah file (default bila --apply tidak diberikan)}
        {--apply : Jalankan optimasi PDF secara nyata}
        {--folder=all : Folder target: all, lesson_documents, atau assignment_submissions}
        {--limit=50 : Maksimum jumlah PDF yang diproses Ghostscript dalam satu kali jalan}
        {--min-size-kb=300 : Lewati file PDF yang lebih kecil dari batas ini (dalam KB)}
        {--keep-originals : Simpan salinan file asli (*.orig) sebelum menimpa}
        {--disk=local : Nama disk Storage target}';

    protected $description = 'Optimasi batch PDF lama (lesson_documents & assignment_submissions) secara bertahap dengan Ghostscript (-dSAFER)';

    private const STATE_FILE = '.pdf-optimizer-state.json';

    /** @var array<int, string> */
    private const ALLOWED_FOLDERS = [
        'lesson_documents',
        'assignment_submissions',
    ];

    public function handle(PdfOptimizer $optimizer): int
    {
        $diskName = (string) $this->option('disk');
        $folderOption = strtolower(trim((string) $this->option('folder')));
        $limit = max(1, (int) $this->option('limit'));
        $minSizeBytes = max(0, (int) $this->option('min-size-kb')) * 1024;
        $apply = (bool) $this->option('apply') && ! (bool) $this->option('dry-run');
        $keepOriginals = (bool) $this->option('keep-originals');

        if ((bool) $this->option('apply') && (bool) $this->option('dry-run')) {
            $this->warn('Kedua flag --dry-run dan --apply diberikan; mode aman --dry-run diprioritaskan.');
        }

        $folders = $this->resolveFolders($folderOption);
        if ($folders === null) {
            $this->error("Nilai --folder tidak valid: {$folderOption}. Gunakan: all, lesson_documents, atau assignment_submissions.");

            return self::FAILURE;
        }

        $modeLabel = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info(sprintf(
            'Mode: %s | Disk: %s | Folder: %s | Limit: %d | Min size: %d KB%s',
            $modeLabel,
            $diskName,
            implode(',', $folders),
            $limit,
            (int) $this->option('min-size-kb'),
            $keepOriginals ? ' | Keep originals: YA' : '',
        ));

        $storage = Storage::disk($diskName);
        $state = $this->loadState($storage);
        $candidates = $this->collectSortedCandidates($storage, $folders);

        $stats = [
            'scanned' => 0,
            'processed' => 0,
            'optimized' => 0,
            'skipped' => 0,
            'failed' => 0,
            'bytes_before' => 0,
            'bytes_after' => 0,
            'skip_reasons' => [],
        ];

        $stateDirty = false;

        foreach ($candidates as $item) {
            $path = $item['path'];
            $size = $item['size'];
            $mtime = $item['mtime'];
            $stats['scanned']++;

            if ($optimizer->isProtectedPath($path)) {
                $this->recordSkip($stats, 'protected_folder');

                continue;
            }

            if ($size < $minSizeBytes) {
                $this->recordSkip($stats, 'below_min_size');

                continue;
            }

            if ($this->isAlreadyProcessed($state, $path, $size, $mtime)) {
                $this->recordSkip($stats, 'already_processed');

                continue;
            }

            if ($stats['processed'] >= $limit) {
                $this->recordSkip($stats, 'limit_reached');

                continue;
            }

            $stats['processed']++;
            $result = $optimizer->optimizeStorageFile($diskName, $path, $apply, $keepOriginals);

            if ($result['status'] === 'optimized') {
                $stats['optimized']++;
                $stats['bytes_before'] += $result['original_size'];
                $stats['bytes_after'] += $result['optimized_size'];

                $this->line(sprintf(
                    '[%s] %s (%s -> %s, -%.1f%%)',
                    $apply ? 'OK' : 'DRY-RUN',
                    $path,
                    $this->formatBytes($result['original_size']),
                    $this->formatBytes($result['optimized_size']),
                    $result['saved_percent'],
                ));

                if ($apply) {
                    $abs = $storage->path($path);
                    clearstatcache(true, $abs);
                    $state[$path] = [
                        'size' => (int) (@filesize($abs) ?: $result['optimized_size']),
                        'mtime' => (int) (@filemtime($abs) ?: time()),
                        'status' => 'optimized',
                    ];
                    $stateDirty = true;
                }

                continue;
            }

            if ($result['status'] === 'skipped') {
                $reason = (string) ($result['reason'] ?? 'skipped');
                $this->recordSkip($stats, $reason);

                if ($apply && $reason === 'insufficient_savings') {
                    $state[$path] = [
                        'size' => $size,
                        'mtime' => $mtime,
                        'status' => 'insufficient_savings',
                    ];
                    $stateDirty = true;
                }

                continue;
            }

            $stats['failed']++;
            $this->warn(sprintf('[GAGAL] %s (%s)', $path, (string) ($result['reason'] ?? 'unknown')));
        }

        if ($apply && $stateDirty) {
            $this->saveState($storage, $state);
        }

        $this->renderSummary($stats, $apply);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>|null
     */
    private function resolveFolders(string $folderOption): ?array
    {
        if ($folderOption === 'all') {
            return self::ALLOWED_FOLDERS;
        }

        if (in_array($folderOption, self::ALLOWED_FOLDERS, true)) {
            return [$folderOption];
        }

        return null;
    }

    /**
     * Kumpulkan PDF target lalu urutkan dari ukuran terbesar agar penghematan maksimal per batch.
     *
     * @param  array<int, string>  $folders
     * @return array<int, array{path: string, size: int, mtime: int}>
     */
    private function collectSortedCandidates($storage, array $folders): array
    {
        $items = [];

        foreach ($folders as $folder) {
            if (! $storage->directoryExists($folder)) {
                continue;
            }

            foreach ($storage->allFiles($folder) as $path) {
                if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
                    continue;
                }

                $abs = $storage->path($path);
                $items[] = [
                    'path' => $path,
                    'size' => (int) (@filesize($abs) ?: 0),
                    'mtime' => (int) (@filemtime($abs) ?: 0),
                ];
            }
        }

        usort($items, fn (array $a, array $b) => $b['size'] <=> $a['size'] ?: strcmp($a['path'], $b['path']));

        return $items;
    }

    /**
     * @return array<string, array{size: int, mtime: int, status: string}>
     */
    private function loadState($storage): array
    {
        if (! $storage->exists(self::STATE_FILE)) {
            return [];
        }

        $decoded = json_decode((string) $storage->get(self::STATE_FILE), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, array{size: int, mtime: int, status: string}>  $state
     */
    private function saveState($storage, array $state): void
    {
        $encoded = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded)) {
            $storage->put(self::STATE_FILE, $encoded);
        }
    }

    /**
     * @param  array<string, array{size: int, mtime: int, status: string}>  $state
     */
    private function isAlreadyProcessed(array $state, string $path, int $size, int $mtime): bool
    {
        $entry = $state[$path] ?? null;
        if (! is_array($entry)) {
            return false;
        }

        return ($entry['size'] ?? null) === $size && ($entry['mtime'] ?? null) === $mtime;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function recordSkip(array &$stats, string $reason): void
    {
        $stats['skipped']++;
        $stats['skip_reasons'][$reason] = ($stats['skip_reasons'][$reason] ?? 0) + 1;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function renderSummary(array $stats, bool $apply): void
    {
        $savedBytes = max(0, $stats['bytes_before'] - $stats['bytes_after']);
        $savedMb = $savedBytes / 1048576;
        $savedPct = $stats['bytes_before'] > 0
            ? ($savedBytes / $stats['bytes_before']) * 100.0
            : 0.0;

        $this->newLine();
        $this->info('=== Ringkasan Optimasi PDF ('.($apply ? 'APPLY' : 'DRY-RUN').') ===');
        $this->line(sprintf('Total dipindai   : %d', $stats['scanned']));
        $this->line(sprintf('Diproses GS      : %d', $stats['processed']));
        $this->line(sprintf('Dioptimasi       : %d', $stats['optimized']));
        $this->line(sprintf('Dilewati         : %d', $stats['skipped']));
        $this->line(sprintf('Gagal            : %d', $stats['failed']));
        $this->line(sprintf(
            'Penghematan      : %.2f MB (%.1f%%) [%s -> %s]',
            $savedMb,
            $savedPct,
            $this->formatBytes($stats['bytes_before']),
            $this->formatBytes($stats['bytes_after']),
        ));

        if ($stats['skip_reasons'] !== []) {
            ksort($stats['skip_reasons']);
            $parts = [];
            foreach ($stats['skip_reasons'] as $reason => $cnt) {
                $parts[] = "{$reason}={$cnt}";
            }
            $this->line('Rincian dilewati : '.implode(', ', $parts));
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return sprintf('%.2f MB', $bytes / 1048576);
        }
        if ($bytes >= 1024) {
            return sprintf('%.1f KB', $bytes / 1024);
        }

        return $bytes.' B';
    }
}
