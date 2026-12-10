<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGuitarist
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->username === null, 403, 'A guitarist profile is required.');

        abort_unless($request->user()->isActiveGuitarist(), 403, 'A member invitation is required.');

        return $next($request);
    }
}
