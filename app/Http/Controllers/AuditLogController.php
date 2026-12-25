<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public const MODULES = ['access', 'members', 'committees', 'meetings', 'advisors', 'teams', 'activities', 'finance', 'fees', 'accounts', 'beneficiaries', 'finance_setup', 'imports', 'setup', 'reports', 'users', 'roles', 'settings'];

    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'module' => ['nullable', 'string', 'max:40'],
            'user' => ['nullable', 'integer'],
        ]);

        $logs = AuditLog::query()->with('user:id,name')
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', "{$from} 00:00:00"))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', "{$to} 23:59:59"))
            ->when($filters['module'] ?? null, fn (Builder $query, string $module) => $query->where('module', $module))
            ->when($filters['user'] ?? null, fn (Builder $query, int|string $user) => $query->where('user_id', $user))
            ->latest('id')
            ->paginate(30)->withQueryString()
            ->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'at' => $log->created_at->toIso8601String(),
                'user' => $log->user?->name,
                'event' => $log->event,
                'module' => $log->module,
                'subject' => $log->subject_label,
                'old' => $log->old_values,
                'new' => $log->new_values,
                'reason' => $log->reason,
                'ip' => $log->ip_address,
            ]);

        return Inertia::render('AuditLog/Index', [
            'logs' => $logs,
            'filters' => ['from' => null, 'to' => null, 'module' => null, 'user' => null, ...$filters],
            'modules' => self::MODULES,
            'users' => User::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
        ]);
    }
}
