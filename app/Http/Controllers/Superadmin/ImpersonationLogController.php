<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ImpersonationLog;
use App\Support\ListQuery;
use Illuminate\View\View;

class ImpersonationLogController extends Controller
{
    public function index(): View
    {
        $logs = ImpersonationLog::with(['impersonator:id,name,email', 'impersonated:id,name,email'])
            ->latest('started_at')
            ->latest('id')
            ->paginate(ListQuery::perPage())
            ->withQueryString();

        return view('superadmin.impersonation-logs.index', compact('logs'));
    }
}
