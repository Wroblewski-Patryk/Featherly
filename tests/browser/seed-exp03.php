<?php

use App\Models\Page;
use App\Models\Setting;
use App\Models\Template;

if (config('database.default') !== 'sqlite'
    || basename((string) config('database.connections.sqlite.database')) !== 'featherly-exp03-qa.sqlite') {
    throw new RuntimeException('This fixture requires the isolated SQLite database.');
}

$publish = static function (string $slug, array $blocks): void {
    Page::create([
        'title' => ['pl' => $slug, 'en' => $slug],
        'slug' => ['pl' => $slug, 'en' => $slug],
        'status' => 'published',
        'published_at' => now()->subMinute(),
        'content' => ['pl' => $blocks, 'en' => $blocks],
    ]);
};
$block = fn (string $type, string $id, array $content, array $style = []) => compact('type', 'id', 'content')
    + ['children' => [], 'settings' => ['style' => $style]];

$publish('fe-map-qa-exp03', [
    $block('map', 'map-qa-osm', ['provider' => 'osm', 'latitude' => 46.9481, 'longitude' => 7.4474,
        'height' => 320, 'address' => ['pl' => 'Berno QA OSM', 'en' => 'Bern QA OSM']]),
    $block('map', 'map-qa-google', ['provider' => 'google', 'embed' => 'https://www.google.com/maps/embed?pb=!qa',
        'address' => ['pl' => 'Berno QA Google', 'en' => 'Bern QA Google']]),
    $block('map', 'map-qa-link', ['provider' => 'link', 'address' => ['pl' => 'Berno QA trasa', 'en' => 'Bern QA directions']]),
]);
foreach (['manual', 'delay', 'scroll'] as $trigger) {
    $slug = 'fe-popup-qa-exp03-'.$trigger;
    $content = [
        $block('paragraph', $trigger.'-message', ['text' => 'Testowy komunikat popupu']),
        $block('button', $trigger.'-close', ['label' => 'Zamknij z treści', 'url' => '#popup-close']),
    ];
    $popup = Template::create([
        'title' => ['pl' => $slug, 'en' => $slug], 'type' => 'popup', 'is_active' => true, 'is_default' => false,
        'content' => ['pl' => $content, 'en' => $content],
        'popup_rules' => ['scope' => 'paths', 'paths' => ['/'.$slug], 'trigger' => $trigger, 'delay' => 2,
            'scroll' => 45, 'frequency' => 'session'],
    ]);
    $publish($slug, [
        $block('button', $trigger.'-open', ['label' => 'Otwórz popup QA', 'url' => '#popup-'.$popup->id]),
        $block('paragraph', $trigger.'-scroll', ['text' => 'Scroll fixture'], ['minHeight' => '2400px']),
    ]);
}
Setting::updateOrCreate(['key' => 'theme_colors'], ['value' => ['primary' => '#123456']]);
Setting::updateOrCreate(['key' => 'theme_config'], ['value' => [
    'globals' => [
        'appearance' => ['mode' => 'system', 'darkColors' => ['primary' => '#abc123'],
            'lightComponents' => ['radius-field' => 5], 'darkComponents' => ['radius-field' => 10]],
    ],
    'block_defaults' => ['heading' => ['fontSize' => '28px']],
]]);
