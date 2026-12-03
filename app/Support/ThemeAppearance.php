<?php

namespace App\Support;

final class ThemeAppearance
{
    public const COLORS = 'base-100,base-200,base-300,base-content,primary,primary-content,secondary,secondary-content,accent,accent-content,neutral,neutral-content,info,info-content,success,success-content,warning,warning-content,error,error-content';

    public const MODES = ['light', 'dark', 'system'];

    public static function mode(mixed $mode): string
    {
        return in_array($mode, self::MODES, true) ? $mode : 'light';
    }

    public static function palette(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $colors = [];
        foreach (explode(',', self::COLORS) as $key) {
            // Underscore keys were not rendered by the legacy provider. Do
            // not activate their dormant colors on an existing light site.
            $value = $raw[$key] ?? null;
            if (is_string($value) && preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $value)) {
                $colors[$key] = $value;
            }
        }

        return $colors;
    }
}
