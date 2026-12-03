<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\SystemUpdates\UpdateManager;
use App\Support\ReleaseVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleaseVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_packaged_release_version_is_available_without_an_environment_override(): void
    {
        $path = base_path('VERSION');
        $this->assertSame(trim(file_get_contents($path)), ReleaseVersion::resolve($path, null));
        $this->assertSame(trim(file_get_contents($path)), ReleaseVersion::resolve($path, ' '));
        $this->assertSame('0.2.0', ReleaseVersion::resolve($path, '0.2.0'));
        $this->assertSame('0.0.0', ReleaseVersion::resolve(base_path('VERSION.absent'), null));
    }

    public function test_installed_version_is_not_overwritten_by_a_stale_update_check(): void
    {
        config(['updates.current_version' => '0.1.0-beta.1', 'updates.manifest_url' => null]);
        Setting::create(['key' => 'system_update_status', 'value' => ['current_version' => '0.0.0']]);

        $status = app(UpdateManager::class)->getStatus();
        $this->assertSame('0.1.0-beta.1', $status['installed_version']);
        $this->assertFalse($status['auto_apply_allowed']);
    }

    public function test_automatic_application_requires_environment_opt_in(): void
    {
        config([
            'updates.auto_apply_enabled' => false,
            'updates.manifest_url' => 'https://updates.example.test/manifest.json',
            'updates.enable_fake_driver' => true,
        ]);
        Setting::create(['key' => 'preferred_update_driver', 'value' => 'fake']);
        Setting::create(['key' => 'auto_update_enabled', 'value' => true]);
        Setting::create(['key' => 'system_update_status', 'value' => [
            'update_available' => true,
            'latest_version' => '0.2.0',
        ]]);

        $this->assertSame('blocked', app(UpdateManager::class)->applyUpdate()['apply_status']);
    }
}
