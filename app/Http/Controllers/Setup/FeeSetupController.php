<?php

namespace App\Http\Controllers\Setup;

use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\FeeController;
use App\Models\FeeRate;
use App\Models\MemberType;
use App\Services\Fees;
use App\Services\Settings;
use App\Support\Digits;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** When monthly fees start, and how much they are for each type of member. */
class FeeSetupController extends Controller
{
    public function __construct(private readonly Fees $fees) {}

    public function show(Settings $settings): Response
    {
        $locked = $this->fees->lockedRates();

        return Inertia::render('Setup/Fees', [
            'settings' => $settings->get(Settings::FEES),
            'is_locked' => $this->fees->hasTaken(),
            'types' => MemberType::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (MemberType $type): array => ['id' => $type->id, 'name' => $type->name_en ?? $type->name_bn, 'name_bn' => $type->name_bn]),
            'rates' => FeeRate::query()->latest('effective_from')->get()->map(fn (FeeRate $rate): array => [
                ...$rate->only(['id', 'member_type_id', 'is_applicable', 'amount']), 'from' => $rate->effective_from->toDateString(), 'is_locked' => in_array($rate->id, $locked, true),
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(['start_month' => ['nullable', 'date_format:Y-m-d'], 'max_advance' => ['required', 'integer', 'min:0', 'max:60'], 'for_all' => ['boolean']]);
        // The month of a member belongs to those who may choose it on the fee pages.
        $forAll = $request->boolean('for_all') && $request->user()?->can(Ability::FeesExempt->value) === true;
        $charged = $this->fees->configure(isset($input['start_month']) ? FeeController::month($input['start_month']) : null, (int) $input['max_advance'], $forAll);

        return $this->saved($charged);
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $type = $request->validate(['member_type_id' => ['required', 'integer', 'exists:member_types,id']])['member_type_id'];
        $this->fees->addRate(MemberType::query()->findOrFail((int) $type), ...$this->rate($request));

        return back()->with('success', __('Saved.'));
    }

    public function updateRate(Request $request, FeeRate $rate): RedirectResponse
    {
        return $this->saved($this->fees->changeRate($rate, ...$this->rate($request)));
    }

    private function saved(int $charged): RedirectResponse
    {
        return back()->with('success', $charged > 0 ? __('Saved. :count months have been charged.', ['count' => Digits::show($charged)]) : __('Saved.'));
    }

    /** @return array{from: string, applies: bool, amount: string} */
    private function rate(Request $request): array
    {
        $request->merge(['amount' => Money::clean($request->string('amount')->toString())]);
        $input = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'is_applicable' => ['required', 'boolean'],
            'amount' => ['exclude_if:is_applicable,false', 'required', 'string', 'regex:'.Money::ABOVE_ZERO],
        ], ['amount.regex' => __('Write an amount above zero, with at most two decimals.')]);

        return ['from' => FeeController::month($input['effective_from']), 'applies' => $request->boolean('is_applicable'), 'amount' => $input['amount'] ?? '0.00'];
    }

    public function destroyRate(FeeRate $rate): RedirectResponse
    {
        $this->fees->removeRate($rate);

        return back()->with('success', __('Deleted.'));
    }
}
