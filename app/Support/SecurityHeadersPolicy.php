<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeadersPolicy
{
    public const NONCE_ATTRIBUTE = 'featherly_csp_nonce';

    /**
     * Prepare the nonce before Blade, Vite, or Ziggy renders a response.
     */
    public function prepareRequest(Request $request): string
    {
        $nonce = $request->attributes->get(self::NONCE_ATTRIBUTE);

        if (! is_string($nonce) || $nonce === '') {
            Vite::useCspNonce();
            $nonce = (string) Vite::cspNonce();
            $request->attributes->set(self::NONCE_ATTRIBUTE, $nonce);

            return $nonce;
        }

        // Keep the Vite singleton synchronized in long-running workers while
        // preserving the nonce already assigned to this request.
        Vite::useCspNonce($nonce);

        return $nonce;
    }

    public function apply(Response $response, Request $request): Response
    {
        $nonce = $this->prepareRequest($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Content-Security-Policy' => $this->contentSecurityPolicy($request, $nonce),
        ];

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value, true);
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request, string $nonce): string
    {
        $developmentOrigins = $this->developmentOrigins();
        $developmentHttpOrigins = array_values(array_filter(
            $developmentOrigins,
            static fn (string $origin): bool => str_starts_with($origin, 'http://'),
        ));

        $scriptSources = array_merge(["'self'", "'nonce-{$nonce}'"], $developmentHttpOrigins);
        $connectSources = ["'self'"];
        $sentryOrigin = $this->sentryOrigin();

        if ($sentryOrigin !== null) {
            $connectSources[] = $sentryOrigin;
        }

        $connectSources = array_merge($connectSources, $developmentOrigins);

        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "frame-src 'self' https://www.google.com/maps/embed https://www.openstreetmap.org/export/embed.html",
            "form-action 'self'",
            'script-src '.implode(' ', array_unique($scriptSources)),
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "img-src 'self' data: blob: https:",
            'connect-src '.implode(' ', array_unique($connectSources)),
        ];

        if ((string) config('app.env') === 'production' || $request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    private function sentryOrigin(): ?string
    {
        $dsn = config('security_headers.sentry_dsn');

        if (! is_string($dsn) || trim($dsn) === '') {
            return null;
        }

        $parts = parse_url(trim($dsn));

        if (
            $parts === false
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ! $this->isValidHost($parts['host'] ?? null)
            || ! is_string($parts['user'] ?? null)
            || $parts['user'] === ''
            || ! is_string($parts['path'] ?? null)
            || trim($parts['path'], '/') === ''
            || (isset($parts['port']) && ! $this->isValidPort($parts['port']))
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }

        $origin = 'https://'.strtolower((string) $parts['host']);

        if (isset($parts['port']) && $this->isValidPort($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }

    /**
     * @return list<string>
     */
    private function developmentOrigins(): array
    {
        if ((string) config('app.env') !== 'local') {
            return [];
        }

        $configured = config('security_headers.vite_development_origins', []);

        if (! is_array($configured)) {
            return [];
        }

        $origins = [];

        foreach ($configured as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $parts = parse_url(trim($candidate));

            if ($parts === false) {
                continue;
            }

            $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

            if (
                ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'ws'], true)
                || ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)
                || ! $this->isValidPort($parts['port'] ?? null)
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['query'])
                || isset($parts['fragment'])
                || (isset($parts['path']) && ! in_array($parts['path'], ['', '/'], true))
            ) {
                continue;
            }

            $scheme = strtolower((string) $parts['scheme']);
            $formattedHost = $host === '::1' ? '[::1]' : $host;
            $origins[] = "{$scheme}://{$formattedHost}:{$parts['port']}";
        }

        return array_values(array_unique($origins));
    }

    private function isValidHost(mixed $host): bool
    {
        if (! is_string($host) || $host === '' || str_contains($host, '*')) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private function isValidPort(mixed $port): bool
    {
        return is_int($port) && $port >= 1 && $port <= 65535;
    }
}
