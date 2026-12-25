<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit;

test('a line cannot be changed or deleted', function () {
    $log = Audit::write('created', 'users');

    expect(fn () => $log->update(['event' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and($log->fresh()?->event)->toBe('created');
});

test('a change keeps the old and new values and who made it', function () {
    $admin = superAdmin();
    $user = User::factory()->create(['name' => 'Old Name']);
    $this->actingAs($admin)->put("/users/{$user->id}", ['name' => 'New Name', 'email' => $user->email, 'mobile' => $user->mobile, 'password' => '', 'roles' => []]);

    $log = AuditLog::query()->where('event', 'updated')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->old_values)->toBe(['name' => 'Old Name'])->and($log->new_values)->toBe(['name' => 'New Name'])
        ->and($log->ip_address)->not->toBeNull();
});

test('the page filters by module, user and date', function () {
    $admin = superAdmin();
    AuditLog::query()->toBase()->delete();
    Audit::write('created', 'users', userId: $admin->id);
    $this->travelTo('2026-01-05 23:30:00');
    Audit::write('updated', 'settings');
    $this->travelBack();

    $events = fn (string $query) => collect($this->actingAs($admin)->get("/audit-log?{$query}")->assertOk()->inertiaProps('logs.data'))->pluck('event')->all();
    expect($events('module=users'))->toBe(['created'])
        ->and($events("user={$admin->id}"))->toBe(['created'])
        ->and($events('from=2026-01-05&to=2026-01-05'))->toBe(['updated'])
        ->and($events(''))->toBe(['updated', 'created']);
});
