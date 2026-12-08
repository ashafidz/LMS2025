<?php

namespace App\Listeners;

use App\Models\ImpersonationLog;
use App\Services\Impersonation;
use Illuminate\Auth\Events\Logout;

/**
 * Logout saat "Masuk sebagai" tetap logout penuh; log sesi ditutup dengan alasan logout.
 */
class EndImpersonationOnLogout
{
    public function handle(Logout $event): void
    {
        if (! Impersonation::isActive()) {
            return;
        }

        Impersonation::closeLog(session(Impersonation::SESSION_LOG_ID), ImpersonationLog::REASON_LOGOUT);
    }
}
