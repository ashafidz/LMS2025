<?php

namespace App\Services;

use App\Models\ImpersonationLog;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Masuk sebagai" user lain (ADR-017).
 *
 * Status disimpan di session (bukan paket pihak ketiga). Semua waktu UTC.
 */
class Impersonation
{
    public const SESSION_IMPERSONATOR_ID = 'impersonator_id';

    public const SESSION_LOG_ID = 'impersonation_log_id';

    public const SESSION_EXPIRES_AT = 'impersonation_expires_at';

    public const SESSION_IMPERSONATOR_ROLE = 'impersonator_active_role';

    public const DEFAULT_MINUTES = 30;

    public const BLOCKED_MESSAGE = 'Aksi ini tidak tersedia saat masuk sebagai user.';

    public const EXPIRED_MESSAGE = 'Waktu masuk sebagai user sudah habis.';

    private const SESSION_KEYS = [
        self::SESSION_IMPERSONATOR_ID,
        self::SESSION_LOG_ID,
        self::SESSION_EXPIRES_AT,
        self::SESSION_IMPERSONATOR_ROLE,
    ];

    public static function canImpersonate(?User $actor): bool
    {
        if (! $actor) {
            return false;
        }

        return $actor->hasRole('superadmin')
            || ($actor->hasRole('admin') && $actor->can_impersonate);
    }

    public static function canBeImpersonated(User $target, User $actor): bool
    {
        return $target->id !== $actor->id
            && $target->hasAnyRole(['student', 'instructor'])
            && ! $target->hasAnyRole(['admin', 'superadmin']);
    }

    public static function isActive(): bool
    {
        return session()->has(self::SESSION_IMPERSONATOR_ID);
    }

    public static function start(User $actor, User $target, Request $request): void
    {
        $minutes = SiteSetting::first()?->impersonation_minutes ?? self::DEFAULT_MINUTES;
        $now = now('UTC');
        $expiresAt = $now->copy()->addMinutes($minutes);

        $log = ImpersonationLog::create([
            'impersonator_id' => $actor->id,
            'impersonated_id' => $target->id,
            'started_at' => $now,
            'expires_at' => $expiresAt,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $impersonatorRole = $request->session()->get('active_role');

        Auth::login($target);
        $request->session()->regenerate();

        $request->session()->put([
            self::SESSION_IMPERSONATOR_ID => $actor->id,
            self::SESSION_LOG_ID => $log->id,
            self::SESSION_EXPIRES_AT => $expiresAt->timestamp,
            self::SESSION_IMPERSONATOR_ROLE => $impersonatorRole,
            'active_role' => $target->hasRole('instructor') ? 'instructor' : 'student',
        ]);
    }

    /**
     * Mengakhiri sesi dan login kembali sebagai pelaku.
     * Mengembalikan pelaku, atau null bila akunnya sudah tidak ada (user di-logout penuh).
     */
    public static function stop(Request $request, string $reason): ?User
    {
        $session = $request->session();

        self::closeLog($session->get(self::SESSION_LOG_ID), $reason);

        $impersonator = User::find($session->get(self::SESSION_IMPERSONATOR_ID));
        $impersonatorRole = $session->get(self::SESSION_IMPERSONATOR_ROLE);

        if (! $impersonator) {
            Auth::logout();
            $session->invalidate();
            $session->regenerateToken();

            return null;
        }

        Auth::login($impersonator);
        $session->regenerate();
        $session->forget(self::SESSION_KEYS);
        $session->put('active_role', $impersonatorRole ?: ($impersonator->hasRole('superadmin') ? 'superadmin' : 'admin'));

        return $impersonator;
    }

    /**
     * Mengisi waktu dan alasan berakhir bila log belum ditutup.
     */
    public static function closeLog(mixed $logId, string $reason): void
    {
        if (! $logId) {
            return;
        }

        ImpersonationLog::whereKey($logId)
            ->whereNull('ended_at')
            ->update(['ended_at' => now('UTC'), 'end_reason' => $reason]);
    }

    /**
     * Dashboard pelaku setelah sesi berakhir.
     */
    public static function impersonatorHome(?User $impersonator): string
    {
        if ($impersonator?->hasRole('superadmin')) {
            return route('superadmin.dashboard');
        }

        if ($impersonator?->hasRole('admin')) {
            return route('admin.dashboard');
        }

        return route('home');
    }
}
