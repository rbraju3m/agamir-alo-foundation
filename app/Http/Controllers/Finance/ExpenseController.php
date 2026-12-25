<?php

namespace App\Http\Controllers\Finance;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExpenseController extends EntryController
{
    protected function type(): TransactionType
    {
        return TransactionType::Expense;
    }

    public function submit(Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $this->own($entry);
        $this->transactions->submit($entry, $user);

        return back()->with('success', __('The expense has been sent for approval.'));
    }

    public function approve(Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $this->own($entry);
        $this->transactions->approve($entry, $user);

        return back()->with('success', __('The expense has been approved. It can be posted now.'));
    }

    public function return(Request $request, Transaction $entry): RedirectResponse
    {
        $this->own($entry);
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transactions->return($entry, $request->string('reason')->toString());

        return back()->with('success', __('The expense has been returned.'));
    }
}
