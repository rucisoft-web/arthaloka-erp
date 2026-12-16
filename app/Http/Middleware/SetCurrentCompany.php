<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menetapkan Data Usaha aktif dari sesi dan memastikan pengguna adalah anggotanya.
 */
class SetCurrentCompany
{
    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $companyId = $request->session()->get('company_id');
        $user = $request->user();

        if ($companyId && $user) {
            abort_unless($user->companies()->whereKey($companyId)->wherePivot('is_active', true)->exists(), 403);
            $this->current->set((int) $companyId);
            setPermissionsTeamId((int) $companyId);
        }

        return $next($request);
    }
}
