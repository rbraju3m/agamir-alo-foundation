<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The main colour and the background that someone chose, kept in a cookie of their browser as "green.light".
 * The lists are also in resources/js/lib/appearance.ts.
 */
class Appearance
{
    public const COOKIE = 'appearance';

    private const COLORS = ['green', 'teal', 'blue', 'violet', 'orange', 'pink'];

    private const MODES = ['auto', 'light', 'warm', 'dark', 'dim'];

    /** @return array{color: string, mode: string} */
    public static function of(Request $request): array
    {
        [$color, $mode] = [...explode('.', (string) $request->cookie(self::COOKIE), 2), ''];

        return [
            'color' => in_array($color, self::COLORS, true) ? $color : self::COLORS[0],
            'mode' => in_array($mode, self::MODES, true) ? $mode : 'light',
        ];
    }

    /** What the browser draws before the application has loaded. */
    public static function scheme(string $mode): string
    {
        return in_array($mode, ['dark', 'dim'], true) ? 'dark' : 'light';
    }
}
