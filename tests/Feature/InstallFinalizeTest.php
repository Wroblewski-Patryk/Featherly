<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InstallController;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SpatieRoleSeeder;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class InstallFinalizeTest extends TestCase
{
    use RefreshDatabase;

    private string $lockFile;

    private string $finalizationLockFile;

    private string $envFile;

    private string $initialEnvContents;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lockFile = storage_path('framework/testing-installer-finalize.lock');
        $this->finalizationLockFile = $this->lockFile.'.finalizing';
        $this->envFile = storage_path('framework/testing-installer.env');

        @unlink($this->lockFile);
        @unlink($this->finalizationLockFile);
        @unlink($this->envFile);

        $this->initialEnvContents = "APP_LOCALE=\"en\"\nDB_CONNECTION=\"sqlite\"\nDB_DATABASE=\"database/database.sqlite\"\n";
        file_put_contents($this->envFile, $this->initialEnvContents);

        config([
            'installer.bypass_in_testing' => false,
            'installer.lock_file' => $this->lockFile,
            'installer.env_file' => $this->envFile,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockFile);
        @unlink($this->finalizationLockFile);
        @unlink($this->envFile);
        parent::tearDown();
    }

    public function test_finalize_requires_language_selection(): void
    {
        $response = $this->withSession([
            'installer.database_validated' => true,
        ])->post(route('install.finalize'));

        $response->assertSessionHasErrors(['finalize']);
    }

    public function test_finalize_creates_exactly_one_verified_administrator_and_closes_installer(): void
    {
        $this->seed(SpatieRoleSeeder::class);

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturn(0);

        Artisan::shouldReceive('call')
            ->once()
            ->with('db:seed', ['--force' => true])
            ->andReturn(0);

        $response = $this->withSession($this->installerSession('pl'))
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_name' => '  Site Owner  ',
                'admin_email' => '  Owner@Example.COM ',
            ]));

        $response->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));
        $this->assertFileExists($this->lockFile);
        $this->assertDatabaseCount('users', 1);

        $admin = User::query()->sole();
        $this->assertSame('Site Owner', $admin->getAttribute('name'));
        $this->assertSame('owner@example.com', $admin->getAttribute('email'));
        $this->assertSame('admin', $admin->getAttribute('role'));
        $this->assertNotNull($admin->getAttribute('email_verified_at'));
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(Hash::check('StrongPassword!42', $admin->getAuthPassword()));

        $envContents = (string) file_get_contents($this->envFile);
        $this->assertStringContainsString('APP_LOCALE="pl"', $envContents);
        $this->assertStringContainsString('DB_CONNECTION="sqlite"', $envContents);
    }

    public function test_finalize_form_uses_password_manager_semantics_without_repopulating_passwords(): void
    {
        $response = $this->withSession(array_merge($this->installerSession(), [
            'installer.database' => [
                'connection' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => 'featherly',
                'username' => 'StoredDatabaseUserMarker',
                'password' => 'StoredDatabasePasswordMarker!42',
            ],
            '_old_input' => [
                'admin_name' => 'Site Owner',
                'admin_email' => 'owner@example.com',
                'admin_password' => 'DoNotRender!42',
                'admin_password_confirmation' => 'DoNotRender!42',
                'username' => 'OldDatabaseUserMarker',
                'password' => 'OldDatabasePasswordMarker!42',
                'database_username' => 'FinalizeDatabaseUserMarker',
                'database_password' => 'FinalizeDatabasePasswordMarker!42',
            ],
        ]))->get(route('install.index'));

        $response->assertOk();
        $response->assertSee('name="admin_name"', false);
        $response->assertSee('name="admin_email"', false);
        $response->assertSee('name="admin_password"', false);
        $response->assertSee('name="admin_password_confirmation"', false);
        $response->assertSee('autocomplete="new-password"', false);
        $response->assertDontSee('DoNotRender!42');
        $response->assertDontSee('StoredDatabaseUserMarker');
        $response->assertDontSee('StoredDatabasePasswordMarker!42');
        $response->assertDontSee('OldDatabaseUserMarker');
        $response->assertDontSee('OldDatabasePasswordMarker!42');
        $response->assertDontSee('FinalizeDatabaseUserMarker');
        $response->assertDontSee('FinalizeDatabasePasswordMarker!42');

        $this->assertSensitiveMarkersAreAbsentFromSession([
            'DoNotRender!42',
            'StoredDatabaseUserMarker',
            'StoredDatabasePasswordMarker!42',
            'OldDatabaseUserMarker',
            'OldDatabasePasswordMarker!42',
            'FinalizeDatabaseUserMarker',
            'FinalizeDatabasePasswordMarker!42',
        ]);
    }

    public function test_finalize_validation_never_flashes_administrator_passwords(): void
    {
        $passwordMarker = 'weak-administrator-password-marker';
        $confirmationMarker = 'different-confirmation-marker';

        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_password' => $passwordMarker,
                'admin_password_confirmation' => $confirmationMarker,
            ]));

        $response->assertSessionHasErrors(['admin_password']);
        $this->assertSensitiveMarkersAreAbsentFromSession([$passwordMarker, $confirmationMarker]);

        $page = $this->get(route('install.index'));
        $page->assertDontSee($passwordMarker);
        $page->assertDontSee($confirmationMarker);
        $this->assertNoInstallerMutation();
    }

    public function test_finalize_rejects_missing_administrator_fields_before_mutation(): void
    {
        $response = $this->withSession($this->installerSession())->post(route('install.finalize'));

        $response->assertSessionHasErrors(['admin_name', 'admin_email', 'admin_password']);
        $this->assertNoInstallerMutation();
    }

    public function test_finalize_rejects_malformed_email_before_mutation(): void
    {
        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_email' => 'not-an-email',
            ]));

        $response->assertSessionHasErrors(['admin_email']);
        $this->assertNoInstallerMutation();
    }

    public function test_finalize_rejects_weak_password_before_mutation(): void
    {
        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_password' => 'weakpassword',
                'admin_password_confirmation' => 'weakpassword',
            ]));

        $response->assertSessionHasErrors(['admin_password']);
        $this->assertNoInstallerMutation();
    }

    public function test_finalize_rejects_mismatched_password_confirmation_before_mutation(): void
    {
        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_password_confirmation' => 'DifferentPassword!42',
            ]));

        $response->assertSessionHasErrors(['admin_password']);
        $this->assertNoInstallerMutation();
    }

    public function test_existing_user_prevents_duplicate_email_bootstrap_without_mutation(): void
    {
        $existing = User::factory()->create([
            'name' => 'Existing User',
            'email' => 'owner@example.com',
            'role' => 'editor',
        ]);

        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator());

        $response->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));
        $this->assertDatabaseCount('users', 1);
        $existing->refresh();
        $this->assertSame('Existing User', $existing->getAttribute('name'));
        $this->assertFileDoesNotExist($this->lockFile);
    }

    public function test_existing_administrator_prevents_second_bootstrap_without_mutation(): void
    {
        $this->seed(SpatieRoleSeeder::class);
        $existing = User::factory()->create([
            'email' => 'existing-admin@example.com',
            'role' => 'admin',
        ]);
        $existing->assignRole('admin');

        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator());

        $response->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));
        $this->assertDatabaseCount('users', 1);
        $existing->refresh();
        $this->assertSame('existing-admin@example.com', $existing->getAttribute('email'));
        $this->assertTrue($existing->hasRole('admin'));
        $this->assertFileDoesNotExist($this->lockFile);
    }

    public function test_repeated_finalize_after_success_cannot_create_another_administrator(): void
    {
        $this->seed(SpatieRoleSeeder::class);

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturn(0);

        Artisan::shouldReceive('call')
            ->once()
            ->with('db:seed', ['--force' => true])
            ->andReturn(0);

        $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator())
            ->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));

        $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator([
                'admin_email' => 'second@example.com',
            ]))
            ->assertRedirect(route('auth.login', ['locale' => app()->getLocale()]));

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_concurrent_finalize_attempt_fails_closed_while_lock_is_held(): void
    {
        $handle = fopen($this->finalizationLockFile, 'c');
        $this->assertIsResource($handle);
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            $response = $this->withSession($this->installerSession())
                ->post(route('install.finalize'), $this->validAdministrator());

            $response->assertSessionHasErrors(['finalize']);
            $this->assertNoInstallerMutation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_finalize_failure_does_not_expose_exception_details_or_create_administrator(): void
    {
        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andThrow(new RuntimeException('sensitive database detail'));

        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator());

        $response->assertSessionHasErrors([
            'finalize' => 'Installation could not be completed. Verify the setup and try again.',
        ]);
        $this->assertStringNotContainsString(
            'sensitive database detail',
            implode(' ', session('errors')->all())
        );
        $this->assertDatabaseCount('users', 0);
        $this->assertFileDoesNotExist($this->lockFile);
        $this->assertSame($this->initialEnvContents, file_get_contents($this->envFile));
    }

    public function test_environment_persistence_round_trips_a_backslash_database_password(): void
    {
        $password = 'Database\\Password!42\\Tail';
        $controller = app(InstallController::class);
        $persistEnvironment = new ReflectionMethod($controller, 'persistEnvironment');
        $originalContent = null;
        $errorMessage = null;
        $arguments = [
            [
                'connection' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => 'featherly',
                'username' => 'installer',
                'password' => $password,
            ],
            'en',
            &$originalContent,
            &$errorMessage,
        ];

        $this->assertTrue($persistEnvironment->invokeArgs($controller, $arguments));
        $this->assertNull($errorMessage);

        $parsedEnvironment = Dotenv::parse((string) file_get_contents($this->envFile));

        $this->assertSame($password, $parsedEnvironment['DB_PASSWORD']);
    }

    public function test_failure_after_owned_sentinel_creation_removes_only_that_sentinel(): void
    {
        $this->seed(SpatieRoleSeeder::class);
        DB::table('languages')->insert([
            'code' => 'en',
            'name' => 'English',
            'is_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::statement(<<<'SQL'
            CREATE TRIGGER installer_owned_lock_failure
            BEFORE UPDATE ON languages
            BEGIN
                SELECT RAISE(ABORT, 'forced language failure');
            END
        SQL);

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturn(0);
        Artisan::shouldReceive('call')
            ->once()
            ->with('db:seed', ['--force' => true])
            ->andReturn(0);

        try {
            $response = $this->withSession($this->installerSession())
                ->post(route('install.finalize'), $this->validAdministrator());
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS installer_owned_lock_failure');
        }

        $response->assertSessionHasErrors([
            'finalize' => 'Installation could not be completed. Verify the setup and try again.',
        ]);
        $this->assertDatabaseCount('users', 0);
        $this->assertFileDoesNotExist($this->lockFile);
        $this->assertSame($this->initialEnvContents, file_get_contents($this->envFile));
    }

    public function test_failure_preserves_a_foreign_sentinel_created_during_finalization(): void
    {
        $foreignSentinel = 'foreign-sentinel-marker';

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturnUsing(function () use ($foreignSentinel): never {
                file_put_contents($this->lockFile, $foreignSentinel);

                throw new RuntimeException('forced failure after foreign sentinel');
            });

        $response = $this->withSession($this->installerSession())
            ->post(route('install.finalize'), $this->validAdministrator());

        $response->assertSessionHasErrors([
            'finalize' => 'Installation could not be completed. Verify the setup and try again.',
        ]);
        $this->assertSame($foreignSentinel, file_get_contents($this->lockFile));
        $this->assertDatabaseCount('users', 0);
        $this->assertSame($this->initialEnvContents, file_get_contents($this->envFile));
    }

    public function test_database_seeder_never_creates_an_administrator(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('roles', ['name' => 'admin']);
    }

    /** @return array<string, mixed> */
    private function installerSession(string $language = 'en'): array
    {
        return [
            'installer.database_validated' => true,
            'installer.language_selected' => true,
            'installer.language' => $language,
            'installer.database' => [
                'connection' => 'sqlite',
                'sqlite_path' => config('database.connections.sqlite.database'),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validAdministrator(array $overrides = []): array
    {
        return array_merge([
            'admin_name' => 'Site Owner',
            'admin_email' => 'owner@example.com',
            'admin_password' => 'StrongPassword!42',
            'admin_password_confirmation' => 'StrongPassword!42',
        ], $overrides);
    }

    private function assertNoInstallerMutation(): void
    {
        $this->assertDatabaseCount('users', 0);
        $this->assertFileDoesNotExist($this->lockFile);
        $this->assertSame($this->initialEnvContents, file_get_contents($this->envFile));
    }

    /** @param list<string> $markers */
    private function assertSensitiveMarkersAreAbsentFromSession(array $markers): void
    {
        $sessionContents = json_encode(session()->all(), JSON_THROW_ON_ERROR);

        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $sessionContents);
        }
    }
}
