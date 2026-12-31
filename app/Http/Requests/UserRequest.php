<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Digits;
use App\Support\Photo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Adding or changing a user. The route checks the permission. */
class UserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = mb_strtolower(trim($this->string('email')->toString()));

        $this->merge([
            'email' => $email === '' ? null : $email,
            'mobile' => Digits::mobile($this->string('mobile')->toString()),
        ]);
    }

    /** @return array<string, list<ValidationRule|string|object>> */
    public function rules(): array
    {
        $user = $this->route('user');
        $isOwner = $user instanceof User && $user->isOwner();
        $unique = fn (string $column) => Rule::unique('users', $column)->ignore($user instanceof User ? $user->id : null);

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:mobile', 'email', 'max:190', $unique('email'), ...($isOwner ? [Rule::in([$user->email])] : [])],
            'mobile' => ['nullable', 'required_without:email', 'regex:/^01[3-9]\d{8}$/', $unique('mobile')],
            // Temporary: the user must choose their own at the first sign-in.
            'password' => [$user === null ? 'required' : 'nullable', 'string', Password::default()],
            'member_id' => ['nullable', 'integer', 'exists:members,id', $unique('member_id')],
            // Empty when no role is chosen, because a form with a file cannot hold an empty list.
            'roles' => ['present', 'nullable', 'array'],
            'roles.*' => ['integer', 'distinct', 'exists:roles,id'],
            ...Photo::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'mobile.regex' => __('Enter an 11-digit mobile number, such as 01712345678.'),
            'email.in' => __('The email of the software owner cannot be changed.'),
            'member_id.unique' => __('Another user is linked to this member.'),
        ];
    }

    /**
     * What to save, without the photo and the roles.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = $this->safe(['name', 'email', 'mobile', 'member_id']);

        return $this->filled('password')
            ? [...$details, 'password' => $this->string('password')->toString(), 'must_change_password' => true]
            : $details;
    }

    /** @return list<int> */
    public function roleIds(): array
    {
        return array_values(array_map(intval(...), $this->array('roles')));
    }
}
