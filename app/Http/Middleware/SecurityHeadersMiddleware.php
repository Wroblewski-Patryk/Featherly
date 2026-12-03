<?php

namespace App\Http\Middleware;

use App\Support\SecurityHeadersPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeadersMiddleware
{
    public function __construct(private readonly SecurityHeadersPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->policy->prepareRequest($request);

        return $this->policy->apply($next($request), $request);
    }
}
