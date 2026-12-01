<?php

namespace App\Services\Assessment;

use RuntimeException;

/**
 * Aksi attempt ditolak karena aturan (jadwal, batas, part terkunci, audio sudah diputar).
 * Pesan untuk siswa; `status` = kode HTTP yang dipakai controller.
 */
class AttemptException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }
}
