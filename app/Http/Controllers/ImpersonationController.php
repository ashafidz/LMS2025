<?php

namespace App\Http\Controllers;

use App\Models\ImpersonationLog;
use App\Models\User;
use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_if(Impersonation::isActive(), 403);
        abort_unless(Impersonation::canImpersonate($actor), 403);
        abort_unless(Impersonation::canBeImpersonated($user, $actor), 403);

        Impersonation::start($actor, $user, $request);

        return $request->session()->get('active_role') === 'instructor'
            ? redirect()->route('instructor.dashboard')
            : redirect()->route('student.dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        abort_unless(Impersonation::isActive(), 404);

        $impersonator = Impersonation::stop($request, ImpersonationLog::REASON_MANUAL);

        if (! $impersonator) {
            return redirect()->route('login');
        }

        return redirect()->to(Impersonation::impersonatorHome($impersonator))
            ->with('success', 'Kembali ke akun Anda.');
    }
}
