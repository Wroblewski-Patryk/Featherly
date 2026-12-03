<?php

namespace App\Providers;

use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\User;
use App\Policies\ContentPolicy;
use App\Policies\UserPolicy;
use App\Security\StoredHtmlV1AttributeSanitizer;
use App\Services\AdminSearch\AdminSearchManager;
use App\Services\AdminSearch\Providers\PageSearchProvider;
use App\Services\AdminSearch\Providers\PostSearchProvider;
use App\Services\AdminSearch\Providers\ProjectSearchProvider;
use App\Services\StoredHtmlSanitizer;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerStoredHtmlSanitizer();

        $this->app->singleton(AdminSearchManager::class, fn () => new AdminSearchManager([
            app(PageSearchProvider::class),
            app(PostSearchProvider::class),
            app(ProjectSearchProvider::class),
        ]));
    }

    private function registerStoredHtmlSanitizer(): void
    {
        $this->app->singleton(StoredHtmlV1AttributeSanitizer::class, fn () => new StoredHtmlV1AttributeSanitizer(
            config('stored_html.allowed_link_schemes'),
            (int) config('stored_html.max_decode_iterations'),
        ));

        $this->app->singleton(HtmlSanitizerInterface::class, function ($app) {
            $config = (new HtmlSanitizerConfig)
                ->withMaxInputLength((int) config('stored_html.max_html_length'))
                ->allowLinkSchemes(config('stored_html.allowed_link_schemes'))
                ->allowRelativeLinks()
                ->withAttributeSanitizer($app->make(StoredHtmlV1AttributeSanitizer::class));

            foreach (config('stored_html.allowed_elements') as $element) {
                $attributes = $element === 'a' ? ['href', 'title', 'target'] : [];
                $config = $config->allowElement($element, $attributes);
            }

            foreach (config('stored_html.passive_unwrap_elements') as $element) {
                $config = $config->blockElement($element);
            }

            foreach (config('stored_html.drop_subtree_elements') as $element) {
                $config = $config->dropElement($element);
            }

            return new HtmlSanitizer($config);
        });

        $this->app->singleton(StoredHtmlSanitizer::class, fn ($app) => new StoredHtmlSanitizer(
            $app->make(HtmlSanitizerInterface::class),
            (int) config('stored_html.max_html_length'),
            (int) config('stored_html.max_tree_depth'),
            (string) config('stored_html.policy_version'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $rootUrl = config('app.url');

        if (app()->environment('production') || str_starts_with((string) $rootUrl, 'https://')) {
            URL::forceScheme('https');

            if (str_starts_with((string) $rootUrl, 'https://')) {
                URL::forceRootUrl((string) $rootUrl);
            }
        }

        Gate::policy(Page::class, ContentPolicy::class);
        Gate::policy(Post::class, ContentPolicy::class);
        Gate::policy(Project::class, ContentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::define('search-admin', static fn (User $user): bool => $user->canAny(['manage-content', 'manage-settings']));

        // Implicitly grant "admin" role all permissions
        Gate::before(function ($user, $ability) {
            return $user->hasRole('admin') ? true : null;
        });

        ResetPasswordNotification::createUrlUsing(function (object $notifiable, string $token) {
            return route('auth.password.reset', [
                'locale' => app()->getLocale(),
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });

        $this->registerSlowQueryProfiler();
    }

    protected function registerSlowQueryProfiler(): void
    {
        if (! config('performance.query_profiling.enabled', false)) {
            return;
        }

        $threshold = max(1, (int) config('performance.query_profiling.slow_query_threshold_ms', 75));

        DB::listen(function ($query) use ($threshold) {
            if ($query->time < $threshold) {
                return;
            }

            $requestContext = [];

            if (app()->runningInConsole()) {
                $requestContext['context'] = 'console';
            } else {
                $request = request();
                $requestContext = [
                    'context' => 'http',
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'request_id' => $request->headers->get('X-Request-Id'),
                ];
            }

            Log::warning('Slow query detected', [
                'sql' => $query->sql,
                'bindings' => $query->bindings,
                'time_ms' => $query->time,
                'connection' => $query->connectionName,
                ...$requestContext,
            ]);
        });
    }
}
