<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NoStoreResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($next($request));
    }

    public static function apply(Response $response): Response
    {
        $response->headers->set('cache-control', 'no-store, private');
        $response->headers->set('pragma', 'no-cache');
        $response->headers->set('expires', '0');

        return $response;
    }
}
