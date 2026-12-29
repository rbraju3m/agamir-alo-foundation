<?php

use App\Models\User;

function guideText(): string
{
    return (string) file_get_contents(resource_path('js/pages/Guide/content.ts'));
}

test('everyone who is signed in can read the user guide', function () {
    $this->get('/guide')->assertRedirect('/login');
    $this->actingAs(User::factory()->create());

    foreach (['/guide', '/guide/take-fee', '/guide/not-a-topic'] as $address) {
        $this->get($address)->assertOk()->assertInertia(fn ($page) => $page->component('Guide/Index'));
    }
});

test('the buttons named in the guide exist', function () {
    preg_match_all("/\{([A-Z][^{}'\n]*)\}/", str(guideText())->after('export const topics')->toString(), $found);
    $texts = json_decode((string) file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($found[1])->not->toBeEmpty()->and(array_values(array_diff($found[1], array_keys($texts))))->toBe([]);
});

test('the guide has each of its pictures in both languages, and no others', function (string $language) {
    preg_match_all("/picture: '([a-z-]+)'/", guideText(), $found);
    $files = array_map(fn (string $file): string => basename($file, '.webp'), glob(resource_path("js/pages/Guide/pictures/{$language}/*.webp")) ?: []);

    expect($files)->toEqualCanonicalizing($found[1]);
})->with(['bn', 'en']);

test('every help button leads to a topic that exists', function () {
    preg_match_all("/^        id: '([a-z-]+)'/m", guideText(), $topics);
    $help = str((string) file_get_contents(resource_path('js/lib/help.ts')))->between('export const guide', '};')->toString();
    preg_match_all("/: '([a-z-]+)'/", $help, $used);

    expect($used[1])->not->toBeEmpty()->and(array_values(array_diff($used[1], $topics[1])))->toBe([]);
});

test('every sentence of the help has a Bangla recording with the same words', function () {
    $texts = json_decode((string) file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
    $recordings = json_decode((string) file_get_contents(resource_path('js/lib/voice/recordings.json')), true, flags: JSON_THROW_ON_ERROR);
    preg_match_all("/\bt\('((?:[^'\\\\]|\\\\.)+)'\)/", str((string) file_get_contents(resource_path('js/lib/help.ts')))->after('export const help')->toString(), $found);
    $files = array_map(fn (string $file): string => basename($file, '.mp3'), glob(resource_path('js/lib/voice/*.mp3')) ?: []);

    expect($found[1])->not->toBeEmpty()
        ->and(array_keys($recordings))->toEqualCanonicalizing(array_values(array_unique(array_map(fn (string $key): string => $texts[stripslashes($key)], $found[1]))))
        ->and($files)->toEqualCanonicalizing(array_values($recordings));
});
