<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs('profile.*', 'logout')) {
            abort_if($request->expectsJson(), 403, 'Ganti kata sandi sementara Anda terlebih dahulu.');

            return redirect()->route('profile.edit')
                ->with('peringatan', 'Ganti kata sandi sementara Anda sebelum melanjutkan.');
        }

        return $next($request);
    }
}
