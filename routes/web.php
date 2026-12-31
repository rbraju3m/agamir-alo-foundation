<?php

use App\Enums\Ability;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdvisorController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\AskAiController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CommitteeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\AccountController as FinancialAccountController;
use App\Http\Controllers\Finance\BeneficiaryController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\FeeController;
use App\Http\Controllers\Finance\IncomeController;
use App\Http\Controllers\Finance\ReversalController;
use App\Http\Controllers\Finance\TransactionController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberDocumentController;
use App\Http\Controllers\MemberImportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\Setup\FeeSetupController;
use App\Http\Controllers\Setup\FinanceSetupController;
use App\Http\Controllers\Setup\OrganizationSetupController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::put('/locale', LocaleController::class)->name('locale');
Route::get('/manifest.webmanifest', AppManifestController::class)->name('manifest');
Route::get('/logo', [SettingsController::class, 'logo'])->name('logo');

// The bell asks for news by itself, so this must not count as somebody working (rule N7). It has a counter of its own:
// otherwise its questions would use up the attempts for changing a password or asking the AI.
Route::get('/notifications/recent', [NotificationController::class, 'recent'])->middleware(['auth', 'ready', 'throttle:60,1,bell'])->name('notifications.recent');

Route::middleware(['auth', 'ready', 'tracked', 'reminded'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::inertia('/guide/{topic?}', 'Guide/Index')->where('topic', '[a-z-]+')->name('guide');
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::get('/account/phone-code', [AccountController::class, 'phoneCode'])->name('account.phone-code');
    Route::get('/account/photo', [AccountController::class, 'photo'])->name('account.photo');
    Route::post('/account/photo', [AccountController::class, 'updatePhoto'])->middleware('throttle:20,1,photo')->name('account.photo.update');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password');

    // Open to everyone who is signed in: the service leaves out what someone may not see.
    Route::get('/search', SearchController::class)->name('search');
    Route::post('/ask', AskAiController::class)->middleware('throttle:10,1')->name('ask');

    // Everyone reads only their own.
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/seen', 'seen')->name('seen');
        Route::post('/read', 'readAll')->name('read');
        Route::post('/{id}/open', 'open')->whereNumber('id')->name('open');
    });

    // Looking someone up to place them. The gate lists who needs it.
    Route::get('/members/choices', [MemberController::class, 'choices'])->name('members.choices')->can(Ability::CHOOSE_MEMBERS);

    Route::controller(MemberController::class)->prefix('members')->name('members.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::MembersView);
        Route::get('/export', 'export')->name('export')->can(Ability::MembersExport);
        Route::post('/', 'store')->name('store')->can(Ability::MembersCreate);
        Route::get('/{member}', 'show')->name('show')->can(Ability::MembersView);
        Route::post('/{member}', 'update')->name('update')->can(Ability::MembersUpdate); // POST, for the photo.
        Route::post('/{member}/approve', 'approve')->name('approve')->can(Ability::MembersApprove);
        Route::post('/{member}/reject', 'reject')->name('reject')->can(Ability::MembersApprove);
        Route::post('/{member}/status', 'changeStatus')->name('status')->can(Ability::MembersChangeStatus);
        Route::get('/{member}/photo', 'photo')->name('photo')->can(Ability::CHOOSE_MEMBERS);
    });

    Route::controller(MemberDocumentController::class)->prefix('members/{member}/documents')->name('members.documents.')
        ->can(Ability::MembersSensitive)->scopeBindings()->group(function () {
            Route::post('/', 'store')->name('store');
            Route::get('/{document}', 'show')->name('show');
            Route::delete('/{document}', 'destroy')->name('destroy');
        });

    Route::controller(AdvisorController::class)->prefix('advisors')->name('advisors.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::AdvisorsView);
        Route::post('/', 'store')->name('store')->can(Ability::AdvisorsManage);
        Route::put('/{advisor}', 'update')->name('update')->can(Ability::AdvisorsManage);
        Route::post('/{advisor}/end', 'end')->name('end')->can(Ability::AdvisorsManage);
    });

    Route::controller(CommitteeController::class)->prefix('committees')->name('committees.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::CommitteesView);
        Route::get('/{committee}', 'show')->name('show')->can(Ability::CommitteesView);
        Route::middleware('can:'.Ability::CommitteesManage->value)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{committee}', 'update')->name('update');
            Route::delete('/{committee}', 'destroy')->name('destroy');
            Route::post('/{committee}/start', 'start')->name('start');
            Route::post('/{committee}/end', 'end')->name('end');
            Route::post('/{committee}/assign', 'assign')->name('assign');
            Route::post('/{committee}/places/{place}/replace', 'replace')->name('replace');
            Route::put('/{committee}/places/{place}', 'changePosition')->name('change-position')->can(Ability::CommitteesManage);
            Route::post('/{committee}/places/{place}/end', 'endPlace')->name('end-place');
            Route::delete('/{committee}/places/{place}', 'removePlace')->name('remove-place');
        });
    });

    Route::controller(TeamController::class)->prefix('teams')->name('teams.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::TeamsView);
        Route::get('/{team}', 'show')->name('show')->can(Ability::TeamsView);
        Route::middleware('can:'.Ability::TeamsManage->value)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{team}', 'update')->name('update');
            Route::post('/{team}/assign', 'assign')->name('assign');
            Route::post('/{team}/leader', 'changeLeader')->name('leader');
            Route::post('/{team}/activate', 'activate')->name('activate');
            Route::post('/{team}/deactivate', 'deactivate')->name('deactivate');
            Route::post('/{team}/reopen', 'reopen')->name('reopen');
            Route::post('/{team}/places/{place}/end', 'endPlace')->name('end-place');
        });
    });

    Route::controller(MeetingController::class)->prefix('meetings')->name('meetings.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::MeetingsView);
        Route::get('/{meeting}', 'show')->name('show')->can(Ability::MeetingsView);
        Route::middleware('can:'.Ability::MeetingsManage->value)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{meeting}', 'update')->name('update');
            Route::put('/{meeting}/attendance', 'attendance')->name('attendance');
            Route::put('/{meeting}/attendance/{attendance}/explanation', 'explain')->name('explain');
        });
    });

    Route::controller(ActivityController::class)->prefix('activities')->name('activities.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::ActivitiesView);
        Route::get('/{activity}', 'show')->name('show')->can(Ability::ActivitiesView);
        Route::get('/{activity}/attachments/{attachment}', 'file')->name('file')->can(Ability::ActivitiesView);
        Route::middleware('can:'.Ability::ActivitiesManage->value)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{activity}', 'update')->name('update');
            Route::delete('/{activity}', 'destroy')->name('destroy');
            Route::post('/{activity}/members', 'add')->name('add');
            Route::put('/{activity}/participation', 'participation')->name('participation');
            Route::delete('/{activity}/members/{place}', 'remove')->name('remove');
            Route::post('/{activity}/attachments', 'attach')->name('attach');
            Route::delete('/{activity}/attachments/{attachment}', 'detach')->name('detach');
        });
    });

    Route::controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/members/{report?}', 'members')->name('members')->can(Ability::ReportsMembers);
        Route::get('/activities/{report?}', 'activities')->name('activities')->can(Ability::ReportsActivities);
        Route::get('/fees/{report?}', 'fees')->name('fees')->can(Ability::ReportsFees);
        Route::get('/finance/{report?}', 'finance')->name('finance')->can(Ability::ReportsFinance);
    });

    Route::controller(TransactionController::class)->prefix('transactions')->name('transactions.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::TransactionsView);
        Route::get('/export', 'export')->name('export')->can(Ability::TransactionsExport);
        Route::get('/{entry}', 'show')->name('show')->can(Ability::TransactionsView);
        Route::get('/{entry}/receipt', 'receipt')->name('receipt')->can(Ability::SEE_RECEIPT, 'entry');
        Route::get('/{entry}/attachments/{attachment}', 'file')->name('file')->can(Ability::TransactionsView);
    });
    Route::post('/transfers', [TransactionController::class, 'transfer'])->name('transfers.store')->can(Ability::TransfersCreate);

    foreach (['income' => IncomeController::class, 'expenses' => ExpenseController::class] as $prefix => $controller) {
        Route::controller($controller)->prefix($prefix)->name("{$prefix}.")->scopeBindings()->group(function () use ($prefix) {
            Route::middleware("can:{$prefix}.create")->group(function () {
                Route::post('/', 'store')->name('store');
                Route::post('/{entry}', 'update')->name('update'); // POST, for the files.
                Route::post('/{entry}/cancel', 'cancel')->name('cancel');
                Route::post('/{entry}/attachments', 'attach')->name('attach');
                Route::delete('/{entry}/attachments/{attachment}', 'detach')->name('detach');
            });
            Route::post('/{entry}/post', 'post')->name('post')->middleware("can:{$prefix}.post");
        });
    }

    Route::controller(ExpenseController::class)->prefix('expenses')->name('expenses.')->group(function () {
        Route::post('/{entry}/submit', 'submit')->name('submit')->can(Ability::ExpensesCreate);
        Route::post('/{entry}/approve', 'approve')->name('approve')->can(Ability::ExpensesApprove);
        Route::post('/{entry}/return', 'return')->name('return')->can(Ability::ExpensesApprove);
    });

    Route::controller(ReversalController::class)->name('reversals.')->group(function () {
        Route::post('/transactions/{entry}/reversal-request', 'store')->name('store')->can(Ability::ReversalsRequest);
        Route::post('/reversal-requests/{reversal}/approve', 'approve')->name('approve')->can(Ability::ReversalsApprove);
        Route::post('/reversal-requests/{reversal}/refuse', 'refuse')->name('refuse')->can(Ability::ReversalsApprove);
    });

    Route::controller(BeneficiaryController::class)->prefix('beneficiaries')->name('beneficiaries.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::BeneficiariesView);
        Route::get('/choices', 'choices')->name('choices')->can(Ability::BeneficiariesView);
        Route::post('/', 'store')->name('store')->can(Ability::BeneficiariesManage);
        Route::get('/{beneficiary}', 'show')->name('show')->can(Ability::BeneficiariesView);
        Route::put('/{beneficiary}', 'update')->name('update')->can(Ability::BeneficiariesManage);
    });

    Route::controller(FinancialAccountController::class)->prefix('accounts')->name('accounts.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::AccountsView);
        Route::post('/', 'store')->name('store')->can(Ability::AccountsManage);
        Route::put('/{account}', 'update')->name('update')->can(Ability::AccountsManage);
        Route::get('/{account}/statement', 'statement')->name('statement')->can(Ability::AccountsView);
        Route::get('/{account}/identifier', 'identifier')->name('identifier')->can(Ability::AccountsIdentifiers);
        Route::post('/{account}/reconciliations', 'reconcile')->name('reconcile')->can(Ability::AccountsReconcile);
    });
    Route::put('/books/lock', [FinancialAccountController::class, 'lock'])->name('books.lock')->can(Ability::BooksLock);

    Route::controller(FeeController::class)->prefix('fees')->name('fees.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::FeesView);
        Route::get('/members/{member}', 'show')->name('member')->can(Ability::FeesView);
        Route::get('/collection', 'collection')->name('collection')->can(Ability::FeesCollect);
        Route::post('/collection', 'collect')->name('collect')->can(Ability::FeesCollect);
        Route::post('/dues', 'createDues')->name('create-dues')->can(Ability::FeesCollect);
        Route::put('/start-months', 'start')->name('start')->can(Ability::FeesExempt);
        Route::post('/members/{member}/exemptions', 'exempt')->name('exempt')->can(Ability::FeesExempt);
        Route::post('/exemptions/{exemption}/end', 'endExemption')->name('end-exemption')->can(Ability::FeesExempt);
        Route::post('/dues/{due}/waive', 'waive')->name('waive')->can(Ability::FeesExempt);
        Route::post('/dues/{due}/restore', 'restore')->name('restore')->can(Ability::FeesExempt);
    });

    Route::controller(MemberImportController::class)->prefix('imports/members')->name('imports.members.')
        ->can(Ability::ImportsMembers)->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/template', 'template')->name('template');
            Route::post('/', 'store')->name('store');
            Route::get('/{batch}', 'show')->name('show');
            Route::put('/{batch}/mapping', 'map')->name('map');
            Route::put('/{batch}/rows/{row}', 'correct')->name('correct');
            Route::post('/{batch}/rows/{row}/skip', 'skip')->name('skip');
            Route::post('/{batch}/accept', 'accept')->name('accept');
            Route::post('/{batch}/undo', 'undo')->name('undo');
            Route::delete('/{batch}', 'discard')->name('discard');
        });

    Route::controller(OrganizationSetupController::class)->prefix('setup')->name('setup.')->can(Ability::SetupOrganization)->group(function () {
        Route::get('/organization', 'show')->name('organization');
        Route::post('/member-types', 'storeType')->name('types.store');
        Route::put('/member-types/{type}', 'updateType')->name('types.update');
        Route::delete('/member-types/{type}', 'destroyType')->name('types.destroy');
        Route::post('/positions', 'storePosition')->name('positions.store');
        Route::put('/positions/{position}', 'updatePosition')->name('positions.update');
        Route::delete('/positions/{position}', 'destroyPosition')->name('positions.destroy');
        Route::post('/activity-types', 'storeActivityType')->name('activity-types.store');
        Route::put('/activity-types/{type}', 'updateActivityType')->name('activity-types.update');
        Route::delete('/activity-types/{type}', 'destroyActivityType')->name('activity-types.destroy');
        Route::put('/teams', 'updateTeams')->name('teams');
    });

    Route::controller(FinanceSetupController::class)->prefix('setup')->name('setup.')->can(Ability::SetupFinance)->group(function () {
        Route::get('/finance', 'show')->name('finance');
        Route::post('/categories', 'storeCategory')->name('categories.store');
        Route::put('/categories/{category}', 'updateCategory')->name('categories.update');
        Route::delete('/categories/{category}', 'destroyCategory')->name('categories.destroy');
        Route::post('/payment-methods', 'storeMethod')->name('methods.store');
        Route::put('/payment-methods/{method}', 'updateMethod')->name('methods.update');
        Route::delete('/payment-methods/{method}', 'destroyMethod')->name('methods.destroy');
        Route::post('/funds', 'storeFund')->name('funds.store');
        Route::put('/funds/{fund}', 'updateFund')->name('funds.update');
        Route::delete('/funds/{fund}', 'destroyFund')->name('funds.destroy');
    });

    Route::controller(FeeSetupController::class)->prefix('setup')->name('setup.')->can(Ability::SetupFinance)->group(function () {
        Route::get('/fees', 'show')->name('fees');
        Route::put('/fees', 'update')->name('fees.update');
        Route::post('/fee-rates', 'storeRate')->name('rates.store');
        Route::put('/fee-rates/{rate}', 'updateRate')->name('rates.update');
        Route::delete('/fee-rates/{rate}', 'destroyRate')->name('rates.destroy');
    });

    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index')->can(Ability::UsersView);
        Route::post('/', 'store')->name('store')->can(Ability::UsersManage);
        Route::put('/{user}', 'update')->name('update')->can(Ability::UsersManage);
        Route::get('/{user}/photo', 'photo')->name('photo')->can(Ability::UsersView);
        Route::post('/{user}/deactivate', 'deactivate')->name('deactivate')->can(Ability::UsersManage);
        Route::post('/{user}/activate', 'activate')->name('activate')->can(Ability::UsersManage);
    });

    Route::controller(RoleController::class)->prefix('roles')->name('roles.')->can(Ability::RolesManage)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{role}', 'update')->name('update');
        Route::delete('/{role}', 'destroy')->name('destroy');
    });

    Route::controller(SettingsController::class)->prefix('settings')->name('settings.')->can(Ability::SettingsManage)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::post('/', 'update')->name('update'); // POST, because browsers cannot PUT files.
        Route::put('/parts', 'parts')->name('parts');
    });

    Route::controller(MaintenanceController::class)->prefix('maintenance')->name('maintenance.')->middleware('can:'.Ability::MAINTAIN)->group(function () {
        Route::put('/', 'start')->name('start');
        Route::delete('/', 'stop')->name('stop');
    });

    Route::get('/audit-log', AuditLogController::class)->name('audit-log')->can(Ability::AuditView);
    Route::get('/sign-ins', [SignInController::class, 'index'])->name('sign-ins.index')->can(Ability::AuditView);
    Route::get('/sign-ins/{signIn}', [SignInController::class, 'show'])->name('sign-ins.show')->can(Ability::AuditView);
});

// Unknown addresses go through the web middleware, so the error page knows the language.
Route::fallback(fn () => abort(404));
