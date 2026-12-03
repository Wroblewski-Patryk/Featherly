<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmptyPageDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_private_page_without_blocks(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['explicit' => ['status' => 'draft'], 'default' => []] as $suffix => $status) {
            $slug = 'empty-page-'.$suffix;
            $response = $this->actingAs($admin)->postJson(route('admin.pages.store'), [
                ...$this->pagePayload($slug),
                ...$status,
                'content' => [],
            ]);

            $response->assertRedirect();
            $page = Page::query()->where('slug->en', $slug)->sole();
            $response->assertRedirect(route('admin.pages.edit', $page));
            $this->assertSame('draft', $page->status);
            $this->assertSame([], json_decode($page->getRawOriginal('content'), true, flags: JSON_THROW_ON_ERROR));
        }
    }

    public function test_empty_blocks_cannot_publish_a_new_page_and_draft_content_must_be_an_array(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            ['status' => 'published', 'content' => []],
            ['status' => 'draft'],
            ['status' => 'draft', 'content' => 'not an array'],
        ] as $invalid) {
            $this->postJson(route('admin.pages.store'), [...$this->pagePayload('invalid-page'), ...$invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('content');
        }

        $this->assertDatabaseCount('pages', 0);
    }

    private function pagePayload(string $slug): array
    {
        return ['title' => ['en' => 'New page'], 'slug' => ['en' => $slug]];
    }
}
