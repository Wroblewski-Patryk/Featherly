<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Models\Form;
use App\Models\Language;
use App\Models\Media;
use App\Models\Post;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminSearchEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_without_content_permission_has_no_search_control_and_cannot_query_it(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permission::findOrCreate('view-admin'));
        $this->actingAs($viewer)->withoutVite()
            ->get('/pl/admin')->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.can_search', false));

        $this->getJson('/pl/admin/search?query=Needle')->assertForbidden();
    }

    public function test_form_and_media_results_follow_the_permissions_of_their_destination(): void
    {
        Language::updateOrCreate(['code' => 'pl'], ['name' => 'Polski', 'is_active' => true]);
        $form = Form::factory()->create(['title' => ['pl' => 'Zapytanie ofertowe'], 'settings' => ['slug' => 'needle-form']]);
        $media = Media::create(['path' => 'samples/plik.jpg', 'alt_text' => 'Needle media', 'mime' => 'image/jpeg', 'size' => 100]);
        $settingsUser = User::factory()->create();
        $settingsUser->givePermissionTo(Permission::findOrCreate('view-admin'), Permission::findOrCreate('manage-settings'));
        $editor = User::factory()->create();
        $editor->givePermissionTo(Permission::findOrCreate('view-admin'), Permission::findOrCreate('manage-content'));

        $search = '/pl/admin/search?query=needle';
        $this->actingAs($settingsUser)->withoutVite()->get('/pl/admin')->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.can_search', true));
        $this->getJson($search)->assertOk()
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.type', 'form')
            ->assertJsonPath('data.results.0.id', $form->id)
            ->assertJsonPath('data.results.0.url', route('admin.forms.edit', ['locale' => 'pl', 'form' => $form->id]));
        $this->get('/pl/admin/media?preview='.$media->id)->assertForbidden();

        $result = $this->actingAs($editor)->getJson($search)->assertOk()
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.type', 'media')
            ->assertJsonPath('data.results.0.id', $media->id)
            ->assertJsonPath('data.results.0.title', 'Needle media');
        $this->get($result->json('data.results.0.url'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('previewMedia.id', $media->id));
    }

    public function test_search_returns_only_modules_and_records_the_editor_can_open(): void
    {
        Language::updateOrCreate(['code' => 'pl'], ['name' => 'Polski', 'is_active' => true]);
        $editor = User::factory()->create();
        $editor->givePermissionTo(Permission::findOrCreate('view-admin'), Permission::findOrCreate('manage-content'));
        $allowedPage = Page::factory()->create(['title' => ['pl' => 'Needle strona publiczna']]);
        $deniedPage = Page::factory()->create(['title' => ['pl' => 'Needle wyłączony rekord']]);
        Project::factory()->create(['title' => ['pl' => 'Needle wyłączony moduł']]);

        Gate::before(function (User $user, string $ability, array $arguments) use ($deniedPage) {
            $target = $arguments[0] ?? null;
            if (($ability === 'viewAny' && $target === Project::class)
                || ($ability === 'update' && $target instanceof Page && $target->is($deniedPage))) {
                return false;
            }

            return null;
        });

        $this->actingAs($editor)->getJson('/pl/admin/search?query=Needle')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.id', $allowedPage->id)
            ->assertJsonPath('data.results.0.type', 'page');
    }

    public function test_admin_search_endpoint_returns_typed_results_for_base_modules(): void
    {
        $admin = User::factory()->admin()->create();

        Page::factory()->create([
            'title' => ['en' => 'Needle page', 'pl' => 'Needle strona'],
            'slug' => ['en' => 'needle-page', 'pl' => 'needle-strona'],
            'status' => 'published',
        ]);

        Post::factory()->create([
            'title' => ['en' => 'Needle post', 'pl' => 'Needle wpis'],
            'slug' => ['en' => 'needle-post', 'pl' => 'needle-wpis'],
            'status' => 'published',
        ]);

        Project::factory()->create([
            'title' => ['en' => 'Needle project', 'pl' => 'Needle projekt'],
            'slug' => ['en' => 'needle-project', 'pl' => 'needle-projekt'],
            'status' => 'published',
        ]);

        $response = $this->actingAs($admin)->getJson(route('admin.search.index', [
            'query' => 'Needle',
            'limit' => 10,
        ]));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.meta.query', 'Needle');

        $types = collect($response->json('data.results'))->pluck('type')->values()->all();
        $this->assertContains('page', $types);
        $this->assertContains('post', $types);
        $this->assertContains('project', $types);
    }
}
