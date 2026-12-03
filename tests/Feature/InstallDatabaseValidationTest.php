<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallDatabaseValidationTest extends TestCase
{
    use RefreshDatabase;

    private string $lockFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lockFile = storage_path('framework/testing-installer.lock');
        @unlink($this->lockFile);

        config([
            'installer.bypass_in_testing' => false,
            'installer.lock_file' => $this->lockFile,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockFile);
        parent::tearDown();
    }

    public function test_database_validation_fails_for_unreachable_mysql_credentials(): void
    {
        $usernameMarker = 'database-user-marker';
        $passwordMarker = 'DatabasePasswordMarker!42';

        $response = $this->post(route('install.database.validate'), [
            'connection' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'featherly',
            'username' => $usernameMarker,
            'password' => $passwordMarker,
        ]);

        $response->assertSessionHasErrors([
            'database' => 'Could not connect to the database. Verify the connection settings and try again.',
        ]);
        $this->assertSensitiveMarkersAreAbsentFromSession([$usernameMarker, $passwordMarker]);

        $page = $this->get(route('install.index'));
        $page->assertOk();
        $page->assertDontSee($usernameMarker);
        $page->assertDontSee($passwordMarker);
        $page->assertDontSee('SQLSTATE');
    }

    public function test_database_validation_errors_do_not_flash_credentials(): void
    {
        $usernameMarker = 'invalid-user-marker';
        $passwordMarker = 'InvalidPasswordMarker!42';

        $response = $this->post(route('install.database.validate'), [
            'connection' => 'mysql',
            'host' => '',
            'port' => 'not-a-port',
            'database' => '',
            'username' => $usernameMarker,
            'password' => $passwordMarker,
        ]);

        $response->assertSessionHasErrors(['host', 'port', 'database']);
        $this->assertSensitiveMarkersAreAbsentFromSession([$usernameMarker, $passwordMarker]);

        $page = $this->get(route('install.index'));
        $page->assertDontSee($usernameMarker);
        $page->assertDontSee($passwordMarker);
    }

    public function test_database_validation_accepts_sqlite_and_stores_settings_in_session(): void
    {
        $sqliteFile = storage_path('framework/testing-installer.sqlite');
        @unlink($sqliteFile);
        touch($sqliteFile);

        $response = $this->post(route('install.database.validate'), [
            'connection' => 'sqlite',
            'sqlite_path' => $sqliteFile,
        ]);

        $response
            ->assertRedirect(route('install.index', ['locale' => app()->getLocale()]))
            ->assertSessionHas('installer.database_validated', true)
            ->assertSessionHas('installer.database.connection', 'sqlite')
            ->assertSessionHas('installer.database.sqlite_path', $sqliteFile)
            ->assertSessionMissing('installer.database.username')
            ->assertSessionMissing('installer.database.password');

        @unlink($sqliteFile);
    }

    public function test_language_cannot_be_saved_before_database_validation(): void
    {
        $response = $this->post(route('install.language.store'), [
            'language' => 'pl',
        ]);

        $response->assertSessionHasErrors(['language']);
    }

    public function test_language_can_be_saved_after_database_validation(): void
    {
        $response = $this->withSession([
            'installer.database_validated' => true,
        ])->post(route('install.language.store'), [
            'language' => 'pl',
        ]);

        $response
            ->assertRedirect(route('install.index', ['locale' => app()->getLocale()]))
            ->assertSessionHas('installer.language', 'pl')
            ->assertSessionHas('installer.language_selected', true);
    }

    public function test_language_validation_does_not_flash_injected_credentials(): void
    {
        $administratorMarker = 'InjectedAdministratorPassword!42';
        $databaseMarker = 'InjectedDatabasePassword!42';

        $response = $this->withSession([
            'installer.database_validated' => true,
        ])->post(route('install.language.store'), [
            'language' => 'invalid',
            'admin_password' => $administratorMarker,
            'admin_password_confirmation' => $administratorMarker,
            'database_password' => $databaseMarker,
            'password' => $databaseMarker,
        ]);

        $response->assertSessionHasErrors(['language']);
        $this->assertSensitiveMarkersAreAbsentFromSession([$administratorMarker, $databaseMarker]);

        $page = $this->get(route('install.index'));
        $page->assertDontSee($administratorMarker);
        $page->assertDontSee($databaseMarker);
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
