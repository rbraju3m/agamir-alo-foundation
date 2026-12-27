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
        return Inertia::render('Setup/Fees', [
            'settings' => $settings->get(Settings::FEES),
            'types' => MemberType::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (MemberType $type): array => ['id' => $type->id, 'name' => $type->name_en ?? $type->name_bn, 'name_bn' => $type->name_bn]),
            'rates' => FeeRate::query()->latest('effective_from')->get()->map(fn (FeeRate $rate): array => [
                ...$rate->only(['id', 'member_type_id', 'is_applicable', 'amount']), 'from' => $rate->effective_from->toDateString(),
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(['start_month' => ['nullable', 'date_format:Y-m-d'], 'max_advance' => ['required', 'integer', 'min:0', 'max:60'], 'for_all' => ['boolean']]);
        // The month of a member belongs to those who may choose it on the fee pages.
        $forAll = $request->boolean('for_all') && $request->user()?->can(Ability::FeesExempt->value) === true;
        $charged = $this->fees->configure(isset($input['start_month']) ? FeeController::month($input['start_month']) : null, (int) $input['max_advance'], $forAll);

        return back()->with('success', $charged > 0 ? __('Saved. :count months have been charged.', ['count' => Digits::show($charged)]) : __('Saved.'));
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $request->merge(['amount' => Money::clean($request->string('amount')->toString())]);
        $input = $request->validate([
            'member_type_id' => ['required', 'integer', 'exists:member_types,id'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'is_applicable' => ['required', 'boolean'],
            'amount' => ['exclude_if:is_applicable,false', 'required', 'string', 'regex:'.Money::ABOVE_ZERO],
        ], ['amount.regex' => __('Write an amount above zero, with at most two decimals.')]);
        $this->fees->addRate(MemberType::query()->findOrFail((int) $input['member_type_id']), FeeController::month($input['effective_from']), $request->boolean('is_applicable'), $input['amount'] ?? '0.00');

        return back()->with('success', __('Saved.'));
    }

    public function destroyRate(FeeRate $rate): RedirectResponse
    {
        $this->fees->removeRate($rate);

        return back()->with('success', __('Deleted.'));
    }
}
