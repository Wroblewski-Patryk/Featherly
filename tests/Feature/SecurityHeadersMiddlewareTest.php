<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Language;
use App\Models\Page;
use App\Support\InstallationState;
use App\Support\SecurityHeadersPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class SecurityHeadersMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private string $installerLockFile;

    private string $viteHotFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installerLockFile = storage_path('framework/security-headers-installer.lock');
        $this->viteHotFile = storage_path('framework/security-headers-vite.hot');
        @unlink($this->installerLockFile);
        @unlink($this->viteHotFile);

        config([
            'app.debug' => false,
            'app.env' => 'production',
            'security_headers.sentry_dsn' => null,
            'security_headers.vite_development_origins' => [],
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->installerLockFile);
        @unlink($this->viteHotFile);
        Vite::useHotFile(public_path('hot'));

        parent::tearDown();
    }

    public function test_exact_policy_covers_real_response_classes_without_duplicate_values(): void
    {
        $this->seedActiveEnglishLocale();

        $page = Page::factory()->create([
            'title' => ['en' => 'Header contract'],
            'slug' => ['en' => 'header-contract'],
            'status' => 'published',
        ]);

        $plainToken = 'security-headers-headless-token';
        ApiToken::query()->create([
            'name' => 'Security Headers Headless Token',
            'token_hash' => hash('sha256', $plainToken),
            'scopes' => ['headless:read'],
        ]);

        $responses = [
            'localized public success' => $this->get(route('public.content.show', [
                'locale' => 'en',
                'path' => $page->getTranslation('slug', 'en'),
            ])),
            'localized auth login' => $this->get(route('auth.login', ['locale' => 'en'])),
            'localized admin guest redirect' => $this->get(route('admin.dashboard.index', ['locale' => 'en'])),
            'headless unauthorized JSON' => $this->getJson(route('headless.content-export', ['type' => 'page'])),
            'headless authorized JSON' => $this->withToken($plainToken)->getJson(route('headless.content-export', [
                'type' => 'page',
                'locale' => 'en',
            ])),
            'health response' => $this->get('/up'),
            'custom 404 response' => $this->get('/en/security-header-route-that-does-not-exist'),
        ];

        $this->app->instance(InstallationState::class, new class extends InstallationState
        {
            public function isInstalled(): bool
            {
                throw new RuntimeException('Security header exception response.');
            }
        });
        $responses['unhandled exception response'] = $this->withExceptionHandling()
            ->get(route('auth.login', ['locale' => 'en']));

        $responses['localized public success']->assertOk();
        $responses['localized auth login']->assertOk();
        $responses['localized admin guest redirect']->assertRedirect(route('auth.login', ['locale' => 'en']));
        $responses['headless unauthorized JSON']->assertUnauthorized();
        $responses['headless authorized JSON']->assertOk();
        $responses['health response']->assertOk();
        $responses['custom 404 response']->assertNotFound();
        $responses['unhandled exception response']->assertInternalServerError();

        foreach ($responses as $label => $response) {
            $this->assertProductionPolicy($response, $label);
        }

        $authNonce = $this->nonceFromPolicy($responses['localized auth login']);
        $this->assertEveryScriptTagUsesNonce($responses['localized auth login'], $authNonce, 2);

        $errorNonce = $this->nonceFromPolicy($responses['custom 404 response']);
        $responses['custom 404 response']->assertSee('nonce="'.$errorNonce.'"', false);
    }

    public function test_contradictory_values_are_replaced_idempotently(): void
    {
        $request = Request::create('/security-headers-policy');
        $response = response('ok')->withHeaders([
            'X-Content-Type-Options' => 'legacy-value',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'unsafe-url',
            'Permissions-Policy' => 'camera=*',
            'Content-Security-Policy' => "default-src * 'unsafe-eval'",
        ]);

        $policy = app(SecurityHeadersPolicy::class);
        $policy->apply($response, $request);
        $policy->apply($response, $request);

        $this->assertProductionPolicy(
            TestResponse::fromBaseResponse($response),
            'idempotent contradictory response policy',
        );
    }

    public function test_installer_reuses_its_request_nonce_and_rotates_it_between_requests(): void
    {
        config([
            'installer.bypass_in_testing' => false,
            'installer.lock_file' => $this->installerLockFile,
        ]);

        $first = $this->get(route('install.index', ['locale' => 'en']));
        $second = $this->get(route('install.index', ['locale' => 'en']));

        $first->assertOk();
        $second->assertOk();

        $firstNonce = $this->nonceFromPolicy($first);
        $secondNonce = $this->nonceFromPolicy($second);

        $this->assertNotSame($firstNonce, $secondNonce);
        $first->assertSee('<style nonce="'.$firstNonce.'">', false);
        $first->assertSee('<script nonce="'.$firstNonce.'">', false);
        $second->assertSee('<style nonce="'.$secondNonce.'">', false);
        $second->assertSee('<script nonce="'.$secondNonce.'">', false);

        $this->assertProductionPolicy($first, 'first installer response');
        $this->assertProductionPolicy($second, 'second installer response');
    }

    public function test_vite_and_ziggy_tags_share_the_policy_nonce_in_local_mode(): void
    {
        config([
            'app.env' => 'local',
            'security_headers.vite_development_origins' => [
                'http://localhost:5173',
                'ws://localhost:5173',
            ],
        ]);

        file_put_contents($this->viteHotFile, 'http://localhost:5173');
        Vite::useHotFile($this->viteHotFile);

        $response = $this->get(route('auth.login', ['locale' => 'en']));

        $response->assertOk();
        $nonce = $this->nonceFromPolicy($response);

        $this->assertEveryScriptTagUsesNonce($response, $nonce, 3);

        $this->assertSame(
            $this->expectedPolicy(
                $nonce,
                ['http://localhost:5173'],
                ['http://localhost:5173', 'ws://localhost:5173'],
                false,
            ),
            $response->headers->get('Content-Security-Policy'),
        );
    }

    public function test_only_valid_sentry_and_local_loopback_origins_can_extend_the_policy(): void
    {
        config([
            'app.env' => 'local',
            'security_headers.sentry_dsn' => 'https://public-key@o123.ingest.sentry.io/456',
            'security_headers.vite_development_origins' => [
                'http://localhost:5173',
                'ws://localhost:5173',
                'http://127.0.0.1:5174',
                'ws://127.0.0.1:5174',
                'https://localhost:5173',
                'http://vite.example.test:5173',
                'http://localhost:5173/path',
                'http://localhost',
                'http://*.localhost:5173',
            ],
        ]);

        $local = $this->get('/up');
        $localNonce = $this->nonceFromPolicy($local);

        $this->assertSame(
            $this->expectedPolicy(
                $localNonce,
                ['http://localhost:5173', 'http://127.0.0.1:5174'],
                [
                    'https://o123.ingest.sentry.io',
                    'http://localhost:5173',
                    'ws://localhost:5173',
                    'http://127.0.0.1:5174',
                    'ws://127.0.0.1:5174',
                ],
                false,
            ),
            $local->headers->get('Content-Security-Policy'),
        );
        $this->assertStringNotContainsString('public-key', (string) $local->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('vite.example.test', (string) $local->headers->get('Content-Security-Policy'));

        config([
            'app.env' => 'production',
            'security_headers.sentry_dsn' => 'https://*.sentry.io/456',
        ]);

        $production = $this->get('/up');
        $this->assertProductionPolicy($production, 'production origin isolation');
        $this->assertStringNotContainsString('localhost', (string) $production->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('127.0.0.1', (string) $production->headers->get('Content-Security-Policy'));
    }

    public function test_nginx_does_not_duplicate_laravel_owned_dynamic_headers(): void
    {
        $nginxTemplate = file_get_contents(base_path('nixpacks.toml'));

        $this->assertIsString($nginxTemplate);
        $this->assertStringNotContainsString('add_header X-Content-Type-Options', $nginxTemplate);
        $this->assertStringNotContainsString('add_header Content-Security-Policy', $nginxTemplate);
    }

    private function seedActiveEnglishLocale(): void
    {
        Language::query()->create([
            'name' => 'English',
            'code' => 'en',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function assertProductionPolicy(TestResponse $response, string $label): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        );

        $nonce = $this->nonceFromPolicy($response);
        $response->assertHeader('Content-Security-Policy', $this->expectedPolicy($nonce));

        foreach ([
            'X-Content-Type-Options',
            'X-Frame-Options',
            'Referrer-Policy',
            'Permissions-Policy',
            'Content-Security-Policy',
        ] as $header) {
            $this->assertCount(1, $response->headers->all($header), "{$label} contains duplicate {$header} values.");
        }

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('*', $policy, "{$label} contains a wildcard source.");
        $this->assertStringNotContainsString("'unsafe-eval'", $policy, "{$label} permits unsafe-eval.");
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    }

    private function nonceFromPolicy(TestResponse $response): string
    {
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $matched = preg_match("/'nonce-([^']+)'/", $policy, $matches);

        $this->assertSame(1, $matched, 'The CSP response header must contain one request nonce.');

        return $matches[1];
    }

    private function assertEveryScriptTagUsesNonce(
        TestResponse $response,
        string $nonce,
        int $minimumTagCount,
    ): void {
        preg_match_all('/<script\b[^>]*>/i', $response->getContent(), $scriptTags);
        $this->assertGreaterThanOrEqual($minimumTagCount, count($scriptTags[0]), 'Expected Ziggy and Vite script tags.');

        foreach ($scriptTags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag);
        }
    }

    /**
     * @param  list<string>  $scriptOrigins
     * @param  list<string>  $connectOrigins
     */
    private function expectedPolicy(
        string $nonce,
        array $scriptOrigins = [],
        array $connectOrigins = [],
        bool $upgradeInsecureRequests = true,
    ): string {
        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "frame-src 'self' https://www.google.com/maps/embed https://www.openstreetmap.org/export/embed.html",
            "form-action 'self'",
            "script-src 'self' 'nonce-{$nonce}'".($scriptOrigins === [] ? '' : ' '.implode(' ', $scriptOrigins)),
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "img-src 'self' data: blob: https:",
            "connect-src 'self'".($connectOrigins === [] ? '' : ' '.implode(' ', $connectOrigins)),
        ];

        if ($upgradeInsecureRequests) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }
}
