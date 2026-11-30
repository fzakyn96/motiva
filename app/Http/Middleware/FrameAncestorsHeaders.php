<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FrameAncestorsHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (config('motiva.iframe.enabled', false)) {
            $response->headers->remove('X-Frame-Options');

            $origins = trim((string) config('motiva.iframe.allowed_origins', 'https://digio.pgn.co.id'));
            $originList = preg_split('/[\s,]+/', $origins, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $ancestors = trim("'self' " . implode(' ', $originList));

            $response->headers->set('Content-Security-Policy', "frame-ancestors {$ancestors};");
        } elseif (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        return $response;
    }
}
