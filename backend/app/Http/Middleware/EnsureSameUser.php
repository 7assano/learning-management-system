<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * All tabs of a browser share one session. After somebody else logs in, an old
 * tab still shows the previous user, but its requests act as the new one. So the
 * frontend says in "X-User-Id" whom it shows, and a wrong guess stops the
 * request before it does or tells anything.
 *
 * It sends "guest" when nobody is logged in, which is no ID of a user either.
 *
 * The header never decides who the user is or what they may do. Other clients
 * can leave it out.
 */
class EnsureSameUser
{
    public const HEADER = 'X-User-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $shown = $request->header(self::HEADER);

        // Some routes are open to guests, so no middleware has looked for a user.
        $user = $shown === null ? null : $request->user('sanctum');

        // When the session is over, there is nobody to protect. Routes that need
        // a user answer that themselves.
        if ($user !== null && $shown !== (string) $user->getKey()) {
            throw ApiException::userChanged();
        }

        return $next($request);
    }
}
