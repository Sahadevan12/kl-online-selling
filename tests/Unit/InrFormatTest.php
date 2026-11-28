<?php

test('inr() uses Indian digit grouping', function (mixed $amount, string $expected) {
    expect(inr($amount))->toBe($expected);
})->with([
    [0, '₹0.00'],
    [50, '₹50.00'],
    [400, '₹400.00'],
    [1000, '₹1,000.00'],
    [123456, '₹1,23,456.00'],
    ['12345678.5', '₹1,23,45,678.50'],
    [-2500, '-₹2,500.00'],
]);

test('inr() can omit the symbol', function () {
    expect(inr(1500, false))->toBe('1,500.00');
});
