<?php

namespace App\Http\Middleware;

use App\Services\SiteStatistics;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class MeasureSiteView
{
    public function __construct(private readonly SiteStatistics $statistics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response->getStatusCode() !== 200 || !$request->attributes->get(SiteStatistics::PAGE_ATTRIBUTE)
            || !$this->eligible($request)) {
            return $response;
        }

        try {
            if (SiteStatistics::enabled()) {
                $this->statistics->record($request);
            }
        } catch (\Throwable) {
            // Counting must never break the site or put request data in logs.
            try {
                if (Cache::add('featherly:site-statistics-write-warning', true, now()->addMinutes(5))) {
                    Log::warning('Local site view counter could not be written.');
                }
            } catch (\Throwable) {}
        }

        return $response;
    }

    private function eligible(Request $request): bool
    {
        $headers = $request->headers;
        if (!$request->isMethod('GET') || $request->user()
            || $headers->get('Sec-GPC') === '1' || $headers->get('DNT') === '1'
            || $headers->has('X-Inertia-Partial-Component') || $headers->has('X-Inertia-Partial-Data')
            || preg_match('/prefetch|prerender/i', $headers->get('Purpose', '').' '.$headers->get('Sec-Purpose', ''))
            || $request->query->has('preview')) {
            return false;
        }
        $agent = $request->userAgent() ?? '';
        if ($agent === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|curl|wget|headless|healthcheck/i', $agent)) {
            return false;
        }
        $destination = $headers->get('Sec-Fetch-Dest');

        return $destination === null || $destination === 'document'
            || ($destination === 'empty' && $headers->get('X-Inertia') === 'true');
    }
}
