<?php

use App\Payments\Amount;

it('converts decimal amounts to base units exactly', function (string $decimal, string $units) {
    expect(Amount::toBaseUnits($decimal, 6))->toBe($units);
})->with([
    ['25', '25000000'],
    ['25.5', '25500000'],
    ['0.000001', '1'],
    ['1234567.123456', '1234567123456'],
    ['10.500000', '10500000'], // trailing zeros beyond the token's precision are fine
    ['0', '0'],
]);

it('rejects precision the token does not have and malformed input', function (string $decimal) {
    Amount::toBaseUnits($decimal, 6);
})->throws(InvalidArgumentException::class)->with(['0.0000001', '1.5e3', '-2', '1,000', '', '.5']);

it('formats base units for people', function () {
    expect(Amount::format('25500000', 6))->toBe('25.50')
        ->and(Amount::format('1', 6))->toBe('0.000001')
        ->and(Amount::format('0', 6))->toBe('0.00')
        ->and(Amount::format('123456789012345678901234567890', 6))->toBe('123456789012345678901234.56789');
});

it('does exact arithmetic beyond 64-bit integers', function () {
    $huge = '115792089237316195423570985008687907853269984665640564039457584007913129639935'; // 2^256 - 1
    expect(Amount::sub($huge, Amount::sub($huge, '1')))->toBe('1')
        ->and(Amount::compare($huge, '1'))->toBe(1);
});
