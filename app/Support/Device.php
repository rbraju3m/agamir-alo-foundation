<?php

namespace App\Support;

use DeviceDetector\Cache\PSR16Bridge;
use DeviceDetector\ClientHints;
use DeviceDetector\DeviceDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * What a browser says about the device it runs on. It can be made up, so it helps to recognise a device and proves
 * nothing. Chrome gives the model of a phone only on https and only when asked (see the SecurityHeaders middleware).
 */
class Device
{
    /** @return array{device_type: string|null, device: string|null, platform: string|null, browser: string|null, user_agent: string|null} */
    public static function of(Request $request): array
    {
        $agent = mb_substr(mb_scrub((string) $request->userAgent()), 0, 500);
        $found = new DeviceDetector($agent, ClientHints::factory($request->server->all()));
        // Reading its lists takes most of a second, so they are kept in a file.
        $found->setCache(new PSR16Bridge(Cache::store('file')));
        $found->skipBotDetection();
        $found->parse();

        return [
            'device_type' => match (true) {
                $found->isTablet() => 'tablet',
                $found->isMobile() => 'phone',
                $found->isDesktop() => 'computer',
                default => null,
            },
            'device' => self::words([$found->getBrandName(), $found->getModel()], 100),
            'platform' => self::words([$found->getOs('name'), $found->getOs('version')], 60),
            'browser' => self::words([$found->getClient('name'), $found->getClient('version')], 60),
            'user_agent' => $agent === '' ? null : $agent,
        ];
    }

    /** In one line, such as "Samsung Galaxy A51, Android 13, Chrome Mobile 131.0". */
    public static function inWords(Request $request): ?string
    {
        $found = self::of($request);

        return self::words([implode(', ', array_filter([$found['device'], $found['platform'], $found['browser']]))], 200);
    }

    /** @param  list<mixed>  $parts */
    private static function words(array $parts, int $most): ?string
    {
        // The library says UNK for what it does not know.
        $words = implode(' ', array_filter($parts, fn (mixed $part): bool => is_string($part) && ! in_array($part, ['', DeviceDetector::UNKNOWN], true)));

        return $words === '' ? null : mb_substr($words, 0, $most);
    }
}
