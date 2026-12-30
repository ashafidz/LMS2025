<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AudioUploads;
use finfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unggah audio bundle bertahap: potongan 2 MB, digabung dan dicek di server, disimpan privat di disk local.
 * Setiap langkah hanya untuk user yang memulai upload_id itu.
 */
class AssessmentAudioUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/\.(mp3|m4a)$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:'.AudioUploads::MAX_BYTES],
        ], [
            'name.regex' => 'Format audio harus MP3 atau M4A.',
            'size.max' => 'Ukuran audio maksimal 50 MB.',
        ]);

        $id = AudioUploads::start($request->user()->id, $validated['name'], (int) $validated['size']);

        return response()->json(['upload_id' => $id, 'chunk_bytes' => AudioUploads::CHUNK_BYTES]);
    }

    public function chunk(Request $request, string $upload, int $index): JsonResponse
    {
        $meta = $this->ownedUpload($request, $upload);

        $request->validate([
            'chunk' => ['required', 'file', 'max:'.(AudioUploads::CHUNK_BYTES / 1024)],
        ], [
            'chunk.max' => 'Potongan audio maksimal 2 MB.',
            'chunk.uploaded' => 'Potongan audio gagal diunggah.',
        ]);

        if ($index < 0 || $index >= $meta['chunks']) {
            return $this->fail('Nomor potongan tidak sesuai ukuran file.');
        }

        $request->file('chunk')->storeAs(AudioUploads::tmpDir($upload), (string) $index, AudioUploads::DISK);

        return response()->json(['received' => $index]);
    }

    public function complete(Request $request, string $upload): JsonResponse
    {
        $meta = $this->ownedUpload($request, $upload);
        $disk = Storage::disk(AudioUploads::DISK);
        $dir = AudioUploads::tmpDir($upload);

        for ($i = 0; $i < $meta['chunks']; $i++) {
            if (! $disk->exists($dir.'/'.$i)) {
                return $this->fail('Unggahan belum lengkap. Coba unggah ulang.');
            }
        }

        // Gabung urut ke file sementara di folder unggahan ini.
        $joined = $disk->path($dir.'/joined');
        $out = fopen($joined, 'wb');
        for ($i = 0; $i < $meta['chunks']; $i++) {
            $in = fopen($disk->path($dir.'/'.$i), 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);

        $size = filesize($joined);
        if ($size > AudioUploads::MAX_BYTES) {
            AudioUploads::forgetUpload($upload);

            return $this->fail('Ukuran audio maksimal 50 MB.');
        }
        if ($size !== $meta['size']) {
            AudioUploads::forgetUpload($upload);

            return $this->fail('Ukuran file tidak sesuai. Coba unggah ulang.');
        }

        // Mime dari isi file (finfo), bukan dari browser.
        $ext = strtolower(pathinfo($meta['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($joined);
        if (! in_array($mime, AudioUploads::MIMES[$ext] ?? [], true)) {
            AudioUploads::forgetUpload($upload);

            return $this->fail('File ini bukan audio MP3 atau M4A.');
        }

        $path = AudioUploads::AUDIO_DIR.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ext;
        $disk->move($dir.'/joined', $path);
        AudioUploads::forgetUpload($upload);

        $token = AudioUploads::issueToken($request->user()->id, $path, $meta['name'] ?? null);

        return response()->json([
            'path_token' => $token,
            'preview_url' => route('instructor.assessment-audio.uploads.staged', ['token' => $token]),
            'name' => $meta['name'] ?? null,
        ]);
    }

    public function staged(Request $request, string $token): BinaryFileResponse
    {
        $path = AudioUploads::pathForToken($request->user()->id, $token);
        abort_if($path === null, 404);

        $mime = str_ends_with(strtolower($path), '.m4a') ? 'audio/mp4' : 'audio/mpeg';
        $response = response()->file(Storage::disk(AudioUploads::DISK)->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * Meta upload milik user ini; 404 bila tidak ada atau kedaluwarsa, 403 bila milik user lain.
     */
    private function ownedUpload(Request $request, string $upload): array
    {
        $meta = AudioUploads::upload($upload);
        abort_if($meta === null, 404, 'Unggahan tidak ditemukan atau sudah kedaluwarsa.');
        abort_unless((int) $meta['user_id'] === (int) $request->user()->id, 403);

        return $meta;
    }

    private function fail(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
