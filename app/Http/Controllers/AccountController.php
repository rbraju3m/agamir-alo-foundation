<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Support\PhoneAddress;
use App\Support\Photo;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The signed-in user's own account. */
class AccountController extends Controller
{
    public function show(#[CurrentUser] User $user): Response
    {
        return Inertia::render('Account', [
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'photo' => $user->photoUrl($user),
                'has_own_photo' => $user->photo_path !== null,
                'roles' => $user->roles->map->only(['name', 'name_bn'])->values(),
            ],
        ]);
    }

    /** The address for phones, to scan with a camera. */
    public function phoneCode(Request $request): HttpResponse
    {
        $address = PhoneAddress::of($request);
        abort_if($address === null, 404);

        return response(PhoneAddress::code($address), headers: ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    public function photo(#[CurrentUser] User $user): StreamedResponse
    {
        return Photo::response($user->shownPhotoPath());
    }

    public function updatePhoto(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $rules = Photo::rules();
        $request->validate([...$rules, 'photo' => [Rule::requiredIf(! $request->boolean('remove_photo')), ...$rules['photo']]]);

        $photo = Photo::chosen($request, 'users/photos');
        DB::transaction(fn () => $user->update($photo));

        return back()->with('success', __('Your photo has been changed.'));
    }

    public function updatePassword(Request $request, #[CurrentUser] User $user, Access $access): RedirectResponse
    {
        $input = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', Password::default(), 'confirmed', 'different:current_password'],
        ]);

        DB::transaction(function () use ($user, $input, $access): void {
            $user->update(['password' => $input['password'], 'must_change_password' => false]);
            $access->signOut($user);
        });

        // Every saved session is gone, and this one is kept under a new id.
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', __('Your password has been changed.'));
    }
}
