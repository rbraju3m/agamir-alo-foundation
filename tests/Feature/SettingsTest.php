<?php

use App\Models\AuditLog;
use App\Services\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** @param  array<string, mixed>  $changes */
function organization(array $changes = []): array
{
    return ['name_bn' => 'আগামীর আলো ফাউন্ডেশন', 'name_en' => 'Agamir Alo Foundation', ...$changes];
}

test('only what changed is logged', function () {
    $this->actingAs(superAdmin())->post('/settings', organization(['email' => 'info@example.com']))->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('module', 'settings')->sole();
    expect($log->old_values)->toBe(['email' => null])->and($log->new_values)->toBe(['email' => 'info@example.com']);

    $this->post('/settings', organization(['email' => 'info@example.com']));
    expect(AuditLog::query()->where('module', 'settings')->count())->toBe(1);
});

test('every page shows the new name at once', function () {
    $this->actingAs(superAdmin())->get('/dashboard')->assertInertia(fn ($page) => $page->where('organization.name_en', 'Agamir Alo Foundation'));
    $this->post('/settings', organization(['name_en' => 'New Name']));
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('organization.name_en', 'New Name'));
});

test('a logo is saved privately, shown to guests and removed', function () {
    Storage::fake('local');
    $this->get('/logo')->assertNotFound();

    $this->actingAs(superAdmin())->post('/settings', organization(['logo' => UploadedFile::fake()->image('logo.png', 200, 200)]))->assertSessionHasNoErrors();
    Storage::assertExists(app(Settings::class)->get(Settings::ORGANIZATION)['logo_path']);

    $this->app['auth']->forgetGuards();
    $this->get('/logo')->assertOk()->assertHeader('Content-Type', 'image/png');

    $this->actingAs(superAdmin())->post('/settings', organization(['remove_logo' => true]));
    $this->get('/logo')->assertNotFound();
});

test('a logo must be a picture that cannot carry scripts', function (UploadedFile $file) {
    Storage::fake('local');
    $this->actingAs(superAdmin())->post('/settings', organization(['logo' => $file]))->assertSessionHasErrors('logo');
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'php named png' => fn () => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;'),
    'too big' => fn () => UploadedFile::fake()->image('logo.png')->size(3000),
]);
