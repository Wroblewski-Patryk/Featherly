<?php

namespace App\Support;

final class ThemeBlockAppearance
{
    public const BASE_STYLES = [
        'paragraph' => ['fontSize' => '1.125rem', 'lineHeight' => '1.75'],
        'heading' => ['fontWeight' => '900', 'letterSpacing' => '-0.05em'],
    ];

    public static function runtimeDefaults(): array
    {
        return [
            'paragraph' => ['fontSize' => 'var(--text-lg, 1.125rem)', 'lineHeight' => 'var(--featherly-paragraph-leading, 1.75)'],
            'heading' => ['fontWeight' => 'var(--font-weight-black, 900)', 'letterSpacing' => 'var(--tracking-tighter, -0.05em)'],
        ];
    }

    public static function catalog(): \Illuminate\Support\Collection
    {
        $catalog = json_decode(file_get_contents(resource_path('js/features/admin/block-builder/config/blockCatalog.json')), true, flags: JSON_THROW_ON_ERROR);

        return collect($catalog)->reject(fn ($group) => in_array($group['id'], ['building', 'extended'], true))
            ->flatMap(fn ($group) => collect($group['blocks'])
                ->reject(fn ($block) => in_array($block['type'], ['data_loop', 'custom_code', 'drawer', 'collapse_section', 'form_submit', 'gallery'], true))
                ->map(fn ($block) => [...$block, 'id' => $block['type'], 'group' => $group['id'], 'groupLabel' => $group['label'], 'groupIcon' => $group['icon']]))
            ->values();
    }
    private const LENGTHS = [
        'width', 'minWidth', 'maxWidth', 'height', 'minHeight', 'maxHeight', 'fontSize', 'lineHeight', 'letterSpacing',
        'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth',
        'borderTopLeftRadius', 'borderTopRightRadius', 'borderBottomLeftRadius', 'borderBottomRightRadius',
    ];

    private const SPACING = [
        'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft',
    ];

    private const CHOICES = [
        'fontWeight' => ['100', '200', '300', '400', '500', '600', '700', '800', '900'],
        'textAlign' => ['start', 'end', 'left', 'center', 'right', 'justify'],
        'textTransform' => ['none', 'uppercase', 'lowercase', 'capitalize'],
        'borderStyle' => ['none', 'solid', 'dashed', 'dotted', 'double'],
        'aspectRatio' => ['1/1', '16/9', '4/3', '21/9'],
        'imageRatio' => ['1/1', '4/3', '16/10', '16/9', '3/4', '9/16'],
        'imageFit' => ['cover', 'contain', 'fill', 'scale-down'],
        'imagePosition' => ['center', 'top', 'bottom', 'left', 'right'],
        'overflow' => ['visible', 'hidden', 'auto', 'scroll'],
        'shadowPreset' => ['none', 'small', 'medium', 'large'],
    ];

    private static function lengths(array $input, array $keys): array
    {
        return array_filter(array_intersect_key($input, array_flip($keys)), static fn ($value) =>
            is_scalar($value) && preg_match('/^(?:auto|(?:-?\d+(?:\.\d+)?|-?\.\d+)(?:px|r?em|rem|%|vw|vh|vmin|vmax|ch)?)$/D', (string) $value));
    }

    public static function componentOptions(string $type, mixed $style): array
    {
        static $schema;
        $schema ??= json_decode(file_get_contents(resource_path('js/features/admin/block-builder/config/componentAppearance.json')), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($style)) {
            return [];
        }
        $group = $schema['groups'][$schema['profiles'][$type] ?? ''] ?? [];
        $result = [];
        foreach ($group['fields'] ?? [] as $key) {
            $options = match ($key) {
                'componentTone' => $group['tones'] ?? $schema['options'][$key],
                'componentVariant' => $group['variants'] ?? $schema['options'][$key],
                default => $schema['options'][$key],
            };
            if (in_array($style[$key] ?? null, $options, true)) {
                $result[$key] = $style[$key];
            }
        }
        return $result;
    }

    public static function normalize(mixed $defaults): array
    {
        $result = [];
        foreach (is_array($defaults) ? $defaults : [] as $type => $style) {
            if (! is_string($type) || ! preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $type) || ! is_array($style)) {
                continue;
            }
            $values = self::lengths($style, [...self::LENGTHS, ...self::SPACING]) + self::componentOptions($type, $style);
            foreach (self::CHOICES as $key => $choices) {
                if (isset($style[$key]) && is_scalar($style[$key]) && in_array((string) $style[$key], $choices, true)) {
                    $values[$key] = (string) $style[$key];
                }
            }
            if (isset($style['fontFamily']) && is_string($style['fontFamily'])
                && preg_match('/^(?:var\(--font-(?:sans|serif|mono)\)|[\pL\pN .,"\x27-]{1,100})$/uD', $style['fontFamily'])) {
                $values['fontFamily'] = $style['fontFamily'];
            }
            if (isset($style['hideWhenEmpty']) && is_bool($style['hideWhenEmpty'])) {
                $values['hideWhenEmpty'] = $style['hideWhenEmpty'];
            }
            foreach (['opacity' => 1, 'blur' => 20, 'brightness' => 200, 'contrast' => 200, 'saturate' => 200] as $key => $max) {
                $value = $style[$key] ?? null;
                if (is_numeric($value) && $value >= 0 && $value <= $max) {
                    $values[$key] = $value + 0;
                }
            }
            foreach (['backgroundFill', 'borderFill', 'textFill'] as $key) {
                $fill = $style[$key] ?? null;
                if (! is_array($fill)) {
                    continue;
                }
                if (($fill['type'] ?? null) === 'none') {
                    $values[$key] = ['type' => 'none'];
                } elseif (($fill['type'] ?? null) === 'color' && is_string($fill['color'] ?? null)
                    && preg_match('/^(?:#[a-f0-9]{3,8}|rgba?\([0-9.,% \/]+\)|var\(--color-(?:base-(?:100|200|300|content)|(?:primary|secondary|accent|neutral|info|success|warning|error)(?:-content)?)\))$/iD', $fill['color'])) {
                    $values[$key] = ['type' => 'color', 'color' => $fill['color']];
                }
            }
            foreach (['desktop', 'tablet', 'phone'] as $breakpoint) {
                $spacing = $style['responsiveSpacing'][$breakpoint] ?? null;
                if (is_array($spacing) && $spacing = self::lengths($spacing, self::SPACING)) {
                    $values['responsiveSpacing'][$breakpoint] = $spacing;
                }
            }
            if ($values !== []) {
                $result[$type] = $values;
            }
        }

        return $result;
    }
}
