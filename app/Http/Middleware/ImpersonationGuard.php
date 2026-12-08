<?php

namespace App\Http\Middleware;

use App\Models\ImpersonationLog;
use App\Models\User;
use App\Services\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjaga sesi "Masuk sebagai": batas waktu, aksi sensitif yang diblokir, dan data banner.
 */
class ImpersonationGuard
{
    /**
     * Nama rute yang tidak boleh dijalankan saat masuk sebagai user (akun, keamanan, uang).
     */
    public const BLOCKED_ROUTES = [
        'user.profile.update',
        'user-password.update',
        'user-profile-information.update',
        'verification.send',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
        'student.cart.add',
        'student.cart.remove',
        'student.cart.apply_coupon',
        'student.cart.remove_coupon',
        'checkout.process',
        'student.courses.purchase_with_diamonds',
        'student.course.convert_points',
        'impersonate.start',
        'student.apply_instructor.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Impersonation::isActive()) {
            return $next($request);
        }

        $session = $request->session();

        if (now()->timestamp > (int) $session->get(Impersonation::SESSION_EXPIRES_AT)) {
            $impersonator = Impersonation::stop($request, ImpersonationLog::REASON_EXPIRED);

            if ($request->expectsJson()) {
                return response()->json(['message' => Impersonation::EXPIRED_MESSAGE], 409);
            }

            return redirect()->to($impersonator ? Impersonation::impersonatorHome($impersonator) : route('login'))
                ->with('warning', Impersonation::EXPIRED_MESSAGE);
        }

        if (in_array($request->route()?->getName(), self::BLOCKED_ROUTES, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => Impersonation::BLOCKED_MESSAGE], 403);
            }

            return back()->with('error', Impersonation::BLOCKED_MESSAGE);
        }

        View::share('impersonation', [
            'target' => $request->user()?->name,
            'impersonator' => User::find($session->get(Impersonation::SESSION_IMPERSONATOR_ID))?->name,
            'expires_at' => (int) $session->get(Impersonation::SESSION_EXPIRES_AT),
        ]);

        return $next($request);
    }
}
