<?php

namespace App\Services\Assessment;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Unggah audio bundle bertahap (K-10): meta unggahan dan token hasil disimpan di cache, file di disk local (privat).
 * Alur: start -> potongan berurutan -> complete (gabung, cek finfo) -> token -> form bundle menyimpan audio_path dari token.
 */
class AudioUploads
{
    public const DISK = 'local';

    public const CHUNK_BYTES = 2097152;

    public const MAX_BYTES = 52428800;

    public const TTL_SECONDS = 7200;

    public const TMP_DIR = 'assessment-audio-tmp';

    public const AUDIO_DIR = 'assessment-audio';

    /**
     * Ekstensi yang diterima dan mime finfo yang cocok untuk masing-masing.
     * M4A ber-brand mp42/isom dikenali finfo sebagai video/mp4; diterima hanya untuk nama .m4a (keputusan review Run 5).
     */
    public const MIMES = [
        'mp3' => ['audio/mpeg'],
        'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/aac', 'video/mp4'],
    ];

    public static function start(int $userId, string $name, int $size): string
    {
        $id = (string) Str::uuid();

        Cache::put(self::uploadKey($id), [
            'user_id' => $userId,
            'name' => $name,
            'size' => $size,
            'chunks' => self::chunkCount($size),
        ], self::TTL_SECONDS);

        return $id;
    }

    public static function upload(string $id): ?array
    {
        return Cache::get(self::uploadKey($id));
    }

    public static function forgetUpload(string $id): void
    {
        Cache::forget(self::uploadKey($id));
        Storage::disk(self::DISK)->deleteDirectory(self::tmpDir($id));
    }

    public static function chunkCount(int $size): int
    {
        return max(1, (int) ceil($size / self::CHUNK_BYTES));
    }

    public static function tmpDir(string $id): string
    {
        return self::TMP_DIR.'/'.$id;
    }

    /**
     * Token sekali pakai yang menunjuk file audio jadi, terikat ke user pengunggah.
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
     * Meta audio dari token, hanya bila token milik user ini dan filenya masih ada.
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
     * Path audio dari token, hanya bila token milik user ini dan filenya masih ada.
     */
    public static function pathForToken(int $userId, ?string $token): ?string
    {
        return self::metaForToken($userId, $token)['path'] ?? null;
    }

    public static function forgetToken(string $token): void
    {
        Cache::forget(self::tokenKey($token));
    }

    private static function uploadKey(string $id): string
    {
        return 'assessment-audio-upload:'.$id;
    }

    private static function tokenKey(string $token): string
    {
        return 'assessment-audio-token:'.$token;
    }
}
