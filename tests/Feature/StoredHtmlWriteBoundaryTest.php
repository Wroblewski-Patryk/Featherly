<?php

namespace Tests\Feature;

use App\Models\ComposedBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\Template;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoredHtmlWriteBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    #[DataProvider('persistenceRootProvider')]
    public function test_current_root_sanitizes_create_update_and_revision_snapshot(string $root): void
    {
        $createTree = $this->unsafeTree('Created');
        $createResponse = $this->actingAs($this->admin)->post(
            $this->storeRoute($root),
            $this->payload($root, $createTree, 'created'),
        );
        $createResponse->assertRedirect();

        $model = $this->latestModel($root);
        $this->assertSame('<p>Created</p>', data_get($model->content, '0.content.text'));

        $model->forceFill(['content' => $this->unsafeTree('Legacy')])->saveQuietly();

        $updateResponse = $this->actingAs($this->admin)->put(
            $this->updateRoute($root, $model),
            $this->payload($root, $this->unsafeTree('Updated'), 'updated'),
        );
        $updateResponse->assertRedirect();

        $model->refresh();
        $this->assertSame('<p>Updated</p>', data_get($model->content, '0.content.text'));

        $revision = $model->revisions()->latest('id')->firstOrFail();
        $this->assertSame('<p>Legacy</p>', data_get($revision->content, '0.content.text'));
    }

    public function test_write_boundary_rejects_invalid_html_field_type_without_persistence(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.pages.store'), [
            'title' => ['en' => 'Invalid', 'pl' => 'Invalid'],
            'slug' => ['en' => 'invalid', 'pl' => 'invalid'],
            'content' => [[
                'type' => 'paragraph',
                'content' => ['text' => ['not', 'localized', 'html']],
            ]],
            'status' => 'draft',
        ]);

        $response->assertSessionHasErrors('content.0.content.text');
        $this->assertDatabaseMissing('pages', ['slug->en' => 'invalid']);
    }

    /** @return iterable<string, array{string}> */
    public static function persistenceRootProvider(): iterable
    {
        foreach (['page', 'post', 'project', 'template', 'composed_block'] as $root) {
            yield $root => [$root];
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function unsafeTree(string $label): array
    {
        return [[
            'id' => strtolower($label),
            'type' => 'paragraph',
            'content' => [
                'text' => '<section><p onclick="alert(1)">'.$label.'</p></section><script>alert(2)</script>',
            ],
        ]];
    }

    /** @param array<int, array<string, mixed>> $content @return array<string, mixed> */
    private function payload(string $root, array $content, string $suffix): array
    {
        $base = [
            'title' => ['en' => ucfirst($suffix), 'pl' => ucfirst($suffix)],
            'content' => $content,
        ];

        return match ($root) {
            'page' => $base + [
                'slug' => ['en' => 'page-'.$suffix, 'pl' => 'page-'.$suffix],
                'status' => 'draft',
            ],
            'post' => $base + [
                'slug' => ['en' => 'post-'.$suffix, 'pl' => 'post-'.$suffix],
                'status' => 'draft',
            ],
            'project' => $base + [
                'slug' => ['en' => 'project-'.$suffix, 'pl' => 'project-'.$suffix],
                'description' => ['en' => 'Description', 'pl' => 'Description'],
                'status' => 'draft',
            ],
            'template' => $base + [
                'type' => 'header',
                'is_active' => true,
                'is_default' => false,
            ],
            'composed_block' => $base + [
                'slug' => 'composed-'.$suffix,
                'settings' => [],
                'is_active' => true,
            ],
            default => throw new \LogicException("Unsupported root [$root]."),
        };
    }

    private function storeRoute(string $root): string
    {
        return match ($root) {
            'page' => route('admin.pages.store'),
            'post' => route('admin.posts.store'),
            'project' => route('admin.projects.store'),
            'template' => route('admin.templates.store'),
            'composed_block' => route('admin.composed-blocks.store'),
            default => throw new \LogicException("Unsupported root [$root]."),
        };
    }

    private function updateRoute(string $root, Model $model): string
    {
        return match ($root) {
            'page' => route('admin.pages.update', $model),
            'post' => route('admin.posts.update', $model),
            'project' => route('admin.projects.update', $model),
            'template' => route('admin.templates.update', $model),
            'composed_block' => route('admin.composed-blocks.update', $model),
            default => throw new \LogicException("Unsupported root [$root]."),
        };
    }

    private function latestModel(string $root): Model
    {
        $modelClass = match ($root) {
            'page' => Page::class,
            'post' => Post::class,
            'project' => Project::class,
            'template' => Template::class,
            'composed_block' => ComposedBlock::class,
            default => throw new \LogicException("Unsupported root [$root]."),
        };

        return $modelClass::query()->latest('id')->firstOrFail();
    }
}
