<?php

use App\Enums\Ability;
use App\Enums\BuiltInRole;
use App\Models\ActivityType;
use App\Models\AdvisoryAssignment;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\Committee;
use App\Models\FeeRate;
use App\Models\Fund;
use App\Models\ImportBatch;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\PaymentMethod;
use App\Models\Position;
use App\Models\Role;
use App\Models\SignIn;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Every address that needs a permission. A test below fails when one is missing here. */
dataset('protected', [
    'members.index' => ['GET', '/members', Ability::MembersView],
    'members.export' => ['GET', '/members/export', Ability::MembersExport],
    'members.store' => ['POST', '/members', Ability::MembersCreate],
    'members.show' => ['GET', '/members/{member}', Ability::MembersView],
    'members.update' => ['POST', '/members/{member}', Ability::MembersUpdate],
    'members.approve' => ['POST', '/members/{member}/approve', Ability::MembersApprove],
    'members.reject' => ['POST', '/members/{member}/reject', Ability::MembersApprove],
    'members.status' => ['POST', '/members/{member}/status', Ability::MembersChangeStatus],
    'members.documents.store' => ['POST', '/members/{member}/documents', Ability::MembersSensitive],
    'members.documents.show' => ['GET', '/members/{member}/documents/{document}', Ability::MembersSensitive],
    'members.documents.destroy' => ['DELETE', '/members/{member}/documents/{document}', Ability::MembersSensitive],
    'advisors.index' => ['GET', '/advisors', Ability::AdvisorsView],
    'advisors.store' => ['POST', '/advisors', Ability::AdvisorsManage],
    'advisors.update' => ['PUT', '/advisors/{advisor}', Ability::AdvisorsManage],
    'advisors.end' => ['POST', '/advisors/{advisor}/end', Ability::AdvisorsManage],
    'committees.index' => ['GET', '/committees', Ability::CommitteesView],
    'committees.show' => ['GET', '/committees/{committee}', Ability::CommitteesView],
    'committees.store' => ['POST', '/committees', Ability::CommitteesManage],
    'committees.update' => ['PUT', '/committees/{committee}', Ability::CommitteesManage],
    'committees.destroy' => ['DELETE', '/committees/{committee}', Ability::CommitteesManage],
    'committees.start' => ['POST', '/committees/{committee}/start', Ability::CommitteesManage],
    'committees.end' => ['POST', '/committees/{committee}/end', Ability::CommitteesManage],
    'committees.assign' => ['POST', '/committees/{committee}/assign', Ability::CommitteesManage],
    'committees.replace' => ['POST', '/committees/{committee}/places/{seat}/replace', Ability::CommitteesManage],
    'committees.change-position' => ['PUT', '/committees/{committee}/places/{seat}', Ability::CommitteesManage],
    'committees.end-place' => ['POST', '/committees/{committee}/places/{seat}/end', Ability::CommitteesManage],
    'committees.remove-place' => ['DELETE', '/committees/{committee}/places/{seat}', Ability::CommitteesManage],
    'teams.index' => ['GET', '/teams', Ability::TeamsView],
    'teams.show' => ['GET', '/teams/{team}', Ability::TeamsView],
    'teams.store' => ['POST', '/teams', Ability::TeamsManage],
    'teams.update' => ['PUT', '/teams/{team}', Ability::TeamsManage],
    'teams.assign' => ['POST', '/teams/{team}/assign', Ability::TeamsManage],
    'teams.leader' => ['POST', '/teams/{team}/leader', Ability::TeamsManage],
    'teams.activate' => ['POST', '/teams/{team}/activate', Ability::TeamsManage],
    'teams.deactivate' => ['POST', '/teams/{team}/deactivate', Ability::TeamsManage],
    'teams.reopen' => ['POST', '/teams/{team}/reopen', Ability::TeamsManage],
    'teams.end-place' => ['POST', '/teams/{team}/places/{team_place}/end', Ability::TeamsManage],
    'meetings.index' => ['GET', '/meetings', Ability::MeetingsView],
    'meetings.show' => ['GET', '/meetings/{meeting}', Ability::MeetingsView],
    'meetings.store' => ['POST', '/meetings', Ability::MeetingsManage],
    'meetings.update' => ['PUT', '/meetings/{meeting}', Ability::MeetingsManage],
    'meetings.attendance' => ['PUT', '/meetings/{meeting}/attendance', Ability::MeetingsManage],
    'meetings.explain' => ['PUT', '/meetings/{meeting}/attendance/{attendance}/explanation', Ability::MeetingsManage],
    'activities.index' => ['GET', '/activities', Ability::ActivitiesView],
    'activities.show' => ['GET', '/activities/{activity}', Ability::ActivitiesView],
    'activities.file' => ['GET', '/activities/{activity}/attachments/{activity_file}', Ability::ActivitiesView],
    'activities.store' => ['POST', '/activities', Ability::ActivitiesManage],
    'activities.update' => ['PUT', '/activities/{activity}', Ability::ActivitiesManage],
    'activities.destroy' => ['DELETE', '/activities/{activity}', Ability::ActivitiesManage],
    'activities.add' => ['POST', '/activities/{activity}/members', Ability::ActivitiesManage],
    'activities.participation' => ['PUT', '/activities/{activity}/participation', Ability::ActivitiesManage],
    'activities.remove' => ['DELETE', '/activities/{activity}/members/{activity_place}', Ability::ActivitiesManage],
    'activities.attach' => ['POST', '/activities/{activity}/attachments', Ability::ActivitiesManage],
    'activities.detach' => ['DELETE', '/activities/{activity}/attachments/{activity_file}', Ability::ActivitiesManage],
    'reports.members' => ['GET', '/reports/members', Ability::ReportsMembers],
    'reports.activities' => ['GET', '/reports/activities', Ability::ReportsActivities],
    'reports.fees' => ['GET', '/reports/fees', Ability::ReportsFees],
    'reports.finance' => ['GET', '/reports/finance', Ability::ReportsFinance],
    'transactions.index' => ['GET', '/transactions', Ability::TransactionsView],
    'transactions.export' => ['GET', '/transactions/export', Ability::TransactionsExport],
    'transactions.show' => ['GET', '/transactions/{income}', Ability::TransactionsView],
    'transactions.receipt' => ['GET', '/transactions/{income}/receipt', Ability::TransactionsView],
    'transactions.file' => ['GET', '/transactions/{income}/attachments/{income_file}', Ability::TransactionsView],
    'transfers.store' => ['POST', '/transfers', Ability::TransfersCreate],
    'income.store' => ['POST', '/income', Ability::IncomeCreate],
    'income.update' => ['POST', '/income/{income}', Ability::IncomeCreate],
    'income.cancel' => ['POST', '/income/{income}/cancel', Ability::IncomeCreate],
    'income.attach' => ['POST', '/income/{income}/attachments', Ability::IncomeCreate],
    'income.detach' => ['DELETE', '/income/{income}/attachments/{income_file}', Ability::IncomeCreate],
    'income.post' => ['POST', '/income/{income}/post', Ability::IncomePost],
    'expenses.store' => ['POST', '/expenses', Ability::ExpensesCreate],
    'expenses.update' => ['POST', '/expenses/{expense}', Ability::ExpensesCreate],
    'expenses.cancel' => ['POST', '/expenses/{expense}/cancel', Ability::ExpensesCreate],
    'expenses.attach' => ['POST', '/expenses/{expense}/attachments', Ability::ExpensesCreate],
    'expenses.detach' => ['DELETE', '/expenses/{expense}/attachments/{expense_file}', Ability::ExpensesCreate],
    'expenses.post' => ['POST', '/expenses/{expense}/post', Ability::ExpensesPost],
    'expenses.submit' => ['POST', '/expenses/{expense}/submit', Ability::ExpensesCreate],
    'expenses.approve' => ['POST', '/expenses/{expense}/approve', Ability::ExpensesApprove],
    'expenses.return' => ['POST', '/expenses/{expense}/return', Ability::ExpensesApprove],
    'reversals.store' => ['POST', '/transactions/{income}/reversal-request', Ability::ReversalsRequest],
    'reversals.approve' => ['POST', '/reversal-requests/{reversal}/approve', Ability::ReversalsApprove],
    'reversals.refuse' => ['POST', '/reversal-requests/{reversal}/refuse', Ability::ReversalsApprove],
    'beneficiaries.index' => ['GET', '/beneficiaries', Ability::BeneficiariesView],
    'beneficiaries.choices' => ['GET', '/beneficiaries/choices', Ability::BeneficiariesView],
    'beneficiaries.show' => ['GET', '/beneficiaries/{beneficiary}', Ability::BeneficiariesView],
    'beneficiaries.store' => ['POST', '/beneficiaries', Ability::BeneficiariesManage],
    'beneficiaries.update' => ['PUT', '/beneficiaries/{beneficiary}', Ability::BeneficiariesManage],
    'accounts.index' => ['GET', '/accounts', Ability::AccountsView],
    'accounts.store' => ['POST', '/accounts', Ability::AccountsManage],
    'accounts.update' => ['PUT', '/accounts/{account}', Ability::AccountsManage],
    'accounts.statement' => ['GET', '/accounts/{account}/statement', Ability::AccountsView],
    'accounts.identifier' => ['GET', '/accounts/{account}/identifier', Ability::AccountsIdentifiers],
    'accounts.reconcile' => ['POST', '/accounts/{account}/reconciliations', Ability::AccountsReconcile],
    'books.lock' => ['PUT', '/books/lock', Ability::BooksLock],
    'fees.index' => ['GET', '/fees', Ability::FeesView],
    'fees.member' => ['GET', '/fees/members/{member}', Ability::FeesView],
    'fees.collection' => ['GET', '/fees/collection', Ability::FeesCollect],
    'fees.collect' => ['POST', '/fees/collection', Ability::FeesCollect],
    'fees.create-dues' => ['POST', '/fees/dues', Ability::FeesCollect],
    'fees.start' => ['PUT', '/fees/start-months', Ability::FeesExempt],
    'fees.exempt' => ['POST', '/fees/members/{member}/exemptions', Ability::FeesExempt],
    'fees.end-exemption' => ['POST', '/fees/exemptions/{exemption}/end', Ability::FeesExempt],
    'fees.waive' => ['POST', '/fees/dues/{due}/waive', Ability::FeesExempt],
    'fees.restore' => ['POST', '/fees/dues/{due}/restore', Ability::FeesExempt],
    'setup.fees' => ['GET', '/setup/fees', Ability::SetupFinance],
    'setup.fees.update' => ['PUT', '/setup/fees', Ability::SetupFinance],
    'setup.rates.store' => ['POST', '/setup/fee-rates', Ability::SetupFinance],
    'setup.rates.update' => ['PUT', '/setup/fee-rates/{rate}', Ability::SetupFinance],
    'setup.rates.destroy' => ['DELETE', '/setup/fee-rates/{rate}', Ability::SetupFinance],
    'setup.finance' => ['GET', '/setup/finance', Ability::SetupFinance],
    'setup.categories.store' => ['POST', '/setup/categories', Ability::SetupFinance],
    'setup.categories.update' => ['PUT', '/setup/categories/{category}', Ability::SetupFinance],
    'setup.categories.destroy' => ['DELETE', '/setup/categories/{category}', Ability::SetupFinance],
    'setup.methods.store' => ['POST', '/setup/payment-methods', Ability::SetupFinance],
    'setup.methods.update' => ['PUT', '/setup/payment-methods/{method}', Ability::SetupFinance],
    'setup.methods.destroy' => ['DELETE', '/setup/payment-methods/{method}', Ability::SetupFinance],
    'setup.funds.store' => ['POST', '/setup/funds', Ability::SetupFinance],
    'setup.funds.update' => ['PUT', '/setup/funds/{fund}', Ability::SetupFinance],
    'setup.funds.destroy' => ['DELETE', '/setup/funds/{fund}', Ability::SetupFinance],
    'imports.members.index' => ['GET', '/imports/members', Ability::ImportsMembers],
    'imports.members.template' => ['GET', '/imports/members/template', Ability::ImportsMembers],
    'imports.members.store' => ['POST', '/imports/members', Ability::ImportsMembers],
    'imports.members.show' => ['GET', '/imports/members/{batch}', Ability::ImportsMembers],
    'imports.members.map' => ['PUT', '/imports/members/{batch}/mapping', Ability::ImportsMembers],
    'imports.members.correct' => ['PUT', '/imports/members/{batch}/rows/{row}', Ability::ImportsMembers],
    'imports.members.skip' => ['POST', '/imports/members/{batch}/rows/{row}/skip', Ability::ImportsMembers],
    'imports.members.accept' => ['POST', '/imports/members/{batch}/accept', Ability::ImportsMembers],
    'imports.members.undo' => ['POST', '/imports/members/{batch}/undo', Ability::ImportsMembers],
    'imports.members.discard' => ['DELETE', '/imports/members/{batch}', Ability::ImportsMembers],
    'setup.organization' => ['GET', '/setup/organization', Ability::SetupOrganization],
    'setup.types.store' => ['POST', '/setup/member-types', Ability::SetupOrganization],
    'setup.types.update' => ['PUT', '/setup/member-types/{type}', Ability::SetupOrganization],
    'setup.types.destroy' => ['DELETE', '/setup/member-types/{type}', Ability::SetupOrganization],
    'setup.positions.store' => ['POST', '/setup/positions', Ability::SetupOrganization],
    'setup.positions.update' => ['PUT', '/setup/positions/{position}', Ability::SetupOrganization],
    'setup.positions.destroy' => ['DELETE', '/setup/positions/{position}', Ability::SetupOrganization],
    'setup.activity-types.store' => ['POST', '/setup/activity-types', Ability::SetupOrganization],
    'setup.activity-types.update' => ['PUT', '/setup/activity-types/{activity_type}', Ability::SetupOrganization],
    'setup.activity-types.destroy' => ['DELETE', '/setup/activity-types/{activity_type}', Ability::SetupOrganization],
    'setup.teams' => ['PUT', '/setup/teams', Ability::SetupOrganization],
    'users.index' => ['GET', '/users', Ability::UsersView],
    'users.store' => ['POST', '/users', Ability::UsersManage],
    'users.update' => ['PUT', '/users/{user}', Ability::UsersManage],
    'users.photo' => ['GET', '/users/{user}/photo', Ability::UsersView],
    'users.deactivate' => ['POST', '/users/{user}/deactivate', Ability::UsersManage],
    'users.activate' => ['POST', '/users/{user}/activate', Ability::UsersManage],
    'roles.index' => ['GET', '/roles', Ability::RolesManage],
    'roles.store' => ['POST', '/roles', Ability::RolesManage],
    'roles.update' => ['PUT', '/roles/{role}', Ability::RolesManage],
    'roles.destroy' => ['DELETE', '/roles/{role}', Ability::RolesManage],
    'settings.edit' => ['GET', '/settings', Ability::SettingsManage],
    'settings.parts' => ['PUT', '/settings/parts', Ability::SettingsManage],
    'settings.update' => ['POST', '/settings', Ability::SettingsManage],
    'audit-log' => ['GET', '/audit-log', Ability::AuditView],
    'sign-ins.index' => ['GET', '/sign-ins', Ability::AuditView],
    'sign-ins.show' => ['GET', '/sign-ins/{sign_in}', Ability::AuditView],
]);

test('an address opens only with its permission', function (string $method, string $path, Ability $ability) {
    $path = preg_replace_callback('/\{(\w+)}/', fn (array $part): string => (string) exampleOf($part[1])->getKey(), $path);
    $others = array_values(array_diff(Ability::names(), [$ability->value]));

    $this->call($method, $path)->assertRedirect('/login');
    $this->actingAs(userWith(...$others))->call($method, $path)->assertForbidden();
    expect($this->actingAs(userWith($ability->value))->call($method, $path)->getStatusCode())->not->toBe(403);
})->with('protected');

/** One saved record of each kind that an address can name. Records that belong together share their parent. */
function exampleOf(string $kind): Model
{
    $member = Member::query()->first() ?? Member::factory()->create();
    $dates = ['member_id' => $member->id, 'started_on' => '2026-01-01'];
    $committee = fn () => Committee::query()->firstOrCreate(['name_bn' => 'কমিটি'], ['type' => 'sub', 'starts_on' => '2026-01-01', 'status' => 'draft']);
    $team = fn () => Team::query()->firstOrCreate(['name_bn' => 'দল'], ['size' => 5, 'formed_on' => '2026-01-01', 'status' => 'forming']);
    $batch = fn () => ImportBatch::query()->firstOrCreate(['kind' => 'members'], ['original_name' => 'a.csv', 'file_hash' => str_repeat('a', 64), 'headers' => ['name'], 'status' => 'checked', 'row_count' => 1]);

    $entry = fn (string $type) => Transaction::query()->where('type', $type)->first() ?? draftOf($type);

    $meeting = fn () => Meeting::query()->firstOrCreate(['title' => 'সভা'], ['committee_id' => $committee()->id, 'held_on' => '2026-01-02', 'status' => 'held']);

    return match ($kind) {
        'user' => User::factory()->create(),
        'sign_in' => SignIn::create(['user_id' => User::factory()->create()->id]),
        'role' => Role::create(['name' => 'Unused', 'guard_name' => 'web']),
        'member' => $member,
        'document' => $member->documents()->create(['title' => 'NID', 'path' => 'nothing.pdf', 'mime' => 'application/pdf', 'size' => 1]),
        'advisor' => AdvisoryAssignment::create([...$dates, 'designation' => 'Advisor']),
        'committee' => $committee(),
        'seat' => $committee()->places()->create([...$dates, 'position_id' => Position::query()->firstOrFail()->id]),
        'team' => $team(),
        'team_place' => $team()->places()->create([...$dates, 'role' => 'member']),
        'batch' => $batch(),
        'row' => $batch()->rows()->create(['row_no' => 2, 'raw' => ['x'], 'cleaned' => ['name_bn' => 'x']]),
        'income', 'expense' => $entry($kind),
        'income_file', 'expense_file' => $entry(Str::before($kind, '_'))->attachments()->create(['path' => 'nothing.pdf', 'original_name' => 'bill.pdf', 'mime' => 'application/pdf', 'size' => 1]),
        'reversal' => $entry('income')->reversalRequests()->create(['reason' => 'x', 'requested_by' => User::factory()->create()->id]),
        'beneficiary' => Beneficiary::create(['name' => 'করিমন']),
        'account' => account(),
        'category' => Category::create(['type' => 'income', 'name_bn' => 'নতুন']),
        'method' => PaymentMethod::create(['name_bn' => 'নতুন']),
        'fund' => Fund::create(['name_bn' => 'নতুন']),
        'exemption' => $member->feeExemptions()->create(['from_month' => '2026-01-01', 'reason' => 'x', 'approved_by' => User::factory()->create()->id]),
        'due' => $member->dues()->create(['month' => '2026-01-01', 'amount' => '100', 'source' => 'system']),
        'rate' => FeeRate::create(['member_type_id' => $member->member_type_id, 'effective_from' => '2026-01-01', 'amount' => '100']),
        'activity' => activity(),
        'activity_place' => activity()->places()->create(['member_id' => $member->id]),
        'activity_file' => activity()->attachments()->create(['path' => 'nothing.pdf', 'original_name' => 'list.pdf', 'mime' => 'application/pdf', 'size' => 1]),
        'activity_type' => ActivityType::create(['name_bn' => 'নতুন']),
        'meeting' => $meeting(),
        'attendance' => $meeting()->attendances()->create(['member_id' => $member->id, 'status' => 'absent']),
        'type' => MemberType::create(['name_bn' => 'নতুন']),
        'position' => Position::create(['name_bn' => 'নতুন']),
        default => throw new InvalidArgumentException($kind),
    };
}

test('whoever places members can look them up, and nobody else', function () {
    $member = Member::factory()->create(['name_bn' => 'রহিম', 'mobile' => '01712345678']);

    foreach (Ability::cases() as $ability) {
        $response = $this->actingAs(userWith($ability->value))->get('/members/choices?search=রহিম');
        in_array($ability, Ability::thatChooseMembers(), true)
            ? $response->assertOk()->assertJsonPath('0.id', $member->id)->assertJsonMissing(['mobile' => '01712345678'])
            : $response->assertForbidden();
    }
});

test('no address is left without a permission by mistake', function () {
    $open = ['dashboard', 'guide', 'account.show', 'account.password', 'account.phone-code', 'account.photo', 'account.photo.update', 'search', 'ask',
        'notifications.index', 'notifications.recent', 'notifications.seen', 'notifications.read', 'notifications.open']; // For everyone who is signed in.
    $unprotected = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('ready', $route->gatherMiddleware(), true))
        ->reject(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($name) => is_string($name) && str_starts_with($name, 'can:')))
        ->map->getName()->values()->all();

    expect($unprotected)->toEqualCanonicalizing($open);
});

test('a Super Admin may do everything, and the other roles start as the permission matrix says', function () {
    foreach (Ability::cases() as $ability) {
        expect(superAdmin()->can($ability->value))->toBeTrue();
    }

    $of = fn (BuiltInRole $role): array => Role::findByName($role->value)->permissions->pluck('name')->all();
    $see = ['members.view', 'advisors.view', 'committees.view', 'teams.view', 'activities.view'];

    // The lists that the owner gave. Activities and meetings are parts that are off, and count only when switched on.
    expect($of(BuiltInRole::Approver))->toEqualCanonicalizing([...$see, 'members.approve', 'transactions.view', 'expenses.approve', 'reversals.approve', 'beneficiaries.view', 'accounts.view', 'fees.view', 'fees.exempt', 'meetings.view', 'reports.members', 'reports.activities', 'reports.fees', 'reports.finance'])
        ->and($of(BuiltInRole::Accountant))->toEqualCanonicalizing([...$see, 'transactions.view', 'income.create', 'income.post', 'expenses.create', 'expenses.post', 'transfers.create', 'reversals.request', 'accounts.view', 'accounts.manage', 'accounts.identifiers', 'accounts.reconcile', 'fees.view', 'fees.collect', 'beneficiaries.view', 'beneficiaries.manage', 'reports.fees', 'reports.finance'])
        ->and($of(BuiltInRole::Admin))->toEqualCanonicalizing([...$see, 'members.create', 'members.update', 'members.change_status', 'members.sensitive', 'committees.manage', 'advisors.manage', 'teams.manage', 'meetings.view', 'meetings.manage', 'activities.manage', 'reports.members', 'reports.activities', 'setup.organization']);
});

test('seeding again gives a new permission once and leaves later changes alone', function () {
    $role = Role::findByName(BuiltInRole::Approver->value);
    $role->revokePermissionTo('teams.view');
    $this->seed(RoleSeeder::class);

    expect($role->fresh()->hasPermissionTo('teams.view'))->toBeFalse();
});
