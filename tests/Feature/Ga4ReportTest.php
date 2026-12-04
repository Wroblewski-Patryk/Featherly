<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ga4Report;
use App\Services\Ga4ReportConnection;
use Database\Seeders\SpatieRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Ga4ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_is_read_only_only_available_to_settings_admin_and_secrets_are_not_exposed(): void
    {
        $this->withoutVite();
        $this->seed(SpatieRoleSeeder::class);
        $this->travelTo(now('UTC')->setDate(2026, 12, 4));
        $url = route('admin.statistics.ga4.report');
        $store = route('admin.statistics.ga4.store');
        $range = '?from=2026-12-01&to=2026-12-03';
        $this->getJson($url.$range)->assertUnauthorized();
        $this->actingAs(User::factory()->editor()->create())->getJson($url.$range)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        Http::preventStrayRequests();
        Http::fake([
            Ga4Report::TOKEN_URL => Http::response(['access_token' => 'fixture-token']),
            Ga4Report::API.'123456:batchRunReports' => Http::response(['reports' => [
                ['rows' => [$this->row(null, ['25', '11', '17'])], 'metadata' => ['timeZone' => 'Europe/Warsaw', 'subjectToThresholding' => true]],
                ['rows' => [$this->row('20261201', ['25'])]],
                ['rows' => [$this->row('/pl/blog?never_return=field', ['21'])]],
                ['rows' => [$this->row('Organic Search', ['13'])]],
            ]]),
        ]);
        $this->getJson($url.$range)->assertUnprocessable()->assertJsonPath('code', 'configuration');
        $this->patchJson($store, ['property_id' => 'G-WRONG', 'ga4_credentials' => 'test-private-value'])
            ->assertUnprocessable()->assertJsonPath('code', 'property')->assertDontSee('test-private-value');
        $this->patchJson($store, ['property_id' => '123456', 'ga4_credentials' => 'test-private-value'])
            ->assertUnprocessable()->assertJsonPath('code', 'configuration')->assertDontSee('test-private-value');
        Http::assertNothingSent();
        [$json, $public] = $this->credentials();
        $this->patchJson($store, ['property_id' => '123456', 'ga4_credentials' => $json])
            ->assertOk()->assertJson(['configured' => true, 'property' => '123456']);
        $this->assertStringNotContainsString('PRIVATE KEY', Ga4ReportConnection::saved()->encrypted_credentials);
        $this->get(route('admin.statistics.ga4'))->assertInertia(fn (Assert $page) => $page
            ->where('connection.configured', true)->where('connection.property', '123456')->missing('connection.ga4_credentials')
            ->missing('connection.client_email'));

        $result = $this->getJson($url.$range)->assertOk()->assertJsonPath('totals.activeUsers', 11)
            ->assertJsonPath('totals.sessions', 17)->assertJsonPath('pages.0.label', '/pl/blog')
            ->assertJsonPath('days.0.label', '2026-12-01')->assertJsonPath('channels.0.label', 'Organic Search')
            ->assertJsonPath('thresholded', true)->assertDontSee('fixture-token')->assertDontSee('never_return');
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $this->getJson($url.$range)->assertOk();
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use ($public): bool {
            if ($request->url() !== Ga4Report::TOKEN_URL) {
                return false;
            }
            [$header, $body, $signature] = explode('.', $request['assertion']);
            $decode = fn ($part) => base64_decode(strtr($part, '-_', '+/'));
            $claims = json_decode($decode($body), true);
            return $claims['scope'] === 'https://www.googleapis.com/auth/analytics.readonly'
                && $claims['aud'] === Ga4Report::TOKEN_URL && !isset($claims['sub'])
                && openssl_verify($header.'.'.$body, $decode($signature), $public, OPENSSL_ALGO_SHA256) === 1;
        });
        Http::assertSent(fn (Request $request) => $request->url() === Ga4Report::API.'123456:batchRunReports'
            && $request->hasHeader('Authorization', 'Bearer fixture-token')
            && $request['requests'][2]['dimensions'][0]['name'] === 'pagePath');
        $this->deleteJson(route('admin.statistics.ga4.destroy'))->assertOk()->assertJsonPath('configured', false);
        $this->getJson($url.$range)->assertUnprocessable();
        Http::assertSentCount(2);
    }

    public function test_provider_error_is_normalized_and_does_not_leak_body_or_look_like_zero_traffic(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$json] = $this->credentials();
        $this->patchJson(route('admin.statistics.ga4.store'), ['property_id' => '123456', 'ga4_credentials' => $json])->assertOk();
        Http::preventStrayRequests();
        Http::fake([
            Ga4Report::TOKEN_URL => Http::response(['access_token' => 'fixture-token']),
            Ga4Report::API.'123456:batchRunReports' => Http::response(['error' => 'fixture raw Google message'], 403),
        ]);
        $this->getJson(route('admin.statistics.ga4.report').'?from=2026-01-01&to=2026-01-02')
            ->assertStatus(502)->assertExactJson(['code' => 'permission'])->assertDontSee('fixture raw');
    }

    private function credentials(): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $bundledConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($bundledConfig)) {
            $options['config'] = $bundledConfig;
        }
        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $pem, null, $options));
        return [json_encode([
            'type' => 'service_account', 'client_email' => 'fixture@project.iam.gserviceaccount.com',
            'private_key' => $pem, 'token_uri' => 'https://fixture.invalid/must-not-contact',
        ], JSON_THROW_ON_ERROR), openssl_pkey_get_details($key)['key']];
    }

    private function row(?string $value, array $metrics): array
    {
        return ['dimensionValues' => $value === null ? [] : [['value' => $value]],
            'metricValues' => array_map(fn ($metric) => ['value' => $metric], $metrics)];
    }
}
