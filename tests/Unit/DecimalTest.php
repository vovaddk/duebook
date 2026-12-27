<?php

use App\Support\Money\Decimal;
use App\Support\Money\MoneyFormatter;

it('reads what people type', function (string $input, int $scale, int $expected) {
    expect(Decimal::parse($input, $scale))->toBe($expected);
})->with([
    ['1234.56', 2, 123456], ['1 234,56', 2, 123456], ["1\u{00A0}234,5", 2, 123450], ['0.01', 2, 1], ['7', 2, 700],
    ['1.5', 3, 1500], ['0,125', 3, 125], ['8.29', 2, 829], ['1.005', 3, 1005],
]);

it('refuses anything it would have to guess', function (string $input) {
    Decimal::parse($input, 2);
})->with(['', '-1', '1.234', '1,234.50', 'abc', '1.', '.5', '1e3', '٣'])->throws(InvalidArgumentException::class);

it('reads amounts from bank statements', function (string $input, int $expected) {
    expect(Decimal::parseStatementAmount($input))->toBe($expected);
})->with([
    ['1,234.56', 123456], ['1.234,56', 123456], ['-1 234,56', -123456], ['+500', 50000], ["\u{2212}10.5", -1050],
    ['1,234,567.00', 123456700], ['1234567,89', 123456789], ['1,234', 123400], ["1'234.50", 123450],
]);

it('refuses malformed statement amounts', function (string $input) {
    Decimal::parseStatementAmount($input);
})->with(['', '-', '12,34,56', '1.234,567.00', '12a'])->throws(InvalidArgumentException::class);

it('formats money for documents', function () {
    expect(MoneyFormatter::amount(123456789, 'en'))->toBe('1,234,567.89')
        ->and(MoneyFormatter::amount(123456789, 'uk'))->toBe("1\u{00A0}234\u{00A0}567,89")
        ->and(MoneyFormatter::amount(-5, 'en'))->toBe("\u{2212}0.05")
        ->and(MoneyFormatter::quantity(1500, 'uk'))->toBe('1,5')
        ->and(MoneyFormatter::quantity(20000, 'en'))->toBe('20')
        ->and(MoneyFormatter::percent(750, 'en'))->toBe('7.5%');
});
