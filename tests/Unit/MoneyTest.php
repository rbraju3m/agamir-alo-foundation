<?php

use App\Support\Money;

test('typed amounts are cleaned and checked', function (?string $typed, ?string $cleaned, bool $allowed) {
    expect(Money::clean($typed))->toBe($cleaned)->and(preg_match(Money::ABOVE_ZERO, (string) $cleaned) === 1)->toBe($allowed);
})->with([
    ['১,৫০০', '1500', true], ['৳ 2,000.50', '2000.50', true], ['0.01', '0.01', true], ['99999999999.99', '99999999999.99', true],
    ['0', '0', false], ['0.00', '0.00', false], ['-5', '-5', false], ['1.005', '1.005', false], ['1e3', '1e3', false], ['100000000000', '100000000000', false], ['', null, false], [null, null, false],
]);

test('amounts become paisa and back without losing anything', function (string $amount, int $paisa) {
    expect(Money::toPaisa($amount))->toBe($paisa)->and(Money::toPaisa(Money::fromPaisa($paisa)))->toBe($paisa);
})->with([['0.10', 10], ['0.29', 29], ['1.1', 110], ['-0.05', -5], ['-1500.00', -150000], ['99999999999.99', 9999999999999], ['500', 50000], ['0', 0]]);

test('amounts are written in words', function (string $amount, string $bangla, string $english) {
    expect(Money::inWords($amount, 'bn'))->toBe($bangla)->and(Money::inWords($amount, 'en'))->toBe($english);
})->with([
    ['500.00', 'পাঁচশত টাকা মাত্র', 'Five hundred taka only'],
    ['1525.50', 'এক হাজার পাঁচশত পঁচিশ টাকা পঞ্চাশ পয়সা মাত্র', 'One thousand five hundred twenty-five taka and fifty paisa only'],
    ['12345678.00', 'এক কোটি তেইশ লাখ পঁয়তাল্লিশ হাজার ছয়শত আটাত্তর টাকা মাত্র', 'One crore twenty-three lakh forty-five thousand six hundred seventy-eight taka only'],
    ['0.05', 'শূন্য টাকা পাঁচ পয়সা মাত্র', 'Zero taka and five paisa only'],
]);
