<?php

namespace Tests\Feature;

use App\Exceptions\StoredHtmlSanitizationException;
use App\Models\ApiToken;
use App\Models\ComposedBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\Revision;
use App\Models\Template;
use App\Models\User;
use App\Services\BlockContentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoredHtmlReadBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    #[DataProvider('restorableRootProvider')]
    public function test_current_revision_restore_paths_sanitize_restored_and_backup_content(string $root): void
    {
        $model = $this->makeRestorableModel($root, $this->unsafeTree('Current'));
        $revision = $model->revisions()->create([
            'content' => $this->unsafeTree('Restored'),
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->post($this->restoreRoute($root, $model, $revision));
        $response->assertRedirect();

        $model->refresh();
        $this->assertSame('<p>Restored</p>', data_get($model->content, '0.content.text'));

        $backup = $model->revisions()->latest('id')->firstOrFail();
        $this->assertSame('<p>Current</p>', data_get($backup->content, '0.content.text'));
    }

    public function test_template_reference_resolution_sanitizes_legacy_template_content(): void
    {
        $template = Template::factory()->create(['content' => $this->unsafeTree('Resolved')]);
        $content = [[
            'type' => 'template_reference',
            'content' => ['template_id' => $template->id],
        ]];

        $resolved = app(BlockContentService::class)->resolveReferences($content);

        $this->assertSame(
            '<p>Resolved</p>',
            data_get($resolved, '0.content.template_content.0.content.text'),
        );
    }

    public function test_shared_composed_block_library_is_sanitized(): void
    {
        ComposedBlock::create([
            'title' => ['en' => 'Unsafe legacy block', 'pl' => 'Unsafe legacy block'],
            'slug' => 'unsafe-legacy-block',
            'content' => $this->unsafeTree('Shared'),
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.blocks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('composed_blocks_library.0.content.0.content.text', '<p>Shared</p>'));
    }

    public function test_headless_export_sanitizes_legacy_html_for_all_supported_types(): void
    {
        Page::factory()->create($this->headlessAttributes('Page'));
        Post::factory()->create($this->headlessAttributes('Post'));
        Project::factory()->create($this->headlessAttributes('Project') + [
            'description' => ['en' => 'Description', 'pl' => 'Description'],
        ]);

        $plainToken = 'stored-html-read-token';
        ApiToken::create([
            'name' => 'Stored HTML Read',
            'token_hash' => hash('sha256', $plainToken),
            'scopes' => ['headless:read'],
        ]);

        foreach (['page' => 'Page', 'post' => 'Post', 'project' => 'Project'] as $type => $label) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer '.$plainToken,
            ])->getJson(route('headless.content-export', [
                'type' => $type,
                'status' => 'published',
                'locale' => 'en',
            ]));

            $response
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('export.type', $type)
                ->assertJsonPath('export.status', 'published')
                ->assertJsonPath('export.locale', 'en')
                ->assertJsonPath('export.items.0.content.0.content.text', '<p>'.$label.'</p>')
                ->assertJsonStructure(['export' => ['items', 'meta', 'links']]);
        }
    }

    public function test_headless_export_fails_closed_with_redacted_log_context(): void
    {
        $page = Page::factory()->create([
            ...$this->headlessAttributes('Unsafe'),
            'content' => [[
                'type' => 'custom_code',
                'content' => ['html' => '<p>Safe</p>', 'js' => 'alert(1)'],
            ]],
        ]);

        $plainToken = 'stored-html-fail-closed-token';
        ApiToken::create([
            'name' => 'Stored HTML Fail Closed',
            'token_hash' => hash('sha256', $plainToken),
            'scopes' => ['headless:read'],
        ]);

        Log::spy();

        $this->withHeaders([
            'Authorization' => 'Bearer '.$plainToken,
        ])->getJson(route('headless.content-export', [
            'type' => 'page',
            'status' => 'published',
        ]))
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Content export could not be completed.');

        Log::shouldHaveReceived('error')
            ->once()
            ->with(
                'Stored HTML sanitization failed during content export.',
                [
                    'record_id' => $page->id,
                    'policy_version' => 'stored-html-v1',
                    'error_class' => StoredHtmlSanitizationException::class,
                ],
            );
    }

    /** @return iterable<string, array{string}> */
    public static function restorableRootProvider(): iterable
    {
        foreach (['page', 'post', 'template'] as $root) {
            yield $root => [$root];
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function unsafeTree(string $label): array
    {
        return [[
            'type' => 'paragraph',
            'content' => [
                'text' => '<section><p onmouseover="alert(1)">'.$label.'</p></section><script>alert(2)</script>',
            ],
        ]];
    }

    /** @param array<int, array<string, mixed>> $content */
    private function makeRestorableModel(string $root, array $content): Model
    {
        return match ($root) {
            'page' => Page::factory()->create(['content' => $content]),
            'post' => Post::factory()->create(['content' => $content]),
            'template' => Template::factory()->create(['content' => $content]),
            default => throw new \LogicException("Unsupported root [$root]."),
        };
    }

    private function restoreRoute(string $root, Model $model, Revision $revision): string
    {
        return match ($root) {
            'page' => route('admin.pages.revisions.restore', ['page' => $model, 'revision' => $revision]),
            'post' => route('admin.posts.revisions.restore', ['post' => $model, 'revision' => $revision]),
            'template' => route('admin.templates.revisions.restore', ['template' => $model, 'revision' => $revision]),
            default => throw new \LogicException("Unsupported root [$root]."),
        };
    }

    /** @return array<string, mixed> */
    private function headlessAttributes(string $label): array
    {
        $slug = strtolower($label);

        return [
            'title' => ['en' => $label, 'pl' => $label],
            'slug' => ['en' => $slug, 'pl' => $slug],
            'content' => $this->unsafeTree($label),
            'status' => 'published',
            'published_at' => now(),
        ];
    }
}
