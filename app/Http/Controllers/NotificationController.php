<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Models\User;
use App\Services\Notices;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The bell and its page. Everyone sees and changes only their own notices. */
class NotificationController extends Controller
{
    /** Under the bell. */
    private const RECENT = 8;

    public function __construct(private readonly Notices $notices) {}

    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $unread = $request->query('show') === 'unread';

        // Whoever looks at the page has seen what is new, but a page that is only fetched in advance was not looked at.
        if ($request->header('Purpose') !== 'prefetch') {
            $this->of($user)->whereNull('seen_at')->update(['seen_at' => now()]);
        }

        $list = $this->of($user)->when($unread, fn (Builder $query) => $query->whereNull('read_at'))->latest('id')->paginate(20)->withQueryString();
        $rows = $this->notices->describe($list->getCollection(), $user);

        return Inertia::render('Notifications/Index', [
            'notices' => $list->setCollection(collect($rows)),
            'show' => $unread ? 'unread' : 'all',
            'unread' => $this->unread($user),
        ]);
    }

    /** For the bell. */
    public function recent(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json([
            'news' => Notices::newsFor($user),
            'unread' => $this->unread($user),
            'notices' => $this->notices->describe($this->of($user)->latest('id')->limit(self::RECENT)->get(), $user),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The bell was opened. What came after the last line it showed is still new. */
    public function seen(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $last = (int) $request->validate(['last' => ['required', 'integer']])['last'];
        $this->of($user)->whereNull('seen_at')->where('id', '<=', $last)->update(['seen_at' => now()]);

        return response()->json(['news' => Notices::newsFor($user)]);
    }

    /** Goes to what the notice is about. */
    public function open(int $id, #[CurrentUser] User $user): RedirectResponse
    {
        $notice = $this->of($user)->findOrFail($id);
        $this->read($this->of($user)->whereKey($id));

        return redirect($this->notices->addressOf($notice, $user));
    }

    public function readAll(#[CurrentUser] User $user): RedirectResponse
    {
        $this->read($this->of($user));

        return back();
    }

    /** @return Builder<Notice> */
    private function of(User $user): Builder
    {
        return Notice::query()->where('user_id', $user->id);
    }

    private function unread(User $user): int
    {
        return $this->of($user)->whereNull('read_at')->count();
    }

    /** @param  Builder<Notice>  $notices */
    private function read(Builder $notices): void
    {
        $notices->whereNull('read_at')->update(['read_at' => now(), 'seen_at' => now()]);
    }
}
