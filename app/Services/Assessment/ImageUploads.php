<?php

namespace App\Services\Assessment;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Unggah gambar sementara untuk bundle Assessment agar tidak hilang saat validasi form gagal.
 * File sementara disimpan privat di disk local dengan token terikat ke user; dipindahkan ke disk public saat disimpan.
 */
class ImageUploads
{
    public const DISK = 'local';

    public const PUBLIC_DISK = 'public';

    public const TMP_DIR = 'assessment-image-tmp';

    public const PUBLIC_DIR = 'assessment-images';

    public const TTL_SECONDS = 7200;

    public const MAX_KB = 2048;

    public static function storeStaged(int $userId, UploadedFile $file): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            $ext = 'png';
        }

        $filename = Str::uuid().'.'.$ext;
        $path = $file->storeAs(self::TMP_DIR.'/'.$userId, $filename, self::DISK);

        return self::issueToken($userId, $path, $file->getClientOriginalName());
    }

    /**
     * Token sekali pakai yang menunjuk file gambar sementara, terikat ke user pengunggah.
     */
    public static function issueToken(int $userId, string $path, ?string $name = null): string
    {
        $token = Str::random(40);
        Cache::put(self::tokenKey($token), [
            'user_id' => $userId,
            'path' => $path,
            'name' => $name,
        ], self::TTL_SECONDS);

        return $token;
    }

    /**
     * Meta gambar sementara dari token, hanya bila token milik user ini dan filenya masih ada.
     *
     * @return array{path: string, name: ?string}|null
     */
    public static function metaForToken(int $userId, ?string $token): ?array
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        $data = Cache::get(self::tokenKey($token));
        if (! is_array($data) || (int) ($data['user_id'] ?? 0) !== $userId || empty($data['path'])) {
            return null;
        }

        if (! Storage::disk(self::DISK)->exists($data['path'])) {
            return null;
        }

        return [
            'path' => (string) $data['path'],
            'name' => isset($data['name']) && is_string($data['name']) && $data['name'] !== '' ? $data['name'] : null,
        ];
    }

    /**
     * Path gambar sementara dari token, hanya bila token milik user ini dan filenya masih ada.
     */
    public static function pathForToken(int $userId, ?string $token): ?string
    {
        return self::metaForToken($userId, $token)['path'] ?? null;
    }

    /**
     * Pindahkan gambar sementara ke disk public saat bundle disimpan dan hapus tokennya.
     */
    public static function promoteToPublic(int $userId, string $token): ?string
    {
        $stagedPath = self::pathForToken($userId, $token);
        if ($stagedPath === null) {
            return null;
        }

        $targetPath = self::PUBLIC_DIR.'/'.$userId.'/'.basename($stagedPath);
        $stream = Storage::disk(self::DISK)->readStream($stagedPath);
        if ($stream === false) {
            return null;
        }

        try {
            Storage::disk(self::PUBLIC_DISK)->writeStream($targetPath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        Storage::disk(self::DISK)->delete($stagedPath);
        self::forgetToken($token);

        return $targetPath;
    }

    public static function forgetToken(string $token, bool $deleteFile = false): void
    {
        if ($deleteFile) {
            $data = Cache::get(self::tokenKey($token));
            if (is_array($data) && ! empty($data['path'])) {
                Storage::disk(self::DISK)->delete((string) $data['path']);
            }
        }

        Cache::forget(self::tokenKey($token));
    }

    private static function tokenKey(string $token): string
    {
        return 'assessment-image-token:'.$token;
    }
}
