<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk semua respons web.
 *
 * Header hanya dipasang bila respons belum membawanya, sehingga controller
 * yang butuh nilai lain (mis. pratinjau dalam iframe) tetap bisa mengaturnya.
 * CSP masih Report-Only: pelanggaran dikirim ke POST /csp-report.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Kamera dipakai deteksi wajah saat kuis
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=()',
            'Content-Security-Policy-Report-Only' => $this->contentSecurityPolicy(),
        ];

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $cdn = 'https://cdn.jsdelivr.net https://cdnjs.cloudflare.com';
        // Server dev Vite (npm run dev) hanya saat file hot ada
        $vite = Vite::isRunningHot() ? ' '.$this->viteDevOrigins() : '';

        $directives = [
            "default-src 'self'",
            // View masih memakai banyak script inline; MediaPipe butuh WebAssembly
            "script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' {$cdn} https://www.google.com https://www.gstatic.com{$vite}",
            "style-src 'self' 'unsafe-inline' {$cdn} https://fonts.googleapis.com{$vite}",
            "font-src 'self' data: {$cdn} https://fonts.gstatic.com",
            "img-src 'self' data: blob: https://placehold.co https://www.gstatic.com",
            // reCAPTCHA dan video YouTube di lesson
            "frame-src 'self' https://www.google.com https://www.youtube.com https://www.youtube-nocookie.com",
            // MediaPipe mengambil berkas model (.wasm, .data) dari jsDelivr
            "connect-src 'self' https://cdn.jsdelivr.net https://www.google.com{$vite}",
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
            'report-uri /csp-report',
        ];

        return implode('; ', $directives);
    }

    private function viteDevOrigins(): string
    {
        $hot = rtrim((string) @file_get_contents(public_path('hot')));
        $ws = preg_replace('#^http#', 'ws', $hot);

        return trim($hot.' '.$ws);
    }
}
