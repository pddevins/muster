<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalHostsOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower((string) $request->server('HTTP_HOST', ''));
        $host = preg_replace('/:\d+$/', '', $host);

        abort_unless(in_array($host, config('muster.allowed_hosts'), true), 403, 'Unknown host');

        return $next($request);
    }
}
