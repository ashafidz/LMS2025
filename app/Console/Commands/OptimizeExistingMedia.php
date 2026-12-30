<?php

namespace App\Console\Commands;

use App\Services\Media\ImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class OptimizeExistingMedia extends Command
{
    protected $signature = 'media:optimize-existing
        {--dry-run : Simulasi tanpa mengubah file atau database (default bila --apply tidak diberikan)}
        {--apply : Jalankan konversi file dan pembaruan referensi database secara nyata}
        {--keep-originals : Pertahankan file lama di disk setelah file WebP baru dibuat dan DB diperbarui}
        {--disk=public : Nama disk Storage target}';

    protected $description = 'Optimasi batch gambar lama di storage ke WebP dan perbarui seluruh referensi database secara aman dan idempoten';

    /**
     * Dimensi maksimum per kategori folder target (selaras dengan ImageOptimizer saat upload).
     *
     * @var array<string, array{max_width: int, max_height: int, quality: int}>
     */
    private const CATEGORY_TARGETS = [
        'thumbnails' => ['max_width' => 1600, 'max_height' => 1200, 'quality' => ImageOptimizer::DEFAULT_QUALITY],
        'assessment-images' => ['max_width' => ImageOptimizer::DEFAULT_MAX_WIDTH, 'max_height' => ImageOptimizer::DEFAULT_MAX_HEIGHT, 'quality' => ImageOptimizer::DEFAULT_QUALITY],
        'question-images' => ['max_width' => ImageOptimizer::DEFAULT_MAX_WIDTH, 'max_height' => ImageOptimizer::DEFAULT_MAX_HEIGHT, 'quality' => ImageOptimizer::DEFAULT_QUALITY],
        'badge-icons' => ['max_width' => ImageOptimizer::AVATAR_MAX_DIMENSION, 'max_height' => ImageOptimizer::AVATAR_MAX_DIMENSION, 'quality' => ImageOptimizer::DEFAULT_QUALITY],
        'profile-pictures' => ['max_width' => ImageOptimizer::AVATAR_MAX_DIMENSION, 'max_height' => ImageOptimizer::AVATAR_MAX_DIMENSION, 'quality' => ImageOptimizer::DEFAULT_QUALITY],
    ];

    /**
     * Folder yang sengaja dilewati karena dipakai DomPDF atau tidak boleh dikonversi ke WebP.
     *
     * @var array<string, string>
     */
    private const EXCLUDED_FOLDERS = [
        'logos' => 'site_logo_dompdf',
        'certificate-templates' => 'certificate_template_dompdf',
    ];

    /** @var array<int, string> */
    private const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'];

    /**
     * Kolom DB yang menyimpan path relatif file secara langsung.
     *
     * @var array<int, array{table: string, column: string}>
     */
    private const DIRECT_PATH_COLUMNS = [
        ['table' => 'courses', 'column' => 'thumbnail_url'],
        ['table' => 'badges', 'column' => 'icon_path'],
        ['table' => 'assessment_bundles', 'column' => 'image_path'],
        ['table' => 'users', 'column' => 'profile_picture_url'],
    ];

    /**
     * Kolom DB JSON yang dapat menyimpan path/URL gambar di dalam struktur nested.
     *
     * @var array<int, array{table: string, column: string}>
     */
    private const JSON_COLUMNS = [
        ['table' => 'assessment_bundles', 'column' => 'pool'],
        ['table' => 'assessment_bundles', 'column' => 'layout'],
        ['table' => 'assessment_bundles', 'column' => 'settings'],
        ['table' => 'assessment_items', 'column' => 'options'],
        ['table' => 'assessment_items', 'column' => 'answer'],
    ];

    /**
     * Kolom DB HTML / rich text yang dapat memuat tag <img src="...">.
     *
     * @var array<int, array{table: string, column: string}>
     */
    private const HTML_COLUMNS = [
        ['table' => 'questions', 'column' => 'question_text'],
        ['table' => 'questions', 'column' => 'explanation'],
        ['table' => 'question_options', 'column' => 'option_text'],
        ['table' => 'lesson_articles', 'column' => 'content'],
        ['table' => 'lesson_assignments', 'column' => 'instructions'],
        ['table' => 'assessment_bundles', 'column' => 'instructions'],
        ['table' => 'assessment_bundles', 'column' => 'passage'],
        ['table' => 'assessment_items', 'column' => 'prompt'],
        ['table' => 'assessment_items', 'column' => 'explanation'],
        ['table' => 'courses', 'column' => 'description'],
        ['table' => 'quizzes', 'column' => 'description'],
        ['table' => 'assessments', 'column' => 'description'],
    ];

    public function handle(): int
    {
        $diskName = (string) $this->option('disk');
        $apply = (bool) $this->option('apply') && ! (bool) $this->option('dry-run');
        $keepOriginals = (bool) $this->option('keep-originals');

        if ((bool) $this->option('apply') && (bool) $this->option('dry-run')) {
            $this->warn('Kedua flag --dry-run dan --apply diberikan; mode aman --dry-run diprioritaskan.');
        }

        $modeLabel = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("Mode: {$modeLabel} | Disk: {$diskName}".($keepOriginals ? ' | Keep originals: YA' : ''));

        $storage = Storage::disk($diskName);
        $siteLogoPaths = $this->loadSiteLogoPaths();

        $stats = [
            'scanned' => 0,
            'optimized' => 0,
            'skipped' => 0,
            'failed' => 0,
            'db_updates' => 0,
            'bytes_before' => 0,
            'bytes_after' => 0,
            'skip_reasons' => [],
        ];

        $diskFiles = $this->collectCandidateFiles($storage);

        foreach ($diskFiles as $path) {
            $stats['scanned']++;
            $topDir = $this->topDirectory($path);

            if (isset(self::EXCLUDED_FOLDERS[$topDir])) {
                $this->recordSkip($stats, self::EXCLUDED_FOLDERS[$topDir]);

                continue;
            }

            if (isset($siteLogoPaths[$path])) {
                $this->recordSkip($stats, 'site_logo_dompdf');

                continue;
            }

            $category = self::CATEGORY_TARGETS[$topDir] ?? null;
            if ($category === null) {
                $this->recordSkip($stats, 'unmanaged_folder');

                continue;
            }

            $absolutePath = $storage->path($path);
            $result = ImageOptimizer::optimizeExisting(
                $absolutePath,
                $category['max_width'],
                $category['max_height'],
                $category['quality'],
                true,
            );

            if ($result['status'] === 'skipped') {
                $this->recordSkip($stats, (string) ($result['reason'] ?? 'skipped'));

                continue;
            }

            if ($result['status'] === 'failed') {
                $stats['failed']++;
                $this->warn("[GAGAL] {$path} ({$result['reason']})");

                continue;
            }

            $bytes = (string) $result['bytes'];
            $targetExt = (string) ($result['extension'] ?? 'webp');
            $newPath = $this->resolveTargetPath($storage, $path, $targetExt, $keepOriginals);

            if (! $apply) {
                $dbAffected = $newPath !== $path ? $this->countDatabaseReferences($path) : 0;
                $stats['optimized']++;
                $stats['db_updates'] += $dbAffected;
                $stats['bytes_before'] += $result['original_size'];
                $stats['bytes_after'] += $result['optimized_size'];
                $this->line(sprintf(
                    '[DRY-RUN] %s -> %s (%s -> %s, DB refs: %d)',
                    $path,
                    $newPath,
                    $this->formatBytes($result['original_size']),
                    $this->formatBytes($result['optimized_size']),
                    $dbAffected,
                ));

                continue;
            }

            try {
                $dbAffected = $this->applyOptimization($storage, $path, $newPath, $bytes, $keepOriginals);
                $stats['optimized']++;
                $stats['db_updates'] += $dbAffected;
                $stats['bytes_before'] += $result['original_size'];
                $stats['bytes_after'] += $result['optimized_size'];
                $this->line(sprintf(
                    '[OK] %s -> %s (%s -> %s, DB refs: %d)',
                    $path,
                    $newPath,
                    $this->formatBytes($result['original_size']),
                    $this->formatBytes($result['optimized_size']),
                    $dbAffected,
                ));
            } catch (Throwable $e) {
                $stats['failed']++;
                $this->error("[GAGAL] {$path}: {$e->getMessage()}");
            }
        }

        // Hitung referensi DB yang menunjuk ke file lokal yang tidak ada di disk (dilaporkan sebagai skipped, tidak disentuh).
        $missingRefs = $this->countMissingDirectReferences($storage);
        if ($missingRefs > 0) {
            $stats['scanned'] += $missingRefs;
            $stats['skipped'] += $missingRefs;
            $stats['skip_reasons']['missing_file'] = ($stats['skip_reasons']['missing_file'] ?? 0) + $missingRefs;
        }

        $this->renderSummary($stats, $apply);

        return self::SUCCESS;
    }

    /**
     * Kumpulkan semua file gambar dari folder target dan folder yang dikecualikan agar terlaporkan rapi.
     *
     * @return array<int, string>
     */
    private function collectCandidateFiles($storage): array
    {
        $folders = array_merge(array_keys(self::CATEGORY_TARGETS), array_keys(self::EXCLUDED_FOLDERS));
        $files = [];

        foreach ($folders as $folder) {
            if (! $storage->directoryExists($folder)) {
                continue;
            }

            foreach ($storage->allFiles($folder) as $filePath) {
                $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                if (in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                    $files[] = $filePath;
                }
            }
        }

        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * @return array<string, bool>
     */
    private function loadSiteLogoPaths(): array
    {
        if (! Schema::hasTable('site_settings') || ! Schema::hasColumn('site_settings', 'logo_path')) {
            return [];
        }

        $paths = DB::table('site_settings')
            ->whereNotNull('logo_path')
            ->where('logo_path', '!=', '')
            ->pluck('logo_path')
            ->map(fn ($p) => ltrim((string) $p, '/'))
            ->all();

        return array_fill_keys($paths, true);
    }

    private function resolveTargetPath($storage, string $oldPath, string $targetExt, bool $keepOriginals): string
    {
        $dir = pathinfo($oldPath, PATHINFO_DIRNAME);
        $name = pathinfo($oldPath, PATHINFO_FILENAME);
        $prefix = ($dir !== '' && $dir !== '.') ? $dir.'/' : '';
        $candidate = $prefix.$name.'.'.$targetExt;

        if ($candidate === $oldPath) {
            if (! $keepOriginals) {
                return $oldPath;
            }

            return $prefix.$name.'-opt-'.Str::lower(Str::random(6)).'.'.$targetExt;
        }

        if (! $storage->exists($candidate)) {
            return $candidate;
        }

        return $prefix.$name.'-'.Str::lower(Str::random(6)).'.'.$targetExt;
    }

    private function applyOptimization(
        $storage,
        string $oldPath,
        string $newPath,
        string $bytes,
        bool $keepOriginals,
    ): int {
        $expectedSize = strlen($bytes);
        $replacingInPlace = $newPath === $oldPath;
        $writePath = $replacingInPlace ? $oldPath.'.tmp.'.Str::lower(Str::random(8)) : $newPath;

        $written = $storage->put($writePath, $bytes);
        if (! $written || ! $storage->exists($writePath) || $storage->size($writePath) !== $expectedSize) {
            if ($storage->exists($writePath)) {
                $storage->delete($writePath);
            }

            throw new \RuntimeException('Verifikasi penulisan file WebP gagal.');
        }

        if ($replacingInPlace) {
            $oldAbs = $storage->path($oldPath);
            $tmpAbs = $storage->path($writePath);
            if (! @rename($tmpAbs, $oldAbs)) {
                $storage->delete($writePath);
                throw new \RuntimeException('Gagal mengganti file WebP secara atomik.');
            }

            return 0;
        }

        try {
            $dbAffected = DB::transaction(fn () => $this->replaceDatabaseReferences($oldPath, $newPath));
        } catch (Throwable $e) {
            if ($storage->exists($newPath)) {
                $storage->delete($newPath);
            }

            throw $e;
        }

        if (! $keepOriginals && $storage->exists($oldPath)) {
            $storage->delete($oldPath);
        }

        return $dbAffected;
    }

    private function countDatabaseReferences(string $oldPath): int
    {
        $count = 0;

        foreach (self::DIRECT_PATH_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $count += DB::table($target['table'])
                ->whereIn($target['column'], $this->directVariants($oldPath))
                ->count();
        }

        foreach (self::JSON_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $basename = basename($oldPath);
            $rows = DB::table($target['table'])
                ->select(['id', $target['column']])
                ->whereNotNull($target['column'])
                ->where($target['column'], 'like', '%'.$basename.'%')
                ->get();

            foreach ($rows as $row) {
                $raw = (string) $row->{$target['column']};
                [$changed] = $this->replaceInJsonString($raw, $oldPath, $oldPath.'.probe');
                if ($changed) {
                    $count++;
                }
            }
        }

        foreach (self::HTML_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $basename = basename($oldPath);
            $rows = DB::table($target['table'])
                ->select(['id', $target['column']])
                ->whereNotNull($target['column'])
                ->where($target['column'], 'like', '%'.$basename.'%')
                ->get();

            foreach ($rows as $row) {
                $raw = (string) $row->{$target['column']};
                [$changed] = $this->replaceInHtmlString($raw, $oldPath, $oldPath.'.probe');
                if ($changed) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function replaceDatabaseReferences(string $oldPath, string $newPath): int
    {
        $updated = 0;

        foreach (self::DIRECT_PATH_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $variants = $this->directVariantMap($oldPath, $newPath);
            foreach ($variants as $from => $to) {
                $updated += DB::table($target['table'])
                    ->where($target['column'], $from)
                    ->update([$target['column'] => $to]);
            }
        }

        foreach (self::JSON_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $basename = basename($oldPath);
            $rows = DB::table($target['table'])
                ->select(['id', $target['column']])
                ->whereNotNull($target['column'])
                ->where($target['column'], 'like', '%'.$basename.'%')
                ->get();

            foreach ($rows as $row) {
                $raw = (string) $row->{$target['column']};
                [$changed, $next] = $this->replaceInJsonString($raw, $oldPath, $newPath);
                if ($changed) {
                    DB::table($target['table'])
                        ->where('id', $row->id)
                        ->update([$target['column'] => $next]);
                    $updated++;
                }
            }
        }

        foreach (self::HTML_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $basename = basename($oldPath);
            $rows = DB::table($target['table'])
                ->select(['id', $target['column']])
                ->whereNotNull($target['column'])
                ->where($target['column'], 'like', '%'.$basename.'%')
                ->get();

            foreach ($rows as $row) {
                $raw = (string) $row->{$target['column']};
                [$changed, $next] = $this->replaceInHtmlString($raw, $oldPath, $newPath);
                if ($changed) {
                    DB::table($target['table'])
                        ->where('id', $row->id)
                        ->update([$target['column'] => $next]);
                    $updated++;
                }
            }
        }

        return $updated;
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function replaceInJsonString(string $raw, string $oldPath, string $newPath): array
    {
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [false, $raw];
        }

        $changed = false;
        $updated = $this->replaceRecursive($decoded, $oldPath, $newPath, $changed);
        if (! $changed) {
            return [false, $raw];
        }

        $encoded = json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return [false, $raw];
        }

        return [true, $encoded];
    }

    private function replaceRecursive(mixed $value, string $oldPath, string $newPath, bool &$changed): mixed
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->replaceRecursive($v, $oldPath, $newPath, $changed);
            }

            return $value;
        }

        if (! is_string($value) || $value === '') {
            return $value;
        }

        $variants = $this->directVariantMap($oldPath, $newPath);
        if (isset($variants[$value])) {
            $changed = true;

            return $variants[$value];
        }

        // URL penuh atau path /storage/... di dalam string JSON (termasuk HTML di dalam JSON)
        $pattern = '~((?:^|[/\'"\s])storage/)'.preg_quote($oldPath, '~').'(?=[?#"\\\'\s]|$)~';
        $next = preg_replace($pattern, '$1'.$newPath, $value);
        if (is_string($next) && $next !== $value) {
            $changed = true;

            return $next;
        }

        return $value;
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function replaceInHtmlString(string $raw, string $oldPath, string $newPath): array
    {
        $escaped = preg_quote($oldPath, '~');
        $pattern = '~(\bsrc\s*=\s*(["\'])(?:[^"\']*?/)?storage/)'.$escaped.'(?=[?#]|\2)~i';
        $next = preg_replace($pattern, '$1'.$newPath, $raw);

        if (! is_string($next) || $next === $raw) {
            return [false, $raw];
        }

        return [true, $next];
    }

    /**
     * @return array<int, string>
     */
    private function directVariants(string $path): array
    {
        return [
            $path,
            '/'.$path,
            'storage/'.$path,
            '/storage/'.$path,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function directVariantMap(string $oldPath, string $newPath): array
    {
        return [
            $oldPath => $newPath,
            '/'.$oldPath => '/'.$newPath,
            'storage/'.$oldPath => 'storage/'.$newPath,
            '/storage/'.$oldPath => '/storage/'.$newPath,
        ];
    }

    private function countMissingDirectReferences($storage): int
    {
        $missing = [];
        $managedPrefixes = array_keys(self::CATEGORY_TARGETS);

        foreach (self::DIRECT_PATH_COLUMNS as $target) {
            if (! Schema::hasTable($target['table']) || ! Schema::hasColumn($target['table'], $target['column'])) {
                continue;
            }

            $paths = DB::table($target['table'])
                ->whereNotNull($target['column'])
                ->where($target['column'], '!=', '')
                ->distinct()
                ->pluck($target['column']);

            foreach ($paths as $raw) {
                $normalized = $this->normalizeLocalPath((string) $raw);
                if ($normalized === null) {
                    continue;
                }

                $topDir = $this->topDirectory($normalized);
                if (! in_array($topDir, $managedPrefixes, true)) {
                    continue;
                }

                if (! $storage->exists($normalized)) {
                    $missing[$normalized] = true;
                }
            }
        }

        return count($missing);
    }

    private function normalizeLocalPath(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return null;
        }

        $trimmed = ltrim($trimmed, '/');
        if (str_starts_with($trimmed, 'storage/')) {
            $trimmed = substr($trimmed, strlen('storage/'));
        }

        return $trimmed !== '' ? $trimmed : null;
    }

    private function topDirectory(string $path): string
    {
        $parts = explode('/', ltrim($path, '/'));

        return count($parts) > 1 ? $parts[0] : '';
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
            ? ($savedBytes / $stats['bytes_before']) * 100
            : 0.0;

        $this->newLine();
        $this->info('=== Ringkasan Optimasi Media ('.($apply ? 'APPLY' : 'DRY-RUN').') ===');
        $this->line(sprintf('Total dipindai   : %d', $stats['scanned']));
        $this->line(sprintf('Dioptimasi       : %d', $stats['optimized']));
        $this->line(sprintf('Dilewati         : %d', $stats['skipped']));
        $this->line(sprintf('Gagal            : %d', $stats['failed']));
        $this->line(sprintf('Referensi DB     : %d', $stats['db_updates']));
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
