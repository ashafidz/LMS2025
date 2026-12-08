<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Menerima laporan pelanggaran CSP Report-Only dari browser.
 * Hanya dicatat ke log harian (dipotong 2 KB), tidak disimpan ke database.
 */
class CspReportController extends Controller
{
    private const MAX_PAYLOAD_BYTES = 2048;

    public function store(Request $request): Response
    {
        $payload = substr((string) $request->getContent(), 0, self::MAX_PAYLOAD_BYTES);

        Log::channel('daily')->warning('csp', [
            'payload' => $payload,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->noContent();
    }
}
