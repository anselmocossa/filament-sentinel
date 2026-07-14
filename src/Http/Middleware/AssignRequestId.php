<?php

namespace Filament\Sentinel\Http\Middleware;

use Closure;
use Filament\Sentinel\Support\Sentinel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestId
{
    /**
     * Assign (or reuse) a request id for the current request and echo it back on
     * the response, so the identifier shown on an error page matches the header
     * a developer sees in logs and dev tools.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) config('sentinel.request_id.header', 'X-Request-Id');

        $id = $request->headers->get($header) ?: Sentinel::newRequestId();

        Sentinel::setRequestId($id);
        $request->headers->set($header, $id);

        $response = $next($request);

        if (! $response->headers->has($header)) {
            $response->headers->set($header, $id);
        }

        return $response;
    }
}
