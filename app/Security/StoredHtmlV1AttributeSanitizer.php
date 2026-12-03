<?php

namespace App\Security;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

final class StoredHtmlV1AttributeSanitizer implements AttributeSanitizerInterface
{
    private const FORBIDDEN_CODE_POINTS = '/[\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202A}-\x{202E}\x{202F}\x{205F}\x{2066}-\x{2069}\x{3000}\x{FEFF}]/u';

    /** @param list<string> $allowedSchemes */
    public function __construct(
        private readonly array $allowedSchemes,
        private readonly int $maxDecodeIterations,
    ) {}

    public function getSupportedElements(): array
    {
        return ['a'];
    }

    public function getSupportedAttributes(): array
    {
        return ['href', 'target'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        return match ($attribute) {
            'href' => $this->sanitizeHref($value),
            'target' => in_array($value, ['_self', '_blank'], true) ? $value : null,
            default => null,
        };
    }

    private function sanitizeHref(string $value): ?string
    {
        $canonical = $value;
        $stable = false;

        for ($iteration = 0; $iteration < $this->maxDecodeIterations; $iteration++) {
            if ($this->containsForbiddenCodePoint($canonical) || $this->hasMalformedPercentEncoding($canonical)) {
                return null;
            }

            $decoded = html_entity_decode($canonical, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $decoded = rawurldecode($decoded);

            if ($this->containsForbiddenCodePoint($decoded)) {
                return null;
            }

            $decoded = preg_replace('/[\x00-\x1F\x7F]/u', '', $decoded);

            if (! is_string($decoded)) {
                return null;
            }

            if ($decoded === $canonical) {
                $stable = true;
                break;
            }

            $canonical = $decoded;
        }

        if (! $stable || $canonical === '' || str_starts_with($canonical, '//')) {
            return null;
        }

        $parts = parse_url($canonical);
        if ($parts === false) {
            return null;
        }

        foreach (['user', 'pass', 'host', 'path', 'query', 'fragment'] as $component) {
            if (isset($parts[$component]) && $this->containsForbiddenCodePoint($parts[$component])) {
                return null;
            }
        }

        $scheme = $parts['scheme'] ?? null;
        if ($scheme !== null) {
            $scheme = strtolower($scheme);

            if (! in_array($scheme, $this->allowedSchemes, true)) {
                return null;
            }

            if (in_array($scheme, ['http', 'https'], true)) {
                $host = $parts['host'] ?? null;

                if (! str_starts_with(strtolower($canonical), $scheme.'://')
                    || ! is_string($host)
                    || $host === '') {
                    return null;
                }
            }

            return $canonical;
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:/', $canonical) === 1) {
            return null;
        }

        return $canonical;
    }

    private function containsForbiddenCodePoint(string $value): bool
    {
        if (preg_match('//u', $value) !== 1) {
            return true;
        }

        return preg_match(self::FORBIDDEN_CODE_POINTS, $value) === 1;
    }

    private function hasMalformedPercentEncoding(string $value): bool
    {
        return str_contains($value, '%')
            && preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 1;
    }
}
