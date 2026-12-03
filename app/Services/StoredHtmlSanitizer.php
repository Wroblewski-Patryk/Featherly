<?php

namespace App\Services;

use App\Exceptions\StoredHtmlSanitizationException;
use DOMDocument;
use DOMElement;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Throwable;

final class StoredHtmlSanitizer
{
    public function __construct(
        private readonly HtmlSanitizerInterface $htmlSanitizer,
        private readonly int $maxHtmlLength,
        private readonly int $maxTreeDepth,
        private readonly string $policyVersion,
    ) {}

    public function policyVersion(): string
    {
        return $this->policyVersion;
    }

    /**
     * Sanitize every designated stored-HTML field in a Block Builder tree.
     *
     * @param  array<mixed>  $tree
     * @return array<mixed>
     */
    public function sanitizeTree(array $tree, string $rootPath = ''): array
    {
        return $this->walk($tree, $rootPath, 0);
    }

    /**
     * Apply the policy at an HTTP write boundary with a safe validation error.
     *
     * @param  array<mixed>  $tree
     * @return array<mixed>
     */
    public function sanitizeTreeForWrite(array $tree, string $rootPath = 'content'): array
    {
        try {
            return $this->sanitizeTree($tree, $rootPath);
        } catch (StoredHtmlSanitizationException $exception) {
            throw ValidationException::withMessages([
                $exception->fieldPath() => 'Content contains unsupported or unsafe stored HTML.',
            ]);
        }
    }

    /** @param array<mixed> $value @return array<mixed> */
    private function walk(array $value, string $path, int $depth): array
    {
        if ($depth > $this->maxTreeDepth) {
            throw new StoredHtmlSanitizationException('stored_html_iteration_exhausted', $path);
        }

        if (array_key_exists('type', $value)) {
            if (! is_string($value['type']) || $value['type'] === '') {
                throw new StoredHtmlSanitizationException('stored_html_malformed_shape', $path.'.type');
            }

            $value = $this->sanitizeBlock($value, $path);
        }

        foreach ($value as $key => $child) {
            if (! is_array($child)) {
                continue;
            }

            $childPath = $path === '' ? (string) $key : $path.'.'.$key;
            $value[$key] = $this->walk($child, $childPath, $depth + 1);
        }

        return $value;
    }

    /** @param array<mixed> $block @return array<mixed> */
    private function sanitizeBlock(array $block, string $path): array
    {
        $type = $block['type'];
        if (! in_array($type, ['paragraph', 'heading', 'custom_code'], true)) {
            return $block;
        }

        if (! isset($block['content']) || ! is_array($block['content'])) {
            throw new StoredHtmlSanitizationException('stored_html_malformed_shape', $path.'.content');
        }

        if (in_array($type, ['paragraph', 'heading'], true) && array_key_exists('text', $block['content'])) {
            $fieldPath = $path.'.content.text';
            $block['content']['text'] = $this->sanitizeHtmlValue($block['content']['text'], $fieldPath);
        }

        if ($type === 'custom_code') {
            if (array_key_exists('html', $block['content'])) {
                $fieldPath = $path.'.content.html';
                $block['content']['html'] = $this->sanitizeHtmlValue($block['content']['html'], $fieldPath);
            }

            if (array_key_exists('js', $block['content'])) {
                $jsPath = $path.'.content.js';
                if (! is_string($block['content']['js'])) {
                    throw new StoredHtmlSanitizationException('stored_html_invalid_type', $jsPath);
                }
                if ($block['content']['js'] !== '') {
                    throw new StoredHtmlSanitizationException('stored_html_executable_js_forbidden', $jsPath);
                }
            }
        }

        return $block;
    }

    private function sanitizeHtmlValue(mixed $value, string $path): mixed
    {
        if (is_string($value)) {
            return $this->sanitizeHtml($value, $path);
        }

        if (! is_array($value) || array_is_list($value)) {
            throw new StoredHtmlSanitizationException('stored_html_invalid_type', $path);
        }

        foreach ($value as $locale => $localizedValue) {
            if (! is_string($locale) || ! is_string($localizedValue)) {
                throw new StoredHtmlSanitizationException('stored_html_invalid_type', $path.'.'.$locale);
            }

            $value[$locale] = $this->sanitizeHtml($localizedValue, $path.'.'.$locale);
        }

        return $value;
    }

    private function sanitizeHtml(string $html, string $path): string
    {
        if (strlen($html) > $this->maxHtmlLength) {
            throw new StoredHtmlSanitizationException('stored_html_too_long', $path);
        }

        try {
            $sanitized = $this->htmlSanitizer->sanitize($html);

            return $this->normalizeGeneratedLinkAttributes($sanitized, $path);
        } catch (StoredHtmlSanitizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new StoredHtmlSanitizationException('stored_html_sanitizer_failure', $path, $exception);
        }
    }

    private function normalizeGeneratedLinkAttributes(string $html, string $path): string
    {
        if (! class_exists(DOMDocument::class)) {
            throw new StoredHtmlSanitizationException('stored_html_parser_unavailable', $path);
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div data-stored-html-root="1">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if (! $loaded) {
            throw new StoredHtmlSanitizationException('stored_html_parser_failure', $path);
        }

        $root = null;
        foreach ($document->getElementsByTagName('div') as $div) {
            if ($div->getAttribute('data-stored-html-root') === '1') {
                $root = $div;
                break;
            }
        }

        if (! $root instanceof DOMElement) {
            throw new StoredHtmlSanitizationException('stored_html_parser_failure', $path);
        }

        foreach ($root->getElementsByTagName('a') as $anchor) {
            if ($anchor->getAttribute('target') === '_blank') {
                $anchor->setAttribute('rel', 'noopener noreferrer');
            } else {
                $anchor->removeAttribute('rel');
            }
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $serialized = $document->saveHTML($child);
            if (! is_string($serialized)) {
                throw new StoredHtmlSanitizationException('stored_html_parser_failure', $path);
            }
            $output .= $serialized;
        }

        return $output;
    }
}
