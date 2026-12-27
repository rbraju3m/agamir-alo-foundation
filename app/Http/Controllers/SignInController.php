<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PageVisit;
use App\Models\SignIn;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Who signed in, on which device, and what they did there. */
class SignInController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'user' => ['nullable', 'integer'],
        ]);

        $signIns = SignIn::query()->with('user:id,name')
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', "{$from} 00:00:00"))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', "{$to} 23:59:59"))
            ->when($filters['user'] ?? null, fn (Builder $query, int|string $user) => $query->where('user_id', $user))
            ->latest('id')
            ->paginate(20)->withQueryString()
            ->through($this->describe(...));

        return Inertia::render('SignIns/Index', [
            'sign_ins' => $signIns,
            'filters' => ['from' => null, 'to' => null, 'user' => null, ...$filters],
            'users' => User::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
        ]);
    }

    public function show(SignIn $signIn): Response
    {
        $visits = PageVisit::query()->toBase()->where('sign_in_id', $signIn->id)->selectRaw("'visit' as kind, id, created_at");
        $steps = DB::query()->fromSub(
            AuditLog::query()->toBase()->where('sign_in_id', $signIn->id)->selectRaw("'change' as kind, id, created_at")->unionAll($visits), 'steps',
        )->orderByDesc('created_at')->orderByDesc('kind')->orderByDesc('id')->paginate(50);
        $of = fn (string $kind): array => $steps->getCollection()->where('kind', $kind)->pluck('id')->all();
        $pages = PageVisit::query()->findMany($of('visit'))->keyBy('id');
        $changes = AuditLog::query()->with('user:id,name', 'signIn')->findMany($of('change'))->keyBy('id');

        return Inertia::render('SignIns/Show', [
            'sign_in' => [...$this->describe($signIn->load('user:id,name')), 'user_agent' => $signIn->user_agent, 'is_remembered' => $signIn->is_remembered],
            'steps' => $steps->through(function (object $step) use ($pages, $changes): array {
                if ($step->kind === 'change') {
                    return ['key' => "change-{$step->id}", 'visit' => null, 'change' => $changes[$step->id]->describe()];
                }

                $page = $pages[$step->id];

                return ['key' => "visit-{$step->id}", 'visit' => ['at' => $page->created_at->toIso8601String(), 'path' => $page->path, 'subject' => $page->subject], 'change' => null];
            }),
        ]);
    }

    /** @return array<string, mixed> */
    private function describe(SignIn $signIn): array
    {
        return [
            'id' => $signIn->id,
            'user' => $signIn->user?->name,
            'user_id' => $signIn->user_id,
            'device_type' => $signIn->device_type,
            'device' => $signIn->device,
            'platform' => $signIn->platform,
            'browser' => $signIn->browser,
            'ip' => $signIn->ip_address,
            'at' => $signIn->created_at->toIso8601String(),
            'last_seen_at' => $signIn->last_seen_at->toIso8601String(),
            'ended_at' => $signIn->ended_at?->toIso8601String(),
            'state' => $signIn->state(),
        ];
    }
}
