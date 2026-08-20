<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** One of the five layers the /pipeline scenario stacks. */
class Layer
{
    public function handle(Request $request, Closure $next, string $n): Response
    {
        return $next($request)->header('X-Layer-' . $n, $n);
    }
}
