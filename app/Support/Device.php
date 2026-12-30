<?php

namespace App\Support;

/** "Chrome on Windows", from what a browser says about itself. */
final class Device
{
    /** The first that matches counts: Edge also says Chrome, and Chrome also says Safari. */
    private const array BROWSERS = [
        'Edge' => '/\bEdg(e|A|iOS)?\//', 'Opera' => '/\bOPR\//', 'Samsung Internet' => '/SamsungBrowser/',
        'Firefox' => '/Firefox|FxiOS/', 'Chrome' => '/Chrome|CriOS/', 'Safari' => '/Safari/',
    ];

    private const array SYSTEMS = [
        'iPhone' => '/iPhone/', 'iPad' => '/iPad/', 'Android' => '/Android/', 'Windows' => '/Windows/',
        'Mac' => '/Macintosh|Mac OS X/', 'Chromebook' => '/CrOS/', 'Linux' => '/Linux/',
    ];

    public static function name(?string $agent): string
    {
        $browser = self::first(self::BROWSERS, (string) $agent);
        $system = self::first(self::SYSTEMS, (string) $agent);

        return $browser === null && $system === null
            ? 'Unknown device'
            : implode(' on ', array_filter([$browser ?? 'A browser', $system]));
    }

    /** @param  array<string, string>  $names */
    private static function first(array $names, string $agent): ?string
    {
        return array_find_key($names, fn (string $pattern): bool => preg_match($pattern, $agent) === 1);
    }
}
