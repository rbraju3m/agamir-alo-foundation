<?php

namespace App\Http\Requests;

use App\Enums\Ability;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** The form for income and expenses. Whether a choice is allowed is decided by App\Services\Transactions. */
class TransactionRequest extends FormRequest
{
    /** Bills and slips are photos or PDFs. */
    public const FILE = ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];

    protected function prepareForValidation(): void
    {
        $this->merge(['amount' => Money::clean($this->string('amount')->toString())]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:'.Money::ABOVE_ZERO],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'financial_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'fund_id' => ['required', 'integer', 'exists:funds,id'],
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'beneficiary_id' => ['nullable', 'integer', 'exists:beneficiaries,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'request_key' => [$this->route('entry') === null ? 'required' : 'exclude', 'uuid'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => self::FILE,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount.regex' => __('Write an amount above zero, with at most two decimals.')];
    }

    /**
     * The columns to save. Income comes from a member or someone else, an expense goes to a person in need or someone else.
     *
     * @return array<string, mixed>
     */
    public function details(bool $isIncome): array
    {
        $details = Arr::except($this->validated(), ['request_key', 'files']);
        $details = [...['party_name' => null, 'reference_no' => null, 'description' => null], ...$details];
        $person = $isIncome ? 'member_id' : 'beneficiary_id';
        unset($details[$isIncome ? 'beneficiary_id' : 'member_id']);

        // Who may not see these people cannot choose one, and does not remove one by saving.
        if (! $isIncome && ! $this->user()?->can(Ability::BeneficiariesView->value)) {
            unset($details['beneficiary_id']);
        } else {
            $details[$person] ??= null;
        }

        // The same for the activity, which only an expense can have.
        if ($isIncome || ! $this->user()?->can(Ability::ActivitiesView->value)) {
            unset($details['activity_id']);
        } else {
            $details['activity_id'] ??= null;
        }

        if (($details[$person] ?? null) !== null) {
            $details['party_name'] = null;
        }

        return $details;
    }
}
