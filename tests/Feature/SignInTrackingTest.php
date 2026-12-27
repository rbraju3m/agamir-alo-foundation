<?php

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Member;
use App\Models\PageVisit;
use App\Models\SignIn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const PHONE = [
    'User-Agent' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
    'Sec-CH-UA-Model' => '"SM-A515F"', 'Sec-CH-UA-Platform' => '"Android"', 'Sec-CH-UA-Platform-Version' => '"13.0.0"',
];

/** Signs in with the form, as people do. */
function signIn(User $user, array $headers = PHONE, string $password = 'password1'): void
{
    test()->withHeaders($headers)->post('/login', ['login' => $user->email, 'password' => $password]);
}

test('a sign-in is kept with the person, the device and the address', function () {
    $user = superAdmin();
    signIn($user);

    $signIn = SignIn::query()->sole();
    expect($signIn->only(['user_id', 'device_type', 'device', 'platform', 'ip_address', 'is_remembered', 'ended_at']))
        ->toBe(['user_id' => $user->id, 'device_type' => 'phone', 'device' => 'Samsung Galaxy A51', 'platform' => 'Android 13.0', 'ip_address' => '127.0.0.1', 'is_remembered' => false, 'ended_at' => null])
        ->and($signIn->browser)->toStartWith('Chrome')->and($signIn->state())->toBe('working')
        ->and(AuditLog::query()->where('event', 'signed_in')->sole()->sign_in_id)->toBe($signIn->id);

    $this->post('/logout');
    expect($signIn->fresh()?->state())->toBe('signed_out')->and(AuditLog::query()->where('event', 'signed_out')->sole()->sign_in_id)->toBe($signIn->id);
});

test('a browser that says nothing about itself can sign in too', function () {
    signIn(superAdmin(), ['User-Agent' => "\xff<script>"]);
    $this->get('/sign-ins')->assertOk();
    expect(SignIn::query()->sole()->device)->toBeNull();
});

test('the address of the visitor is believed only from Cloudflare', function (string $server, string $expected) {
    $this->withServerVariables(['REMOTE_ADDR' => $server]);
    signIn(superAdmin(), ['X-Forwarded-For' => '203.0.113.9']);
    expect(SignIn::query()->sole()->ip_address)->toBe($expected);
})->with([['104.18.11.251', '203.0.113.9'], ['198.51.100.7', '198.51.100.7']]);

test('pages that are opened and what is changed belong to the sign-in', function () {
    $admin = superAdmin();
    $member = Member::factory()->create(['name_bn' => 'রহিম']);
    $helped = Beneficiary::create(['name' => 'করিমন']);
    signIn($admin);

    $this->get('/members?search=01712345678')->assertOk();
    $this->get('/members?page=2')->assertOk(); // The same page.
    $this->get('/members/choices?search=x')->assertOk(); // Not a page.
    $this->get("/members/{$member->id}")->assertOk();
    $this->get("/beneficiaries/{$helped->id}")->assertOk();
    $this->get('/members/999999')->assertNotFound();
    $this->post('/setup/positions', ['name_bn' => 'নতুন পদ', 'name_en' => null, 'sort_order' => 99, 'is_active' => true, 'is_exclusive' => false, 'can_combine' => true])->assertSessionHasNoErrors();

    $signIn = SignIn::query()->sole();
    expect(PageVisit::query()->orderBy('id')->get()->map->only(['sign_in_id', 'path', 'subject'])->all())->toBe([
        ['sign_in_id' => $signIn->id, 'path' => '/members', 'subject' => null],
        ['sign_in_id' => $signIn->id, 'path' => "/members/{$member->id}", 'subject' => $member->auditLabel()],
        ['sign_in_id' => $signIn->id, 'path' => "/beneficiaries/{$helped->id}", 'subject' => null],
    ])->and(json_encode(PageVisit::all()))->not->toContain('01712345678')
        ->and(AuditLog::query()->where(['module' => 'setup', 'user_id' => $admin->id])->sole()->sign_in_id)->toBe($signIn->id);

    $steps = collect($this->get("/sign-ins/{$signIn->id}")->assertOk()->inertiaProps('steps.data'));
    expect($steps->last()['change']['event'])->toBe('signed_in')
        ->and($steps->whereNotNull('visit'))->toHaveCount(3)
        ->and($steps->whereNotNull('change')->pluck('change.event')->sort()->values()->all())->toBe(['created', 'signed_in']);
    $list = $this->get("/sign-ins?user={$admin->id}")->assertOk();
    expect($list->inertiaProps('sign_ins.data'))->toHaveCount(1)
        ->and($this->get('/sign-ins?user='.User::factory()->create()->id)->inertiaProps('sign_ins.data'))->toBe([])
        ->and($this->get('/audit-log?module=setup')->inertiaProps('logs.data.0.device'))->toStartWith('Samsung Galaxy A51');
});

test('someone who was signed in already is tracked from their next page', function () {
    $user = superAdmin();
    $this->actingAs($user)->get('/members')->assertOk();
    $first = SignIn::query()->sole();
    expect($first->user_id)->toBe($user->id)->and(PageVisit::query()->sole()->sign_in_id)->toBe($first->id);

    $this->travel(30)->minutes();
    expect($first->fresh()?->state())->toBe('away');
    $this->get('/members')->assertOk();
    expect($first->fresh()?->state())->toBe('working')->and(PageVisit::query()->count())->toBe(2);

    // Another person never writes under the sign-in of the first.
    $this->actingAs($other = superAdmin())->get('/teams')->assertOk();
    expect(PageVisit::query()->latest('id')->first()?->sign_in_id)->toBe(SignIn::query()->where('user_id', $other->id)->sole()->id);
});

test('a wrong password is kept with the device, but never the password', function () {
    $user = superAdmin();
    signIn($user, password: 'my-secret-guess');

    $line = AuditLog::query()->where('event', 'sign_in_failed')->sole();
    expect($line->new_values['device'])->toStartWith('Samsung Galaxy A51')->and(json_encode($line))->not->toContain('my-secret-guess')
        ->and(SignIn::query()->count())->toBe(0);
});

test('deactivating someone ends their sign-ins, and a new password only the other ones', function () {
    $user = User::factory()->create();
    $old = SignIn::create(['user_id' => $user->id]);
    $this->actingAs(superAdmin()->refresh())->post("/users/{$user->id}/deactivate")->assertSessionHasNoErrors();
    expect($old->fresh()?->ended_at)->not->toBeNull();

    $this->post('/logout');
    $admin = superAdmin();
    $elsewhere = SignIn::create(['user_id' => $admin->id]);
    signIn($admin);
    $here = SignIn::query()->where('user_id', $admin->id)->latest('id')->firstOrFail();
    $this->put('/account/password', ['current_password' => 'password1', 'password' => 'new-Password-1', 'password_confirmation' => 'new-Password-1'])->assertSessionHasNoErrors();
    expect($elsewhere->fresh()?->ended_at)->not->toBeNull()->and($here->fresh()?->ended_at)->toBeNull();
});

test('opened pages are removed after a year, and sign-ins stay', function () {
    $signIn = SignIn::create(['user_id' => superAdmin()->id]);
    PageVisit::create(['sign_in_id' => $signIn->id, 'path' => '/old']);
    $this->travel(200)->days();
    PageVisit::create(['sign_in_id' => $signIn->id, 'path' => '/new']);
    $this->travel(200)->days();
    $this->artisan('model:prune', ['--model' => [PageVisit::class]]);
    expect(PageVisit::query()->pluck('path')->all())->toBe(['/new'])->and($signIn->fresh())->not->toBeNull();
});

test('work goes on when tracking fails', function () {
    $user = superAdmin();
    $this->actingAs($user);
    DB::statement('rename table page_visits to page_visits_away');

    try {
        $this->get('/members')->assertOk();
    } finally {
        DB::statement('rename table page_visits_away to page_visits');
    }
});
