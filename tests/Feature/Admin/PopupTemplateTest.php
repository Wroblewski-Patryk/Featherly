<?php

namespace Tests\Feature\Admin;

use App\Models\Template;
use App\Models\User;
use App\Services\BlockContentService;
use App\Services\PublicPopups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PopupTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $rules = []): array
    {
        return [
            'title' => ['pl' => 'Komunikat testowy', 'en' => 'Test notice'],
            'type' => 'popup',
            'is_active' => true,
            'is_default' => true,
            'content' => ['pl' => [['id' => 'popup-test', 'type' => 'paragraph', 'content' => ['text' => ['pl' => 'Treść']], 'children' => []]]],
            'popup_rules' => array_replace(['scope' => 'paths', 'paths' => ['/kontakt'], 'trigger' => 'delay', 'delay' => 2, 'frequency' => 'session'], $rules),
        ];
    }

    public function test_popup_creation_and_index_use_the_template_editor_and_permission(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create())->post(route('admin.templates.store'), $this->payload())->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.templates.create', ['type' => 'popup']))->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia->component('Admin/Templates/Edit')->where('template.type', 'popup')->where('template.is_active', false));
        $this->post(route('admin.templates.store'), $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $popup = Template::whereType('popup')->sole();
        $this->assertFalse($popup->is_default);
        $this->assertTrue($popup->is_active);
        $this->assertSame(['/kontakt'], $popup->popup_rules['paths']);
        $this->get(route('admin.templates.popups.index'))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('Admin/Templates/Index')->where('popupsOnly', true)->where('templates.data.0.id', $popup->id));
        $this->putJson(route('admin.templates.update', $popup), [...$this->payload(), 'type' => 'header'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    public function test_only_active_matching_popups_are_given_to_the_public_renderer(): void
    {
        app()->setLocale('pl');
        $matching = Template::create($this->payload());
        Template::create($this->payload(['paths' => ['/blog']]));
        Template::create([...$this->payload(), 'is_active' => false]);
        $home = Template::create($this->payload(['scope' => 'home', 'trigger' => 'manual']));
        $service = app(PublicPopups::class);
        $matches = $service->forRequest(Request::create('/pl/kontakt?source=qa'));
        $this->assertSame([$matching->id], array_column($matches, 'id'));
        $this->assertSame('Komunikat testowy', $matches[0]['title']);
        $this->assertArrayNotHasKey('paths', $matches[0]);
        $this->assertSame([$home->id], array_column($service->forRequest(Request::create('/pl/')), 'id'));
        $this->assertSame([], $service->forRequest(Request::create('/pl/kontakt/inna')));
        $reference = app(BlockContentService::class)->resolveReferences([[
            'type' => 'template_reference', 'content' => ['template_id' => $matching->id],
        ]]);
        $this->assertArrayNotHasKey('template_content', $reference[0]['content']);
    }

    public function test_invalid_paths_and_out_of_range_triggers_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(route('admin.templates.store'), $this->payload(['paths' => ['https://example.test'], 'delay' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['popup_rules.paths.0', 'popup_rules.delay']);
        $this->postJson(route('admin.templates.store'), $this->payload(['trigger' => 'scroll', 'scroll' => 101]))
            ->assertUnprocessable()->assertJsonValidationErrors('popup_rules.scroll');
    }
}
