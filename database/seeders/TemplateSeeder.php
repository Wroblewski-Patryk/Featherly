<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class TemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Header Template
        \App\Models\Template::updateOrCreate([
            'type' => 'header',
            'is_default' => true,
        ], [
            'title' => [
                'pl' => 'Główny Nagłówek',
                'en' => 'Main Header',
            ],
            'type' => 'header',
            'is_active' => true,
            'is_default' => true,
            'is_system' => true,
            'content' => [
                [
                    'id' => 'system_header_navbar',
                    'type' => 'navbar',
                    'content' => [
                        'logo' => null,
                        'menu_id' => null,
                    ],
                    'appearance' => [
                        'backgroundColor' => '#ffffff',
                        'sticky' => true,
                    ],
                ],
            ],
        ]);

        // 2. Footer Template
        \App\Models\Template::updateOrCreate([
            'type' => 'footer',
            'is_default' => true,
        ], [
            'title' => [
                'pl' => 'Główna Stopka',
                'en' => 'Main Footer',
            ],
            'type' => 'footer',
            'is_active' => true,
            'is_default' => true,
            'is_system' => true,
            'content' => [
                [
                    'id' => 'system_footer_standard',
                    'type' => 'footer_standard',
                    'content' => [
                        'copyright' => '© 2024 Featherly CMS',
                    ],
                    'appearance' => [
                        'backgroundColor' => '#1f2937',
                        'textColor' => '#ffffff',
                    ],
                ],
            ],
        ]);

        // 3. Default Page Template (The "Master" Page Layout)
        \App\Models\Template::updateOrCreate([
            'type' => 'page',
            'is_default' => true,
        ], [
            'title' => [
                'pl' => 'Główny Szablon Strony',
                'en' => 'Main Page Template',
            ],
            'type' => 'page',
            'is_active' => true,
            'is_default' => true,
            'is_system' => true,
            'content' => [
                [
                    'id' => 'system_page_header_slot',
                    'type' => 'header_slot',
                    'content' => [],
                    'appearance' => [],
                ],
                [
                    'id' => 'system_page_content_slot',
                    'type' => 'content_slot',
                    'content' => [],
                    'appearance' => [
                        'paddingTop' => '2rem',
                        'paddingBottom' => '2rem',
                        'container' => true,
                    ],
                ],
                [
                    'id' => 'system_page_footer_slot',
                    'type' => 'footer_slot',
                    'content' => [],
                    'appearance' => [],
                ],
            ],
        ]);
    }
}
