<?php

namespace App\Http\Controllers;

use App\Services\Parts;
use App\Services\Settings;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingsController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(Parts $parts): Response
    {
        return Inertia::render('Settings/Organization', [
            'parts' => $parts->all(),
            'settings' => Arr::except($this->settings->get(Settings::ORGANIZATION), 'logo_path'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['mobile' => Digits::mobile($request->string('mobile')->toString())]);

        $input = $request->validate([
            'name_bn' => ['required', 'string', 'max:150'],
            'name_en' => ['required', 'string', 'max:150'],
            'address_bn' => ['nullable', 'string', 'max:500'],
            'address_en' => ['nullable', 'string', 'max:500'],
            'mobile' => ['nullable', 'string', 'regex:/^[0-9+]{6,15}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'registration_no' => ['nullable', 'string', 'max:100'],
            // No SVG, because it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'remove_logo' => ['boolean'],
        ]);

        $values = Arr::except($input, ['logo', 'remove_logo']);

        if ($request->hasFile('logo')) {
            $values['logo_path'] = $request->file('logo')->store('organization');
        } elseif ($request->boolean('remove_logo')) {
            $values['logo_path'] = null;
        }

        // An old logo file stays, because the audit log refers to it.
        DB::transaction(fn () => $this->settings->put(Settings::ORGANIZATION, $values));

        return back()->with('success', __('The settings have been saved.'));
    }

    public function parts(Request $request, Parts $parts): RedirectResponse
    {
        $input = $request->validate(array_fill_keys(array_keys($parts->all()), ['required', 'boolean']));
        DB::transaction(fn () => $this->settings->put(Settings::PARTS, array_map(boolval(...), $input)));

        return back()->with('success', __('The settings have been saved.'));
    }

    /** Public, because the sign-in page shows it. */
    public function logo(): StreamedResponse
    {
        $path = $this->settings->get(Settings::ORGANIZATION)['logo_path'];
        abort_if($path === null || ! Storage::exists($path), 404);

        return Storage::response($path, headers: ['Cache-Control' => 'public, max-age=604800']);
    }
}
