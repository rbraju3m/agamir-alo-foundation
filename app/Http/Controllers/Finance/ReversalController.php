<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Transactions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReversalController extends Controller
{
    public function __construct(private readonly Transactions $transactions) {}

    public function store(Request $request, Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transactions->requestReversal($entry, $request->string('reason')->toString(), $user);

        return back()->with('success', __('The request waits for approval by someone else.'));
    }

    public function approve(ReversalRequest $reversal, #[CurrentUser] User $user): RedirectResponse
    {
        $this->transactions->approveReversal($reversal, $user);

        return back()->with('success', __('The entry has been reversed.'));
    }

    public function refuse(Request $request, ReversalRequest $reversal, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transactions->refuseReversal($reversal, $request->string('reason')->toString(), $user);

        return back()->with('success', __('The request has been refused. The entry stays as it is.'));
    }
}
