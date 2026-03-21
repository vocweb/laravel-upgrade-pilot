<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CustomWebMiddleware
{
    public function handle(Request $request, Closure $next): mixed
    {
        // Custom logic for all web requests
        $request->headers->set('X-Custom-Header', 'true');

        return $next($request);
    }
}
