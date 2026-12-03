<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Translation;
use App\Support\ThemeAppearance;
use App\Support\ThemeBlockAppearance;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ThemeController extends Controller
{
    private function getThemeConfig()
    {
        $defaultConfig = [
            'globals' => [
                'colors' => [
                    'primary' => '#570df8',
                    'secondary' => '#f000b8',
                    'accent' => '#37cdbe',
                    'neutral' => '#3d4451',
                    'base-100' => '#ffffff',
                    'info' => '#3abff8',
                    'success' => '#36d399',
                    'warning' => '#fbbd23',
                    'error' => '#f87272',
                ],
                'fonts' => [
                    'sans' => 'Inter',
                    'serif' => 'Merriweather',
                    'mono' => 'Fira Code',
                ],
                'borderRadius' => [
                    'box' => '1rem',
                    'btn' => '0.5rem',
                    'badge' => '1.9rem',
                ],
                'layout' => [
                    'maxWidth' => '1280px',
                ],
                'advanced' => [
                    // Core Font Stacks
                    'font-sans' => 'ui-sans-serif, system-ui, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji"',
                    'font-serif' => 'ui-serif, Georgia, Cambria, "Times New Roman", Times, serif',
                    'font-mono' => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace',

                    // Typography
                    'text-xs' => '0.75rem',
                    'text-sm' => '0.875rem',
                    'text-base' => '1rem',
                    'text-lg' => '1.125rem',
                    'text-xl' => '1.25rem',
                    'text-2xl' => '1.5rem',
                    'text-3xl' => '1.875rem',
                    'text-4xl' => '2.25rem',
                    'text-5xl' => '3rem',
                    'text-6xl' => '3.75rem',
                    'text-7xl' => '4.5rem',
                    'font-weight-thin' => '100',
                    'font-weight-extralight' => '200',
                    'font-weight-light' => '300',
                    'font-weight-normal' => '400',
                    'font-weight-medium' => '500',
                    'font-weight-semibold' => '600',
                    'font-weight-bold' => '700',
                    'font-weight-extrabold' => '800',
                    'font-weight-black' => '900',
                    'line-height-none' => '1',
                    'line-height-tight' => '1.25',
                    'line-height-snug' => '1.375',
                    'line-height-normal' => '1.5',
                    'line-height-relaxed' => '1.625',
                    'line-height-loose' => '2',
                    'tracking-tighter' => '-0.05em',
                    'tracking-tight' => '-0.025em',
                    'tracking-normal' => '0em',
                    'tracking-wide' => '0.025em',
                    'tracking-wider' => '0.05em',
                    'tracking-widest' => '0.1em',

                    // Spacing
                    'spacing' => '0.25rem', // Base spacing scale multiplier

                    // Visuals
                    'radius-sm' => 'calc(var(--radius) - 4px)',
                    'radius-md' => 'calc(var(--radius) - 2px)',
                    'radius-lg' => 'var(--radius)',
                    'radius-xl' => 'calc(var(--radius) + 4px)',
                    'radius-2xl' => 'calc(var(--radius) + 8px)',
                    'radius-3xl' => 'calc(var(--radius) + 12px)',
                    'radius-full' => '9999px',

                    'shadow-xs' => '0 1px 2px 0 rgb(0 0 0 / 0.05)',
                    'shadow-sm' => '0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1)',
                    'shadow-md' => '0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)',
                    'shadow-lg' => '0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)',
                    'shadow-xl' => '0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1)',
                    'shadow-2xl' => '0 25px 50px -12px rgb(0 0 0 / 0.25)',
                    'shadow-inner' => 'inset 0 2px 4px 0 rgb(0 0 0 / 0.05)',

                    'blur-sm' => '4px',
                    'blur' => '8px',
                    'blur-md' => '12px',
                    'blur-lg' => '16px',
                    'blur-xl' => '24px',
                    'blur-2xl' => '40px',
                    'blur-3xl' => '64px',

                    'perspective-dramatic' => '100px',
                    'perspective-near' => '300px',
                    'perspective-normal' => '500px',
                    'perspective-mid' => '800px',
                    'perspective-distant' => '1200px',
                ]
            ],
            'block_defaults' => []
        ];

        $setting = Setting::firstOrCreate(
        ['key' => 'theme_config'],
        ['value' => $defaultConfig]
        );

        $value = $setting->value;
        foreach (['none', 'tight', 'snug', 'normal', 'relaxed', 'loose'] as $name) {
            $value['globals']['advanced']['leading-'.$name] ??=
                $value['globals']['advanced']['line-height-'.$name] ?? $defaultConfig['globals']['advanced']['line-height-'.$name];
        }
        $value['globals']['appearance'] = array_replace([
            'mode' => 'light', 'darkColors' => [], 'lightComponents' => [], 'darkComponents' => [],
        ], $value['globals']['appearance'] ?? []);
        $value['block_defaults'] = \App\Support\ThemeBlockAppearance::normalize($value['block_defaults'] ?? []);

        // Ensure advanced settings exist for older database records
        if (!isset($value['globals']['advanced'])) {
            $value['globals']['advanced'] = $defaultConfig['globals']['advanced'];
        }
        else {
            // Merge missing keys so new additions like 'font-sans' appear
            $value['globals']['advanced'] = array_merge($defaultConfig['globals']['advanced'], $value['globals']['advanced']);
        }

        // Ensure new fonts structure exists
        if (!isset($value['globals']['fonts']['sans'])) {
            $value['globals']['fonts'] = array_merge($defaultConfig['globals']['fonts'], $value['globals']['fonts'] ?? []);
        }

        return $value;
    }

    public function colors()
    {
        $config = $this->getThemeConfig();
        $published = Setting::where('key', 'theme_colors')->first()?->value;
        if (is_array($published)) {
            $config['globals']['colors'] = $published;
        }
        $config['globals']['colors'] = ThemeAppearance::palette($config['globals']['colors'] ?? []);

        return Inertia::render('Admin/Theme/Colors', [
            'themeConfig' => $config,
        ]);
    }

    public function fonts()
    {
        return Inertia::render('Admin/Theme/Fonts', [
            'themeConfig' => $this->getThemeConfig()
        ]);
    }

    public function sizes()
    {
        return Inertia::render('Admin/Theme/Sizes', [
            'themeConfig' => $this->getThemeConfig()
        ]);
    }

    public function blocks(Request $request)
    {
        $theme = $this->getThemeConfig();
        $search = Str::lower(Str::limit(trim($request->string('search')->toString()), 100, ''));
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';
        $rows = $this->localizedBlockCatalog()->filter(fn ($block) => $search === ''
            || collect([$block['label'], $block['name'], $block['type'], str_replace('_', ' ', $block['type']), $block['category']])
                ->contains(fn ($text) => Str::contains(Str::lower($text), $search)))
            ->map(fn ($block) => [...$block, 'customized' => isset($theme['block_defaults'][$block['type']])]);
        if (in_array($sort, ['label', 'group'], true)) {
            $collator = class_exists(\Collator::class) ? \Collator::create(app()->getLocale()) : null;
            $compare = static fn ($left, $right) => $collator?->compare($left, $right) ?: strcasecmp($left, $right);
            $field = $sort === 'group' ? 'category' : 'name';
            $rows = $rows->sort(static fn ($left, $right) => ($direction === 'desc' ? -1 : 1) * $compare($left[$field], $right[$field])
                ?: $compare($left['name'], $right['name']) ?: strcmp($left['type'], $right['type']));
        }
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 10;

        return Inertia::render('Admin/Theme/Blocks', [
            'themeConfig' => $theme,
            'blocks' => (new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, [
                'path' => $request->url(),
                'query' => $request->only('search', 'sort', 'direction', 'per_page'),
            ])),
        ]);
    }

    private function localizedBlockCatalog(): \Illuminate\Support\Collection
    {
        $catalog = ThemeBlockAppearance::catalog();
        $locale = app()->getLocale();
        $language = Str::lower(Str::before(str_replace('_', '-', $locale), '-'));
        $read = static fn (string $file) => json_decode(file_get_contents(resource_path('js/features/admin/block-builder/config/'.$file)), true, flags: JSON_THROW_ON_ERROR);
        $labels = $read('paletteFallbackLabels.json');
        $blocks = $language === 'pl' ? $read('blockLabelsPl.json') : ($labels['blocks'][$language] ?? []);
        $categories = $labels['categories'][$language] ?? [];
        $keys = $catalog->flatMap(fn ($block) => ['builder.palette_block.'.$block['type'], 'builder.palette_category.'.$block['group']])->unique();
        $translations = Translation::whereIn('key', $keys->merge($keys->map(fn ($key) => 'admin.'.$key)))->get()->keyBy('key');
        $translate = static function ($key, $fallback) use ($translations, $locale) {
            foreach (['admin.'.$key, $key] as $candidate) {
                $translation = $translations->get($candidate);
                $value = $translation?->getTranslation('text', $locale, false)
                    ?: $translation?->getTranslation('text', config('app.fallback_locale'), false);
                if ($value) {
                    return $value;
                }
            }

            return $fallback;
        };
        return $catalog->map(fn ($block) => [...$block,
            'name' => $translate('builder.palette_block.'.$block['type'], $blocks[$block['type']] ?? $block['label']),
            'category' => $translate('builder.palette_category.'.$block['group'], $categories[$block['group']] ?? $block['groupLabel']),
        ]);
    }

    public function editBlock(string $blockType)
    {
        $block = ThemeBlockAppearance::catalog()->firstWhere('type', $blockType);
        abort_if($block === null, 404);
        $style = $this->getThemeConfig()['block_defaults'][$blockType] ?? [];

        return Inertia::render('Admin/Theme/EditBlock', [
            'blockType' => $block,
            'styleDefaults' => (object) $style,
            'baseStyles' => (object) (ThemeBlockAppearance::BASE_STYLES[$blockType] ?? []),
            'runtimeBaseStyles' => (object) (ThemeBlockAppearance::runtimeDefaults()[$blockType] ?? []),
        ]);
    }

    public function updateBlock(Request $request, string $blockType)
    {
        abort_unless(ThemeBlockAppearance::catalog()->contains('type', $blockType), 404);
        $data = $request->validate(['style' => ['present', 'array', 'max:100']]);
        $this->getThemeConfig(); // Ensure the singleton exists before locking it.
        $style = ThemeBlockAppearance::normalize([$blockType => $data['style']])[$blockType] ?? [];
        DB::transaction(function () use ($blockType, $style) {
            $setting = Setting::where('key', 'theme_config')->lockForUpdate()->firstOrFail();
            $config = $setting->value;
            if ($style === []) {
                unset($config['block_defaults'][$blockType]);
            } else {
                $config['block_defaults'][$blockType] = $style;
            }
            $setting->update(['value' => $config]);
        });

        return redirect()->route('admin.theme.blocks.edit', $blockType)->with('success', 'theme.update_success');
    }

    public function typography()
    {
        return Inertia::render('Admin/Theme/Typography', [
            'themeConfig' => $this->getThemeConfig()
        ]);
    }

    public function effects()
    {
        return Inertia::render('Admin/Theme/Effects', [
            'themeConfig' => $this->getThemeConfig()
        ]);
    }

    public function store(Request $request)
    {
        $cssValue = static function (string $attribute, mixed $value, \Closure $fail): void {
            if ((!is_string($value) && !is_int($value) && !is_float($value))
                || strlen((string) $value) > 500
                || preg_match('/[;{}<>\\\\@\x00-\x1f]|\/\*/', (string) $value)) {
                $fail('The :attribute field must contain a single CSS value.');
                return;
            }

            preg_match_all('/([\w-]+)\s*\(/', strtolower((string) $value), $functions);
            if (array_diff($functions[1], ['var', 'calc', 'min', 'max', 'clamp', 'rgb', 'rgba', 'hsl', 'hsla', 'oklch'])) {
                $fail('The :attribute field contains an unsupported CSS function.');
            }
        };

        $validated = $request->validate([
            'globals' => 'required|array:colors,fonts,borderRadius,layout,advanced,forms,appearance',
            'globals.forms' => 'sometimes|array:labelPosition,density,controlStyle,requiredMarker,submitWidth,errorSummary',
            'globals.forms.labelPosition' => 'sometimes|in:above,beside',
            'globals.forms.density' => 'sometimes|in:compact,normal,comfortable',
            'globals.forms.controlStyle' => 'sometimes|in:outlined,filled',
            'globals.forms.requiredMarker' => 'sometimes|boolean',
            'globals.forms.submitWidth' => 'sometimes|in:auto,full',
            'globals.forms.errorSummary' => 'sometimes|boolean',
            'globals.colors' => 'sometimes|array:'.ThemeAppearance::COLORS,
            'globals.colors.*' => ['nullable', 'string', 'regex:/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD'],
            'globals.appearance' => 'sometimes|array:mode,darkColors,lightComponents,darkComponents',
            'globals.appearance.mode' => 'sometimes|in:light,dark,system',
            'globals.appearance.darkColors' => 'sometimes|array:'.ThemeAppearance::COLORS,
            'globals.appearance.darkColors.*' => ['nullable', 'string', 'regex:/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD'],
            'globals.fonts' => 'sometimes|array:sans,serif,mono',
            'globals.fonts.*' => ['nullable', 'string', 'max:100', 'regex:/^[\pL\pN .-]+$/uD'],
            'globals.borderRadius' => 'sometimes|array:box,btn,badge',
            'globals.borderRadius.*' => ['nullable', $cssValue],
            'globals.layout' => 'sometimes|array:maxWidth',
            'globals.layout.*' => ['nullable', $cssValue],
            'globals.advanced' => ['sometimes', 'bail', 'array', 'max:100', static function (string $attribute, array $value, \Closure $fail): void {
                foreach (array_keys($value) as $key) {
                    if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string) $key)) {
                        $fail('The :attribute field contains an invalid CSS property name.');
                        return;
                    }
                }
            }],
            'globals.advanced.*' => ['nullable', $cssValue],
            'block_defaults' => [$request->boolean('apply_palette') || $request->filled('section') ? 'sometimes' : 'present', 'array', 'max:100'],
            'apply_palette' => ['sometimes', 'boolean'],
            'section' => 'sometimes|in:fonts,typography,sizes,effects,forms',
            ...collect(['lightComponents', 'darkComponents'])->flatMap(static function ($variant) {
                $path = 'globals.appearance.'.$variant;

                return [
                    $path => 'sometimes|array:radius-box,radius-field,radius-selector,size-field,size-selector,border,depth,noise',
                    $path.'.radius-box' => 'nullable|numeric|between:0,48',
                    $path.'.radius-field' => 'nullable|numeric|between:0,48',
                    $path.'.radius-selector' => 'nullable|numeric|between:0,48',
                    $path.'.size-field' => 'nullable|numeric|between:1,16',
                    $path.'.size-selector' => 'nullable|numeric|between:1,16',
                    $path.'.border' => 'nullable|numeric|between:0,4',
                    $path.'.depth' => 'nullable|in:0,1',
                    $path.'.noise' => 'nullable|in:0,1',
                ];
            })->all(),
        ]);

        $previousTheme = Setting::where('key', 'theme_config')->value('value');
        $validated['block_defaults'] = \App\Support\ThemeBlockAppearance::normalize(
            $validated['block_defaults'] ?? $previousTheme['block_defaults'] ?? [],
        );

        $applyPalette = (bool) ($validated['apply_palette'] ?? false);
        unset($validated['apply_palette'], $validated['section']);
        if (isset($validated['globals']['advanced'])) {
            $validated['globals']['advanced'] = array_replace($previousTheme['globals']['advanced'] ?? [], $validated['globals']['advanced']);
        }
        if (!$applyPalette || !array_key_exists('appearance', $validated['globals'])) {
            $validated['globals']['appearance'] = $previousTheme['globals']['appearance'] ?? [];
        } else {
            foreach (['darkColors', 'lightComponents', 'darkComponents'] as $key) {
                $validated['globals']['appearance'][$key] = array_filter(
                    $validated['globals']['appearance'][$key] ?? [],
                    static fn ($value) => $value !== null && $value !== '',
                );
            }
            $validated['globals']['colors'] = array_filter(
                $validated['globals']['colors'] ?? [],
                static fn ($value) => $value !== null && $value !== '',
            );
        }
        $validated['globals'] = array_replace($previousTheme['globals'] ?? [], $validated['globals']);

        DB::transaction(static function () use ($applyPalette, $validated) {
            if ($applyPalette) {
                Setting::updateOrCreate(['key' => 'theme_colors'], ['value' => $validated['globals']['colors'] ?? []]);
            }
            Setting::updateOrCreate(['key' => 'theme_config'], ['value' => $validated]);
        });

        return redirect()->back()->with('success', 'theme.update_success');
    }
}
