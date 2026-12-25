<?php

use App\Providers\AppServiceProvider;
use App\Support\Appearance;

test('the first page is drawn in the chosen colours, and an unknown choice is ignored', function (string $cookie, string $scheme, array $chosen) {
    $response = $this->withUnencryptedCookie('appearance', $cookie)->get('/login')->assertOk();
    $response->assertSee("data-mantine-color-scheme=\"{$scheme}\"", false)->assertSee("data-mode=\"{$chosen['mode']}\"", false)
        ->assertInertia(fn ($page) => $page->where('appearance', $chosen));
})->with([
    ['violet.dim', 'dark', ['color' => 'violet', 'mode' => 'dim']],
    ['orange.warm', 'light', ['color' => 'orange', 'mode' => 'warm']],
    ['"><script>.dark', 'dark', ['color' => 'green', 'mode' => 'dark']],
    ['', 'light', ['color' => 'green', 'mode' => 'light']],
]);

test('the lists of colours are the same in PHP and in the interface', function () {
    $typescript = (string) file_get_contents(resource_path('js/lib/appearance.ts'));
    $list = function (string $name) use ($typescript): array {
        preg_match("/{$name} = \[([^\]]+)\]/", $typescript, $found);

        return collect(explode(',', $found[1]))->map(fn (string $word): string => trim($word, " '\n"))->filter()->sort()->values()->all();
    };
    $php = new ReflectionClass(Appearance::class);

    expect($list('COLORS'))->toBe(collect($php->getConstant('COLORS'))->sort()->values()->all())
        ->and($list('MODES'))->toBe(collect($php->getConstant('MODES'))->sort()->values()->all());
});

test('the application can be installed in both languages', function () {
    $bangla = $this->get('/manifest.webmanifest?lang=bn')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
    expect($bangla->json())->name->toBe('আগামীর আলো ফাউন্ডেশন')->display->toBe('standalone')->start_url->toBe('/dashboard')
        ->and($this->get('/manifest.webmanifest?lang=en')->json('name'))->toBe('Agamir Alo Foundation')
        ->and($this->get('/manifest.webmanifest?lang=xx')->json('lang'))->toBe(config('app.locale'));

    foreach ($bangla->json('icons') as $icon) {
        [$width, $height] = getimagesize(public_path($icon['src']));
        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }

    $this->get('/login')->assertSee('/manifest.webmanifest?lang=', false)->assertSee('/icons/apple-touch-icon.png', false);
});

test('a phone keeps no page with data', function () {
    $worker = (string) file_get_contents(public_path('sw.js'));
    // Only built files are put in the cache by themselves. The rest is the fixed list.
    expect(substr_count($worker, 'cache.put('))->toBe(1)->and($worker)->toContain("startsWith('/build/assets/')")
        ->and(file_get_contents(public_path('offline.html')))->toContain('ইন্টারনেট সংযোগ নেই', 'No internet connection');
});

test('the address for phones is the https address, or the one that was set for a computer at home', function () {
    config(['foundation.phone_url' => null]);
    $this->actingAs(superAdmin())->get('/account/phone-code')->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('phone_url', null));

    config(['foundation.phone_url' => 'http://192.168.0.5:8090']);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('phone_url', 'http://192.168.0.5:8090'));
    expect($this->get('/account/phone-code')->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->content())->toContain('<svg');

    $this->get('https://localhost/dashboard')->assertInertia(fn ($page) => $page->where('phone_url', 'https://localhost'));
});

test('a site with an https address never links to http, even when a proxy asks over http', function (string $address, string $link) {
    config(['app.url' => $address]);
    (new AppServiceProvider(app()))->boot();

    expect(asset('build/app.js'))->toStartWith($link)->and(url('/login'))->toStartWith($link);
})->with([['https://erp.example.org', 'https://'], ['http://erp.example.org', 'http://']]);

test('the folder of compiled pages is known before it exists, so a first deployment can cache them', function () {
    $file = config_path('view.php');
    app()->useStoragePath(sys_get_temp_dir().'/not-made-yet-'.uniqid());

    expect((require $file)['compiled'])->toBe(storage_path('framework/views'));
});
