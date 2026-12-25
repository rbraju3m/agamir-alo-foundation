<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Support\Refuse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Categories, payment methods and funds, on one page. */
class FinanceSetupController extends Controller
{
    public function show(): Response
    {
        $list = fn (Category|PaymentMethod|Fund $item, string ...$more): array => [
            ...$item->only(['id', 'name_bn', 'name_en', 'sort_order', 'is_active', ...$more]),
            'is_used' => $this->isFixed($item) || $item->isUsed(),
            'is_fixed' => $this->isFixed($item),
        ];
        $categories = Category::query()->inOrder()->get()->groupBy(fn (Category $category): string => $category->type->value);

        return Inertia::render('Setup/Finance', [
            'income' => ($categories['income'] ?? collect())->map(fn (Category $category): array => $list($category))->values(),
            'expense' => ($categories['expense'] ?? collect())->map(fn (Category $category): array => $list($category))->values(),
            'methods' => PaymentMethod::query()->inOrder()->get()->map(fn (PaymentMethod $method): array => $list($method)),
            'funds' => Fund::query()->inOrder()->get()->map(fn (Fund $fund): array => $list($fund, 'is_restricted')),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(['income', 'expense'])]])['type'];
        Category::create([...$this->input($request, Rule::unique('categories', 'name_bn')->where('type', $type)), 'type' => $type]);

        return $this->saved();
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        return $this->update($category, $this->input($request, Rule::unique('categories', 'name_bn')->where('type', $category->type->value)->ignore($category)));
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        return $this->destroy($category);
    }

    public function storeMethod(Request $request): RedirectResponse
    {
        PaymentMethod::create($this->input($request, Rule::unique('payment_methods', 'name_bn')));

        return $this->saved();
    }

    public function updateMethod(Request $request, PaymentMethod $method): RedirectResponse
    {
        return $this->update($method, $this->input($request, Rule::unique('payment_methods', 'name_bn')->ignore($method)));
    }

    public function destroyMethod(PaymentMethod $method): RedirectResponse
    {
        return $this->destroy($method);
    }

    public function storeFund(Request $request): RedirectResponse
    {
        Fund::create([...$this->input($request, Rule::unique('funds', 'name_bn')), ...$this->restriction($request)]);

        return $this->saved();
    }

    /** Money that was given for one purpose keeps that purpose, so this is fixed once a fund is used. */
    public function updateFund(Request $request, Fund $fund): RedirectResponse
    {
        $input = [...$this->input($request, Rule::unique('funds', 'name_bn')->ignore($fund)), ...$this->restriction($request)];
        Refuse::when($input['is_restricted'] !== $fund->is_restricted && ($this->isFixed($fund) || $fund->isUsed()), 'is_restricted', __('This cannot change any more, because the fund is in use.'));

        return $this->update($fund, $input);
    }

    public function destroyFund(Fund $fund): RedirectResponse
    {
        return $this->destroy($fund);
    }

    /** @param  array<string, mixed>  $input */
    private function update(Category|PaymentMethod|Fund $item, array $input): RedirectResponse
    {
        Refuse::when($this->isFixed($item) && ! $input['is_active'], 'is_active', __('The system needs this one, so it stays active.'));
        $item->update($input);

        return $this->saved();
    }

    private function destroy(Category|PaymentMethod|Fund $item): RedirectResponse
    {
        Refuse::when($this->isFixed($item) || $item->isUsed(), 'item', __('This is in use, so it can only be made inactive.'));
        $item->delete();

        return back()->with('success', __('Deleted.'));
    }

    /** The membership fee and the general fund are used by the system itself. */
    private function isFixed(Category|PaymentMethod|Fund $item): bool
    {
        return ! $item instanceof PaymentMethod && $item->system_key !== null;
    }

    /** @return array<string, mixed> */
    private function input(Request $request, mixed $unique): array
    {
        $input = $request->validate([
            'name_bn' => ['required', 'string', 'max:100', $unique],
            'name_en' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ]);

        return [...$input, 'is_active' => $request->boolean('is_active')];
    }

    /** @return array{is_restricted: bool} */
    private function restriction(Request $request): array
    {
        $request->validate(['is_restricted' => ['required', 'boolean']]);

        return ['is_restricted' => $request->boolean('is_restricted')];
    }

    private function saved(): RedirectResponse
    {
        return back()->with('success', __('Saved.'));
    }
}
