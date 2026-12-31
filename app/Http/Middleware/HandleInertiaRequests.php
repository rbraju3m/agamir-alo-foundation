<?php

namespace App\Http\Middleware;

use App\Services\Access;
use App\Services\AskAi;
use App\Services\Maintenance;
use App\Services\Notices;
use App\Services\Parts;
use App\Services\Settings;
use App\Support\Appearance;
use App\Support\PhoneAddress;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** What every page receives. The types are in resources/js/types.ts. */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'locale' => app()->getLocale(),
            'organization' => function (): array {
                $organization = app(Settings::class)->get(Settings::ORGANIZATION);

                return [
                    'name_bn' => $organization['name_bn'],
                    'name_en' => $organization['name_en'],
                    'logo' => $organization['logo_path'] === null ? null : route('logo', ['v' => substr(md5($organization['logo_path']), 0, 8)]),
                ];
            },
            'maintenance' => fn (): ?array => app(Maintenance::class)->current(),
            'phone_url' => fn (): ?string => $user === null ? null : PhoneAddress::of($request),
            'ask_ai' => $user !== null && AskAi::isOn(),
            'appearance' => fn (): array => Appearance::of($request),
            'auth' => fn (): ?array => $user === null ? null : [
                'id' => $user->id,
                'name' => $user->name,
                'photo' => $user->photoUrl($user),
                'is_super_admin' => $user->isSuperAdmin(),
                'must_change_password' => $user->must_change_password,
                'can' => array_values(array_diff(app(Access::class)->abilitiesOf($user), app(Parts::class)->hidden())),
            ],
            'news' => fn (): array => $user === null ? ['count' => 0, 'last' => 0] : Notices::newsFor($user),
            'hidden' => fn (): array => app(Parts::class)->hidden(),
            'flash' => fn (): array => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'link' => $request->session()->get('link'),
            ],
        ];
    }
}
