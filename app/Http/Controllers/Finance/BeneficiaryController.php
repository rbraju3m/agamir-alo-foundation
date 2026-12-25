<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Models\Beneficiary;
use App\Models\Member;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Digits;
use App\Support\Nid;
use App\Support\Refuse;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** People who receive help. Their NID is shown only to those who write it. */
class BeneficiaryController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->toString();

        return Inertia::render('Beneficiaries/Index', [
            'people' => Beneficiary::query()->search($search)->orderBy('name')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (Beneficiary $person): array => $person->only(['id', 'name', 'mobile', 'address'])),
            'search' => $search,
        ]);
    }

    /** For the field that finds a person while someone types an expense. */
    public function choices(Request $request): JsonResponse
    {
        return response()->json(Beneficiary::query()->search($request->string('search')->toString())->orderBy('name')->orderBy('id')->limit(20)->get()
            ->map(fn (Beneficiary $person): array => $person->only(['id', 'name', 'mobile'])));
    }

    public function show(Beneficiary $beneficiary, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Beneficiaries/Show', [
            'person' => [
                ...$beneficiary->only(['id', 'name', 'mobile', 'address', 'notes']),
                'has_nid' => $beneficiary->nid_hash !== null,
                'nid' => $user->can(Ability::BeneficiariesManage->value) ? $beneficiary->nid_encrypted : null,
            ],
            'help' => $user->can(Ability::TransactionsView->value) ? [
                'total' => (string) ($beneficiary->transactions()->inLedger()->selectRaw('coalesce(sum(-effect), 0) as total')->value('total') ?? '0.00'),
                'entries' => $beneficiary->transactions()->inLedger()->with(Transaction::NAMES)->latest('transaction_date')->latest('id')->limit(100)->get()->map(fn (Transaction $entry): array => $entry->summary(true)),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $person = Beneficiary::create($this->input($request));

        return ($request->user()?->can(Ability::BeneficiariesView->value) ? to_route('beneficiaries.show', $person) : back())->with('success', __('The person has been added.'));
    }

    public function update(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        $beneficiary->update($this->input($request, $beneficiary));

        return back()->with('success', __('The details have been saved.'));
    }

    /** @return array<string, mixed> */
    private function input(Request $request, ?Beneficiary $person = null): array
    {
        $request->merge(['mobile' => Digits::mobile($request->string('mobile')->toString()), 'nid' => Nid::clean($request->string('nid')->toString())]);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'nid' => ['nullable', 'regex:'.Nid::PATTERN],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'mobile.regex' => __('Enter an 11-digit mobile number, such as 01712345678.'),
            'nid.regex' => __('An NID number has 10, 13 or 17 digits.'),
        ]);
        $nid = $input['nid'] ?? null;
        $hash = $nid === null ? null : Member::hashNid($nid);
        Refuse::when($hash !== null && Beneficiary::query()->where('nid_hash', $hash)->whereKeyNot($person?->id)->exists(), 'nid', __('Someone with this NID number is already in the list.'));
        $details = Arr::except($input, 'nid');

        // Encrypting the same number again gives other text, and would be logged as a change.
        return $hash === $person?->nid_hash ? $details : [...$details, 'nid_encrypted' => $nid, 'nid_hash' => $hash];
    }
}
