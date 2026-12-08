<?php

namespace App\Http\Middleware;

use App\Support\PageRegistry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePageAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            return $this->logout($request, 'Akun Anda sedang dinonaktifkan. Hubungi administrator.');
        }

        if (! $user->isSuperAdmin()) {
            $roleCount = $user->roles()->count();
            $activeRoleCount = $user->roles()->where('is_active', true)->count();

            if ($roleCount === 0) {
                return $this->deny($request, 'Akun Anda belum memiliki group akses. Hubungi administrator.');
            }

            if ($activeRoleCount === 0) {
                return $this->logout($request, 'Group akses Anda sedang dinonaktifkan. Hubungi administrator.');
            }
        }

        $permission = PageRegistry::permissionForRoute($request->route()?->getName());

        if ($permission && ! $user->hasPageAccess($permission)) {
            return $this->deny($request, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 403);
        }

        abort(403, $message);
    }

    private function logout(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
