<?php

namespace Tests\Unit;

use App\Exceptions\StoredHtmlSanitizationException;
use App\Services\StoredHtmlSanitizer;
use DOMDocument;
use DOMElement;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoredHtmlSanitizerTest extends TestCase
{
    /** @param array<string, mixed> $case */
    #[DataProvider('htmlCaseProvider')]
    public function test_shared_html_fixture_is_enforced(array $case): void
    {
        $sanitizer = app(StoredHtmlSanitizer::class);
        $tree = [[
            'type' => 'paragraph',
            'content' => ['text' => $case['input']],
        ]];

        $sanitized = $sanitizer->sanitizeTree($tree);
        $actual = data_get($sanitized, '0.content.text');

        $this->assertIsString($actual);

        if (isset($case['expected_dom_html'])) {
            $this->assertSame(
                $this->normalizedDom($case['expected_dom_html']),
                $this->normalizedDom($actual),
                $case['id'],
            );
        } else {
            foreach ($case['expected_dom']['text_contains'] ?? [] as $text) {
                $this->assertStringContainsString($text, strip_tags($actual), $case['id']);
            }
            foreach ($case['expected_dom']['absent_elements'] ?? [] as $element) {
                $this->assertSame(0, $this->countElements($actual, $element), $case['id']);
            }
        }

        $this->assertSame($sanitized, $sanitizer->sanitizeTree($sanitized), $case['id']);
    }

    public function test_nested_localized_tree_is_sanitized(): void
    {
        $case = $this->fixture()['tree_cases'][0];
        $sanitized = app(StoredHtmlSanitizer::class)->sanitizeTree($case['input']);

        foreach ($case['expected_fields'] as $path => $expected) {
            $this->assertSame(
                $this->normalizedDom($expected),
                $this->normalizedDom((string) data_get($sanitized, $path)),
                $path,
            );
        }
    }

    /** @param array<string, mixed> $case */
    #[DataProvider('invalidTreeCaseProvider')]
    public function test_invalid_tree_fixture_fails_closed(array $case): void
    {
        try {
            app(StoredHtmlSanitizer::class)->sanitizeTree($case['input']);
            $this->fail('Expected stored HTML validation to fail.');
        } catch (StoredHtmlSanitizationException $exception) {
            $this->assertSame($case['expected_error']['code'], $exception->errorCode());
            $this->assertSame($case['expected_error']['path'], $exception->fieldPath());
        }
    }

    public function test_oversized_html_fails_closed(): void
    {
        $tree = [[
            'type' => 'paragraph',
            'content' => ['text' => str_repeat('x', 20_001)],
        ]];

        try {
            app(StoredHtmlSanitizer::class)->sanitizeTree($tree);
            $this->fail('Expected oversized stored HTML to fail.');
        } catch (StoredHtmlSanitizationException $exception) {
            $this->assertSame('stored_html_too_long', $exception->errorCode());
            $this->assertSame('0.content.text', $exception->fieldPath());
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function htmlCaseProvider(): iterable
    {
        foreach (self::loadFixture()['html_cases'] as $case) {
            yield $case['id'] => [$case];
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidTreeCaseProvider(): iterable
    {
        foreach (self::loadFixture()['tree_cases'] as $case) {
            if (isset($case['expected_error'])) {
                yield $case['id'] => [$case];
            }
        }
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        return self::loadFixture();
    }

    /** @return array<string, mixed> */
    private static function loadFixture(): array
    {
        $json = file_get_contents(__DIR__.'/../Fixtures/Security/stored-html-v1.json');
        if (! is_string($json)) {
            throw new JsonException('Unable to load stored HTML fixture.');
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    private function normalizedDom(string $html): string
    {
        $document = $this->parseFragment($html);
        $root = $document->getElementsByTagName('div')->item(0);
        $this->assertInstanceOf(DOMElement::class, $root);

        $canonical = $root->C14N();
        $this->assertIsString($canonical);

        return $canonical;
    }

    private function countElements(string $html, string $element): int
    {
        return $this->parseFragment($html)->getElementsByTagName($element)->count();
    }

    private function parseFragment(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div>'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        $this->assertTrue($loaded);

        return $document;
    }
}
