<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AppUrlConfigurationTest extends TestCase
{
    public function test_production_url_generation_uses_the_canonical_app_url(): void
    {
        $canonicalUrl = 'https://cms.example.test';

        config()->set('app.url', $canonicalUrl);
        config()->set('app.coolify_url', 'https://legacy-coolify.example.test');
        $this->app->instance('env', 'production');

        URL::forceRootUrl(null);
        URL::forceScheme(null);

        (new AppServiceProvider($this->app))->boot();

        $this->assertSame($canonicalUrl.'/health', URL::to('/health'));
    }

    public function test_app_configuration_has_no_legacy_coolify_url_override(): void
    {
        $this->assertArrayNotHasKey('coolify_url', config('app'));
    }
}
