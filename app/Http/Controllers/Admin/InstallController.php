<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\InstallationState;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Throwable;

class InstallController extends Controller
{
    public function __construct(private readonly InstallationState $installationState) {}

    public function index(Request $request): View|Factory
    {
        $this->forgetSensitiveInstallerData($request);

        $availableLocales = ['en', 'pl'];

        return view('install', [
            'title' => 'Application Installation',
            'headline' => 'Welcome to Featherly Installer',
            'description' => 'The application is not initialized yet. Continue with installation steps to configure database and default language.',
            'database' => session('installer.database', [
                'connection' => 'sqlite',
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => '',
                'username' => '',
                'sqlite_path' => database_path('database.sqlite'),
            ]),
            'databaseValidated' => (bool) session('installer.database_validated', false),
            'availableLocales' => $availableLocales,
            'selectedLocale' => session('installer.language', app()->getLocale()),
            'languageSelected' => (bool) session('installer.language_selected', false),
        ]);
    }

    public function validateDatabase(Request $request): RedirectResponse
    {
        $this->forgetSensitiveInstallerData($request);

        $validator = Validator::make($request->all(), [
            'connection' => 'required|in:sqlite,mysql,pgsql',
            'host' => 'required_if:connection,mysql,pgsql|string|max:255',
            'port' => 'required_if:connection,mysql,pgsql|numeric',
            'database' => 'required_if:connection,mysql,pgsql|string|max:255',
            'username' => 'required_if:connection,mysql,pgsql|string|max:255',
            'password' => 'nullable|string|max:255',
            'sqlite_path' => 'required_if:connection,sqlite|string|max:1024',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->only($this->safeDatabaseInputKeys()));
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated();

        if (! $this->canConnect($validated, $errorMessage)) {
            return back()
                ->withInput($request->only($this->safeDatabaseInputKeys()))
                ->withErrors(['database' => $errorMessage]);
        }

        session([
            'installer.database' => [
                'connection' => $validated['connection'],
                'host' => $validated['host'] ?? null,
                'port' => $validated['port'] ?? null,
                'database' => $validated['database'] ?? null,
                'sqlite_path' => $validated['sqlite_path'] ?? null,
            ],
            'installer.database_validated' => true,
        ]);

        return redirect()
            ->route('install.index', ['locale' => app()->getLocale()])
            ->with('success', 'Database connection validated.');
    }

    public function storeLanguage(Request $request): RedirectResponse
    {
        $this->forgetSensitiveInstallerData($request);

        if (! (bool) session('installer.database_validated', false)) {
            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['language' => 'Validate database connection first.']);
        }

        $validator = Validator::make($request->all(), [
            'language' => 'required|in:en,pl',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->only(['language']));
        }

        /** @var array{language: string} $validated */
        $validated = $validator->validated();

        session([
            'installer.language' => $validated['language'],
            'installer.language_selected' => true,
        ]);

        return redirect()
            ->route('install.index', ['locale' => app()->getLocale()])
            ->with('success', 'Default language saved.');
    }

    public function finalize(Request $request): RedirectResponse
    {
        $this->forgetSensitiveInstallerData($request);

        if (! (bool) session('installer.database_validated', false)) {
            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['finalize' => 'Validate database connection first.']);
        }

        if (! (bool) session('installer.language_selected', false)) {
            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['finalize' => 'Select default language first.']);
        }

        /** @var array<string, mixed> $dbConfig */
        $dbConfig = session('installer.database', []);
        $language = (string) session('installer.language', 'en');

        if ($dbConfig === []) {
            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['finalize' => 'Installer database configuration is missing.']);
        }

        $request->merge([
            'admin_name' => trim((string) $request->input('admin_name', '')),
            'admin_email' => Str::lower(trim((string) $request->input('admin_email', ''))),
        ]);

        $requiresDatabaseCredentials = in_array(
            $dbConfig['connection'] ?? null,
            ['mysql', 'pgsql'],
            true
        );

        $validator = Validator::make($request->all(), [
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'admin_password' => [
                'required',
                'confirmed',
                Password::min(12)->mixedCase()->letters()->numbers()->symbols(),
            ],
            'database_username' => [
                Rule::requiredIf($requiresDatabaseCredentials),
                'nullable',
                'string',
                'max:255',
            ],
            'database_password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->only(['admin_name', 'admin_email']));
        }

        /** @var array<string, mixed> $administrator */
        $administrator = $validator->validated();

        if ($requiresDatabaseCredentials) {
            $dbConfig['username'] = (string) $administrator['database_username'];
            $dbConfig['password'] = (string) ($administrator['database_password'] ?? '');
        }

        unset($administrator['database_username'], $administrator['database_password']);

        $finalizationLock = $this->acquireFinalizationLock();
        if ($finalizationLock === null) {
            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['finalize' => 'Installation is already being finalized. Try again shortly.']);
        }

        $installerLockToken = null;
        $databaseRuntimeState = null;
        $originalEnvironment = null;
        $environmentPersisted = false;

        try {
            if ($this->installationState->isInstalled()) {
                return redirect()->route('auth.login', ['locale' => app()->getLocale()]);
            }

            if (! $this->persistEnvironment($dbConfig, $language, $originalEnvironment, $errorMessage)) {
                return redirect()
                    ->route('install.index', ['locale' => app()->getLocale()])
                    ->withErrors(['finalize' => $errorMessage]);
            }
            $environmentPersisted = true;

            $databaseRuntimeState = $this->activateDatabaseConnection($dbConfig);

            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException('Installer migrations failed.');
            }

            if (Artisan::call('db:seed', ['--force' => true]) !== 0) {
                throw new RuntimeException('Installer seeding failed.');
            }

            DB::transaction(function () use ($administrator, $language, &$installerLockToken): void {
                if (User::query()->exists()) {
                    throw new RuntimeException('Application already has a user.');
                }

                $admin = new User([
                    'name' => $administrator['admin_name'],
                    'email' => $administrator['admin_email'],
                    'password' => $administrator['admin_password'],
                    'role' => 'admin',
                ]);
                $admin->forceFill(['email_verified_at' => now()]);
                $admin->save();

                $admin->assignRole('admin');
                $installerLockToken = $this->writeInstallerLock();
                $this->applyDefaultLanguage($language);
            });
        } catch (Throwable) {
            $this->removeInstallerLockIfOwned($installerLockToken);

            if ($environmentPersisted && $originalEnvironment !== null) {
                $this->restoreEnvironment($originalEnvironment);
            }

            $this->restoreDatabaseConnection($databaseRuntimeState);

            return redirect()
                ->route('install.index', ['locale' => app()->getLocale()])
                ->withErrors(['finalize' => 'Installation could not be completed. Verify the setup and try again.']);
        } finally {
            $this->releaseFinalizationLock($finalizationLock);
        }

        $request->session()->forget([
            'installer.database',
            'installer.database_validated',
            'installer.language',
            'installer.language_selected',
        ]);

        return redirect()
            ->route('auth.login', ['locale' => app()->getLocale()])
            ->with('success', 'Installation completed successfully.');
    }

    private function canConnect(array $validated, ?string &$errorMessage = null): bool
    {
        $connectionName = 'installer_probe';
        $errorMessage = null;

        $connectionConfig = $this->buildConnectionConfig($validated);
        if ($connectionConfig === []) {
            $errorMessage = 'Unsupported database driver.';

            return false;
        }

        try {
            Config::set("database.connections.{$connectionName}", $connectionConfig);
            DB::purge($connectionName);
            DB::connection($connectionName)->getPdo();
            DB::disconnect($connectionName);

            return true;
        } catch (Throwable) {
            $errorMessage = 'Could not connect to the database. Verify the connection settings and try again.';

            return false;
        } finally {
            DB::purge($connectionName);
            Config::set("database.connections.{$connectionName}", null);
        }
    }

    private function buildConnectionConfig(array $validated): array
    {
        return match ($validated['connection']) {
            'sqlite' => [
                'driver' => 'sqlite',
                'database' => $validated['sqlite_path'],
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'mysql' => [
                'driver' => 'mysql',
                'host' => $validated['host'],
                'port' => (string) $validated['port'],
                'database' => $validated['database'],
                'username' => $validated['username'],
                'password' => $validated['password'] ?? '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => true,
                'engine' => null,
            ],
            'pgsql' => [
                'driver' => 'pgsql',
                'host' => $validated['host'],
                'port' => (string) $validated['port'],
                'database' => $validated['database'],
                'username' => $validated['username'],
                'password' => $validated['password'] ?? '',
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'search_path' => 'public',
                'sslmode' => 'prefer',
            ],
            default => [],
        };
    }

    private function persistEnvironment(
        array $dbConfig,
        string $language,
        ?string &$originalContent = null,
        ?string &$errorMessage = null
    ): bool {
        $originalContent = null;
        $errorMessage = null;
        $envPath = (string) config('installer.env_file', base_path('.env'));

        if (! File::exists($envPath) || ! File::isWritable($envPath)) {
            $errorMessage = '.env file is missing or not writable.';

            return false;
        }

        $updates = [
            'APP_LOCALE' => $language,
            'DB_CONNECTION' => (string) ($dbConfig['connection'] ?? 'sqlite'),
            'DB_HOST' => (string) ($dbConfig['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($dbConfig['port'] ?? '3306'),
            'DB_DATABASE' => (string) (($dbConfig['connection'] ?? null) === 'sqlite'
                ? ($dbConfig['sqlite_path'] ?? database_path('database.sqlite'))
                : ($dbConfig['database'] ?? '')),
            'DB_USERNAME' => (string) ($dbConfig['username'] ?? ''),
            'DB_PASSWORD' => (string) ($dbConfig['password'] ?? ''),
        ];

        $content = File::get($envPath);
        $originalContent = $content;
        foreach ($updates as $key => $value) {
            $content = $this->setEnvValue($content, $key, $value);
        }

        if (File::put($envPath, $content) === false) {
            $errorMessage = '.env file could not be updated.';

            return false;
        }

        return true;
    }

    private function setEnvValue(string $content, string $key, string $value): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\"'], $value);
        $line = $key.'="'.$escaped.'"';
        $pattern = "/^{$key}=.*$/m";

        if (preg_match($pattern, $content) === 1) {
            return (string) preg_replace($pattern, $line, $content);
        }

        return rtrim($content).PHP_EOL.$line.PHP_EOL;
    }

    private function applyDefaultLanguage(string $language): void
    {
        if (! Schema::hasTable('languages')) {
            return;
        }

        DB::table('languages')->update(['is_default' => false]);
        DB::table('languages')->where('code', $language)->update(['is_default' => true]);
    }

    private function writeInstallerLock(): string
    {
        $lockFile = $this->installerLockPath();
        File::ensureDirectoryExists(dirname($lockFile));

        $token = bin2hex(random_bytes(32));
        $handle = @fopen($lockFile, 'x');

        if ($handle === false) {
            throw new RuntimeException('Installer lock could not be written.');
        }

        try {
            $written = fwrite($handle, $token);
            if ($written !== strlen($token) || ! fflush($handle)) {
                throw new RuntimeException('Installer lock could not be written.');
            }
        } catch (Throwable $exception) {
            fclose($handle);
            File::delete($lockFile);

            throw $exception;
        }

        fclose($handle);

        return $token;
    }

    private function removeInstallerLockIfOwned(?string $token): void
    {
        if ($token === null) {
            return;
        }

        $lockFile = $this->installerLockPath();

        try {
            if (File::isFile($lockFile) && hash_equals($token, File::get($lockFile))) {
                File::delete($lockFile);
            }
        } catch (Throwable) {
            // Fail closed: never delete a sentinel whose ownership cannot be proven.
        }
    }

    private function installerLockPath(): string
    {
        return (string) config('installer.lock_file', storage_path('app/installer.lock'));
    }

    /**
     * @param  array<string, mixed>  $dbConfig
     * @return array{previous_default: string, previous_target: mixed}|null
     */
    private function activateDatabaseConnection(array $dbConfig): ?array
    {
        $targetConfig = $this->buildConnectionConfig($dbConfig);
        if ($targetConfig === []) {
            throw new RuntimeException('Unsupported database driver.');
        }

        $previousDefault = DB::getDefaultConnection();
        $currentConfig = Config::get("database.connections.{$previousDefault}", []);

        if (is_array($currentConfig) && $this->connectionConfigMatches($currentConfig, $targetConfig)) {
            DB::connection($previousDefault)->getPdo();

            return null;
        }

        $targetConnection = 'installer_target';
        $state = [
            'previous_default' => $previousDefault,
            'previous_target' => Config::get("database.connections.{$targetConnection}"),
        ];

        try {
            Config::set("database.connections.{$targetConnection}", $targetConfig);
            DB::purge($targetConnection);
            DB::setDefaultConnection($targetConnection);
            DB::connection($targetConnection)->getPdo();

            return $state;
        } catch (Throwable $exception) {
            $this->restoreDatabaseConnection($state);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $currentConfig
     * @param  array<string, mixed>  $targetConfig
     */
    private function connectionConfigMatches(array $currentConfig, array $targetConfig): bool
    {
        foreach ($targetConfig as $key => $value) {
            if (($currentConfig[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    /** @param array{previous_default: string, previous_target: mixed}|null $state */
    private function restoreDatabaseConnection(?array $state): void
    {
        if ($state === null) {
            return;
        }

        try {
            DB::disconnect('installer_target');
            DB::purge('installer_target');
            Config::set('database.connections.installer_target', $state['previous_target']);
            DB::setDefaultConnection($state['previous_default']);
        } catch (Throwable) {
            // The installer remains open and the persistent environment was restored.
        }
    }

    private function restoreEnvironment(string $content): void
    {
        try {
            File::put((string) config('installer.env_file', base_path('.env')), $content);
        } catch (Throwable) {
            // Do not replace the original installation error with rollback detail.
        }
    }

    private function forgetSensitiveInstallerData(Request $request): void
    {
        $request->session()->forget([
            'installer.database.username',
            'installer.database.password',
            '_old_input.username',
            '_old_input.password',
            '_old_input.database_username',
            '_old_input.database_password',
            '_old_input.admin_password',
            '_old_input.admin_password_confirmation',
        ]);
    }

    /** @return list<string> */
    private function safeDatabaseInputKeys(): array
    {
        return ['connection', 'host', 'port', 'database', 'sqlite_path'];
    }

    /** @return resource|null */
    private function acquireFinalizationLock()
    {
        $lockFile = $this->installerLockPath().'.finalizing';

        try {
            File::ensureDirectoryExists(dirname($lockFile));
            $handle = fopen($lockFile, 'c');

            if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
                if (is_resource($handle)) {
                    fclose($handle);
                }

                return null;
            }

            return $handle;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param resource $handle */
    private function releaseFinalizationLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
