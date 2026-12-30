<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language of the validation messages from "Accept-Language".
 */
class SetLocale
{
    /** The first one is used when the request asks for none of them. */
    private const LOCALES = ['en', 'ar'];

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->getPreferredLanguage(self::LOCALES));

        return $next($request);
    }
}
