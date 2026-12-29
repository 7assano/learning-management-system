<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes that log a user in: they need a session with nobody logged in yet.
 *
 * The session check only gives a clear error. CSRF, CORS and Sanctum protect the session.
 */
class EnsureGuestSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            throw ApiException::sessionRequired();
        }

        abort_if(Auth::guard('web')->check(), 409, 'You are already logged in.');

        return $next($request);
    }
}
