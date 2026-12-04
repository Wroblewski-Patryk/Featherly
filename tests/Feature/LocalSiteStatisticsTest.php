<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\SiteStatistics;
use Database\Seeders\SpatieRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocalSiteStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 Example Browser'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true, 'is_default' => true]);
        Language::create(['code' => 'pl', 'name' => 'Polski', 'is_active' => true]);
        $this->travelTo(now('UTC')->setDate(2026, 12, 4)->setTime(10, 0));
    }

    public function test_counter_starts_off_and_aggregates_paths_without_query_strings_or_referrer_details(): void
    {
        $page = Page::factory()->create(['status' => 'published', 'slug' => ['en' => 'contact', 'pl' => 'kontakt']]);
        Setting::create(['key' => 'home_page_id', 'value' => $page->id]);
        $this->get('/en', self::BROWSER)->assertOk();
        $this->assertDatabaseCount('site_view_totals', 0);

        Setting::create(['key' => SiteStatistics::SETTING, 'value' => true]);
        $headers = self::BROWSER + ['Referer' => 'https://www.google.pl/search?q=do-not-record'];
        $this->get('/en/contact?personal_value=must-not-appear', $headers)->assertOk();
        $this->get('/en/contact?other=ignored', $headers)->assertOk();
        $this->get('/pl/kontakt', self::BROWSER)->assertOk();
        $this->assertDatabaseCount('site_view_totals', 2);
        $this->assertDatabaseHas('site_view_totals', ['day' => '2026-12-04', 'locale' => 'en', 'path' => '/en/contact', 'source' => 'search', 'view_count' => 2]);
        $this->assertDatabaseHas('site_view_totals', ['locale' => 'pl', 'path' => '/pl/kontakt', 'source' => 'direct', 'view_count' => 1]);
        $this->assertStringNotContainsString('do-not-record', json_encode(DB::table('site_view_totals')->get()));
        $this->assertStringNotContainsString('personal_value', json_encode(DB::table('site_view_totals')->get()));
    }

    public function test_ignores_redirect_errors_preview_bot_inertia_prefetch_and_privacy_signals(): void
    {
        Page::factory()->create(['status' => 'published', 'slug' => ['en' => 'contact']]);
        $admin = User::factory()->admin()->create();
        Setting::create(['key' => SiteStatistics::SETTING, 'value' => true]);
        $this->actingAs($admin)->get('/en/contact', self::BROWSER)->assertOk(); // Exclude signed-in operators.
        Auth::logout();
        $this->get('/contact', self::BROWSER)->assertRedirect('/en/contact');
        $this->get('/en/does-not-exist', self::BROWSER)->assertNotFound();
        $this->head('/en/contact', self::BROWSER)->assertOk();
        $this->get('/en/contact', ['User-Agent' => 'Googlebot'])->assertOk();
        $this->get('/en/contact', self::BROWSER + ['Sec-Purpose' => 'prefetch;prerender'])->assertOk();
        $this->get('/en/contact', self::BROWSER + ['Sec-GPC' => '1'])->assertOk();
        $this->get('/en/contact', self::BROWSER + ['DNT' => '1'])->assertOk();
        $this->get('/en/contact?preview=1', self::BROWSER)->assertOk();
        $version = (string) app(HandleInertiaRequests::class)->version(Request::create('/en/contact'));
        $this->get('/en/contact', self::BROWSER + [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Public/Page', 'X-Inertia-Partial-Data' => 'page',
        ])->assertOk();
        $this->get('/en/contact', self::BROWSER + ['X-Inertia' => 'true', 'X-Inertia-Version' => 'old-assets'])->assertStatus(409);
        $this->assertDatabaseCount('site_view_totals', 0);
        $this->get('/en/contact', self::BROWSER + [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'Sec-Fetch-Dest' => 'empty',
        ])->assertOk();
        $this->assertDatabaseHas('site_view_totals', ['path' => '/en/contact', 'view_count' => 1]);
    }

    public function test_counts_a_published_blog_detail_and_reports_only_the_selected_language_and_days(): void
    {
        $this->seed(SpatieRoleSeeder::class);
        $archive = Page::factory()->create(['status' => 'published', 'slug' => ['en' => 'blog', 'pl' => 'blog']]);
        Setting::create(['key' => 'blog_page_id', 'value' => $archive->id]);
        Post::factory()->create(['status' => 'published', 'slug' => ['en' => 'hello', 'pl' => 'czesc']]);
        Setting::create(['key' => SiteStatistics::SETTING, 'value' => true]);
        $this->get('/en/blog/hello', self::BROWSER)->assertOk();
        $this->get('/pl/blog/czesc', self::BROWSER)->assertOk();
        $this->travel(1)->days();
        $this->get('/pl/blog/czesc', self::BROWSER)->assertOk();

        $url = route('admin.statistics.index', ['locale' => 'en']);
        $this->actingAs(User::factory()->editor()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->get($url.'?from=2026-12-03&to=2026-12-04&content_locale=pl')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Statistics/Index')
                ->where('enabled', true)->where('report.views', 1)->where('report.paths', 1)
                ->where('report.days', [['date' => '2026-12-03', 'views' => 0], ['date' => '2026-12-04', 'views' => 1]])
                ->where('report.top', [['path' => '/pl/blog/czesc', 'views' => 1]]));
        $this->getJson($url.'?from=2024-12-01&to=2026-12-04')->assertUnprocessable();
        $this->from($url)->patch(route('admin.statistics.store'), ['enabled' => false])->assertRedirect($url);
        Auth::logout();
        $this->get('/en/blog/hello', self::BROWSER)->assertOk();
        $this->assertSame(3, (int) DB::table('site_view_totals')->sum('view_count'));
    }

    public function test_a_coming_soon_document_is_not_a_counted_page_view(): void
    {
        $soon = Page::factory()->create(['status' => 'published', 'slug' => ['en' => 'coming-soon']]);
        Page::factory()->create(['status' => 'planned', 'published_at' => now()->addDay(), 'slug' => ['en' => 'not-yet']]);
        Setting::create(['key' => 'coming_soon_page_id', 'value' => $soon->id]);
        Setting::create(['key' => SiteStatistics::SETTING, 'value' => true]);
        $this->get('/en/not-yet', self::BROWSER)->assertOk();
        $this->get('/en/coming-soon', self::BROWSER)->assertOk();
        $this->assertDatabaseCount('site_view_totals', 0);
    }
}
