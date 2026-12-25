<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Ability;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\TransactionRequest;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\User;
use App\Services\Audit;
use App\Services\Transactions;
use App\Support\Refuse;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** What income and expenses have in common: writing, changing, cancelling and posting a draft, and its files. */
abstract class EntryController extends Controller
{
    public function __construct(protected readonly Transactions $transactions) {}

    abstract protected function type(): TransactionType;

    public function store(TransactionRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $next = $request->boolean('continue');

        if ($next) {
            Gate::authorize($this->type() === TransactionType::Income ? Ability::IncomePost->value : Ability::ExpensesCreate->value);
        }

        // Saving and posting succeed together, so a refused entry leaves no draft behind.
        $entry = DB::transaction(function () use ($request, $user, $next): Transaction {
            $entry = $this->transactions->draft($this->type(), $request->details($this->type() === TransactionType::Income), $request->string('request_key')->toString(), $user);

            if ($entry->wasRecentlyCreated) {
                $this->keep($entry, $request->file('files') ?? []);

                if ($next) {
                    $this->type() === TransactionType::Income ? $this->transactions->post($entry, $user) : $this->transactions->submit($entry, $user);
                }
            }

            return $entry;
        });
        $message = match (true) {
            ! $next => __('The draft has been saved.'),
            $this->type() === TransactionType::Income => __('The income has been posted.'),
            default => __('The expense has been sent for approval.'),
        };

        return back()->with('success', $message)->with('link', $user->can(Ability::TransactionsView->value) ? route('transactions.show', $entry, false) : null);
    }

    public function update(TransactionRequest $request, Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $this->own($entry);
        DB::transaction(function () use ($request, $entry, $user): void {
            $this->transactions->update($entry, $request->details($this->type() === TransactionType::Income), $user);
            $this->keep($entry, $request->file('files') ?? []);
        });

        return back()->with('success', __('The draft has been saved.'));
    }

    public function cancel(Request $request, Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $this->own($entry);
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transactions->cancel($entry, $request->string('reason')->toString(), $user);

        return back()->with('success', __('The draft has been cancelled.'));
    }

    public function post(Transaction $entry, #[CurrentUser] User $user): RedirectResponse
    {
        $this->own($entry);
        $this->transactions->post($entry, $user);

        return back()->with('success', $this->type() === TransactionType::Income ? __('The income has been posted.') : __('The expense has been posted.'));
    }

    /** Also for posted entries, because a bill often arrives later. */
    public function attach(Request $request, Transaction $entry): RedirectResponse
    {
        $this->own($entry);
        $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => TransactionRequest::FILE]);
        Refuse::when($entry->status === TransactionStatus::Cancelled, 'files', __('This entry was cancelled.'));
        DB::transaction(fn () => $this->keep($entry, $request->file('files')));

        return back()->with('success', __('The files have been added.'));
    }

    /** Only from a draft. The files of a posted entry are its proof. */
    public function detach(Transaction $entry, TransactionAttachment $attachment): RedirectResponse
    {
        $this->own($entry);
        DB::transaction(function () use ($entry, $attachment): void {
            $entry = Transaction::query()->lockForUpdate()->findOrFail($entry->id);
            Refuse::when($entry->status !== TransactionStatus::Draft, 'entry', __('This entry is not a draft any more. Reload the page.'));
            $attachment->delete();
            Audit::write('document_deleted', 'finance', $entry, $entry->code(), ['document' => $attachment->original_name]);
        });
        Storage::delete($attachment->path);

        return back()->with('success', __('The file has been deleted.'));
    }

    /** An expense cannot be opened through an address for income, because the permissions differ. */
    protected function own(Transaction $entry): void
    {
        abort_unless($entry->type === $this->type() && ! $entry->is_reversal, 404);
    }

    /** @param  array<int, UploadedFile>  $files */
    private function keep(Transaction $entry, array $files): void
    {
        foreach ($files as $file) {
            $name = Str::limit($file->getClientOriginalName(), 200, '');
            $entry->attachments()->create([
                'path' => $file->store("transactions/{$entry->id}"), 'original_name' => $name,
                'mime' => $file->getMimeType(), 'size' => $file->getSize(),
            ]);
            Audit::write('document_added', 'finance', $entry, $entry->code(), null, ['document' => $name]);
        }
    }
}
