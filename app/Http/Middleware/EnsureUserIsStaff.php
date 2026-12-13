<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staff section (support messages) is for moderators and admins. Everyone else, guests
 * included, gets 404, so the section does not reveal that it exists (a 403 or a login redirect would).
 */
class EnsureUserIsStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() !== null && Gate::forUser($request->user())->allows('moderate'), 404);

        return $next($request);
    }
}
