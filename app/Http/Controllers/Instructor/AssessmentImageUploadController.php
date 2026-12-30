<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Services\Assessment\ImageUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unggah gambar sementara untuk bundle Assessment agar tidak hilang ketika validasi form gagal.
 */
class AssessmentImageUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.ImageUploads::MAX_KB],
        ], [
            'image.required' => 'Pilih gambar yang akan diunggah.',
            'image.image' => 'Gambar harus berupa file gambar (JPG, PNG, GIF, atau WebP).',
            'image.mimes' => 'Format gambar harus JPG, PNG, GIF, atau WebP.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'image.uploaded' => 'Gambar gagal diunggah. Ukuran gambar maksimal 2 MB.',
        ]);

        $file = $request->file('image');
        $token = ImageUploads::storeStaged($request->user()->id, $file);

        return response()->json([
            'path_token' => $token,
            'preview_url' => route('instructor.assessment-images.uploads.staged', ['token' => $token]),
            'name' => $file->getClientOriginalName(),
        ]);
    }

    public function staged(Request $request, string $token): BinaryFileResponse
    {
        $path = ImageUploads::pathForToken($request->user()->id, $token);
        abort_if($path === null, 404);

        return response()->file(Storage::disk(ImageUploads::DISK)->path($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
