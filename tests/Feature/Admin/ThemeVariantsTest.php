<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ThemeVariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_palette_and_block_defaults_are_saved_independently(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('admin.theme.store'), [
            'apply_palette' => true,
            'globals' => [
                'colors' => ['primary' => '#112233'],
                'appearance' => [
                    'mode' => 'system',
                    'darkColors' => ['primary' => '#abcdef'],
                    'lightComponents' => ['radius-field' => 5],
                    'darkComponents' => ['radius-field' => 12],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('admin.theme.blocks.update', 'heading'), [
            'style' => ['fontWeight' => '800', 'fontSize' => '24px', 'htmlId' => 'not-a-style-default'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.theme.store'), [
            'section' => 'sizes',
            'globals' => ['layout' => ['maxWidth' => '1100px']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $config = Setting::query()->where('key', 'theme_config')->firstOrFail()->value;
        $this->assertSame('system', $config['globals']['appearance']['mode']);
        $this->assertSame('#abcdef', $config['globals']['appearance']['darkColors']['primary']);
        $this->assertSame(12, $config['globals']['appearance']['darkComponents']['radius-field']);
        $this->assertSame(['fontSize' => '24px', 'fontWeight' => '800'], $config['block_defaults']['heading']);
        $this->get(route('admin.theme.colors'))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Admin/Theme/Colors')->where('themeConfig.globals.colors.primary', '#112233'));
        $this->get(route('admin.theme.blocks.edit', 'heading'))->assertOk()->assertInertia(fn (Assert $view) => $view
            ->component('Admin/Theme/EditBlock')->where('styleDefaults.fontSize', '24px'));
    }
}
