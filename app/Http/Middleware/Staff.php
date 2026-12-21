<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Back-office access: system administrator OR HR officer. */
class Staff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()?->isStaff()) {
            return redirect('/dashboard');
        }

        return $next($request);
    }
}
