<?php

namespace App\Support;

final class ReleaseVersion
{
    public static function resolve(string $file, mixed $override): string
    {
        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        $packaged = is_readable($file) ? trim((string) file_get_contents($file)) : '';

        return $packaged !== '' ? $packaged : '0.0.0';
    }
}
