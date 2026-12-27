<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\PageVisit;
use App\Models\SignIn;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Device;
use Illuminate\Http\Request;

/** Remembers who signed in, on which device, and which pages they opened (rules L5 to L8). */
class SignIns
{
    /** In the session: the sign-in, and whose it is. */
    private const KEY = 'sign_in';

    /** The same page again within these minutes is a filter, a next page or the way back from a form. */
    private const SAME_PAGE = 10;

    /** The sign-in that this request belongs to. */
    public static function currentId(?int $userId): ?int
    {
        $kept = request()->hasSession() ? request()->session()->get(self::KEY) : null;

        return $userId !== null && is_array($kept) && $kept['user'] === $userId ? $kept['id'] : null;
    }

    public function start(User $user, bool $isRemembered): void
    {
        $request = request();

        if (! $request->hasSession()) {
            return;
        }

        $signIn = SignIn::create([...Device::of($request), 'user_id' => $user->id, 'ip_address' => $request->ip(), 'is_remembered' => $isRemembered, 'last_seen_at' => now()]);
        $request->session()->put(self::KEY, ['id' => $signIn->id, 'user' => $user->id]);
    }

    /** Notes that someone is still there. Whoever was signed in before this was built gets a sign-in now. */
    public function seen(User $user): void
    {
        $id = self::currentId($user->id);

        if ($id === null) {
            $this->start($user, false);
        } else {
            SignIn::query()->whereKey($id)->where('last_seen_at', '<', now()->subMinute())->update(['last_seen_at' => now()]);
        }
    }

    public function end(User $user): void
    {
        SignIn::query()->whereKey(self::currentId($user->id))->whereNull('ended_at')->update(['last_seen_at' => now(), 'ended_at' => now()]);
    }

    /** After every session of a user was ended. Someone who changed their own password goes on working. */
    public function endAll(User $user): void
    {
        SignIn::query()->where('user_id', $user->id)->whereNull('ended_at')->whereKeyNot(self::currentId($user->id) ?? 0)->update(['ended_at' => now()]);
    }

    /** Keeps the address without what was searched or chosen, as that can hold a name or a mobile number. */
    public function opened(Request $request, User $user): void
    {
        $id = self::currentId($user->id);
        $path = mb_substr('/'.ltrim($request->path(), '/'), 0, 255);
        $last = PageVisit::query()->where('sign_in_id', $id)->latest('id')->first();

        if ($id === null || ($last?->path === $path && $last->created_at->greaterThan(now()->subMinutes(self::SAME_PAGE)))) {
            return;
        }

        PageVisit::create(['sign_in_id' => $id, 'path' => $path, 'subject' => $this->subject($request), 'ip_address' => $request->ip()]);
    }

    /** Whose or which page it was. Not who received help, because reading the log does not give the right to know that. */
    private function subject(Request $request): ?string
    {
        $record = array_values(array_filter($request->route()?->parameters() ?? [], is_object(...)))[0] ?? null;

        return match (true) {
            $record === null, $record instanceof Beneficiary => null,
            $record instanceof Transaction => $record->code(),
            method_exists($record, 'auditLabel') => $record->auditLabel(),
            default => null,
        };
    }
}
