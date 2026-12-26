<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Describes the application to a phone or computer that installs it. Public, as the browser asks for it without signing in. */
class AppManifestController extends Controller
{
    public function __invoke(Request $request, Settings $settings): JsonResponse
    {
        // The browser sends no cookies here, so the language is in the address.
        $asked = $request->query('lang');
        $locale = in_array($asked, SetLocale::LOCALES, true) ? $asked : config('app.locale');
        $organization = $settings->get(Settings::ORGANIZATION);
        $icon = fn (string $file, string $size, string $purpose): array => ['src' => "/icons/{$file}.png", 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'id' => '/dashboard',
            'name' => $organization[$locale === 'bn' ? 'name_bn' : 'name_en'],
            'short_name' => __('Agamir Alo', [], $locale),
            'lang' => $locale,
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f6f8f5',
            'theme_color' => '#17603a',
            'icons' => [$icon('logo-192', '192', 'any'), $icon('logo-512', '512', 'any'), $icon('logo-maskable-512', '512', 'maskable')],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
