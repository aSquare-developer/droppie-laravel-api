<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's own "verified" middleware redirects every request that does not send Accept: JSON.
 * API clients get a JSON 403 here instead (like the other API errors), the web gets the notice page.
 */
class EnsureEmailIsVerified
{
    public const MESSAGE = 'Your email address is not verified.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                abort(403, self::MESSAGE);
            }

            return redirect()->guest(route('verification.notice'));
        }

        return $next($request);
    }
}
