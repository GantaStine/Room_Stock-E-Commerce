<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isStaff() || ! $user->is_active || ! (bool) $request->session()->get('admin_otp_verified', false)) {
            abort(403, 'Akses staf tidak diizinkan.');
        }

        return $next($request);
    }
}
