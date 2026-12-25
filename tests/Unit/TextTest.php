<?php

use App\Support\Digits;

test('mobile numbers are cleaned', function (?string $typed, ?string $saved) {
    expect(Digits::mobile($typed))->toBe($saved);
})->with([
    ['01712345678', '01712345678'], ['+8801712345678', '01712345678'], ['8801712-345678', '01712345678'],
    ['০১৭১২ ৩৪৫৬৭৮', '01712345678'], ['', null], [null, null], ['88', '88'],
]);

test('every text in the PHP code has Bangla', function () {
    $bangla = json_decode((string) file_get_contents(__DIR__.'/../../lang/bn.json'), true, flags: JSON_THROW_ON_ERROR);
    $files = [__DIR__.'/../../bootstrap/app.php'];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../app', FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = $file->getPathname();
    }

    preg_match_all("/\b__\('((?:[^'\\\\]|\\\\.)+)'/", implode("\n", array_map(file_get_contents(...), $files)), $found);
    expect($found[1])->not->toBeEmpty()->and(array_values(array_diff(array_map(stripslashes(...), $found[1]), array_keys($bangla))))->toBe([]);
});
