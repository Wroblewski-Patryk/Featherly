<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InstallTargetDatabaseIntegrationTest extends TestCase
{
    private string $lockFile;

    private string $finalizationLockFile;

    private string $envFile;

    private string $targetDatabase;

    private string $previousDefaultConnection;

    private mixed $previousTargetConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lockFile = storage_path('framework/testing-installer-target.lock');
        $this->finalizationLockFile = $this->lockFile.'.finalizing';
        $this->envFile = storage_path('framework/testing-installer-target.env');
        $this->targetDatabase = storage_path('framework/testing-installer-target.sqlite');
        $this->previousDefaultConnection = DB::getDefaultConnection();
        $this->previousTargetConfig = Config::get('database.connections.installer_target');

        @unlink($this->lockFile);
        @unlink($this->finalizationLockFile);
        @unlink($this->envFile);
        @unlink($this->targetDatabase);

        touch($this->targetDatabase);
        file_put_contents(
            $this->envFile,
            "APP_LOCALE=\"en\"\nDB_CONNECTION=\"sqlite\"\nDB_DATABASE=\":memory:\"\n"
        );

        config([
            'installer.bypass_in_testing' => false,
            'installer.lock_file' => $this->lockFile,
            'installer.env_file' => $this->envFile,
        ]);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::disconnect('installer_target');
        DB::purge('installer_target');
        Config::set('database.connections.installer_target', $this->previousTargetConfig);
        DB::setDefaultConnection($this->previousDefaultConnection);

        @unlink($this->lockFile);
        @unlink($this->finalizationLockFile);
        @unlink($this->envFile);
        @unlink($this->targetDatabase);

        parent::tearDown();
    }

    public function test_finalize_activates_and_initializes_the_selected_sqlite_target(): void
    {
        $response = $this->withSession([
            'installer.database_validated' => true,
            'installer.language_selected' => true,
            'installer.language' => 'pl',
            'installer.database' => [
                'connection' => 'sqlite',
                'sqlite_path' => $this->targetDatabase,
            ],
        ])->post(route('install.finalize'), [
            'admin_name' => 'Target Owner',
            'admin_email' => 'target-owner@example.com',
            'admin_password' => 'TargetPassword!42',
            'admin_password_confirmation' => 'TargetPassword!42',
        ]);

        $response->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));
        $this->assertSame('installer_target', DB::getDefaultConnection());

        $target = DB::connection('installer_target');
        $this->assertTrue($target->getSchemaBuilder()->hasTable('users'));
        $this->assertSame(1, $target->table('users')->count());

        $administrator = $target->table('users')->sole();
        $this->assertSame('Target Owner', $administrator->name);
        $this->assertSame('target-owner@example.com', $administrator->email);
        $this->assertSame('admin', $administrator->role);
        $this->assertNotNull($administrator->email_verified_at);
        $this->assertTrue(Hash::check('TargetPassword!42', $administrator->password));

        $this->assertSame(1, $target->table('model_has_roles')->count());
        $this->assertSame(
            'admin',
            $target->table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', User::class)
                ->where('model_has_roles.model_id', $administrator->id)
                ->value('roles.name')
        );

        $this->assertFileExists($this->lockFile);
        $this->assertNotSame('', file_get_contents($this->lockFile));

        $envContents = (string) file_get_contents($this->envFile);
        $this->assertStringContainsString('APP_LOCALE="pl"', $envContents);
        $this->assertStringContainsString('DB_CONNECTION="sqlite"', $envContents);
        $this->assertStringContainsString('DB_DATABASE="'.$this->targetDatabase.'"', $envContents);
    }
}
