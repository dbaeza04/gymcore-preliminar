<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->disabled_at, 403, 'Esta cuenta está desactivada.');

        return $next($request);
    }
}
