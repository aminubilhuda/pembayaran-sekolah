<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            if (! $request->routeIs('password.force', 'password.force.update', 'logout')) {
                return redirect()->route('password.force')
                    ->with('warning', 'Demi keamanan, silakan ubah password awal Anda sebelum melanjutkan.');
            }
        }

        return $next($request);
    }
}
