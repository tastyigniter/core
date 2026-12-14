<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Rules;

use Igniter\System\Models\Currency;
use Igniter\System\Rules\Currency as CurrencyRule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

beforeEach(function() {
    Currency::clearDefaultModels();
});

function currencyFormattedNumbersValidator(array $data): Validator
{
    return validator($data, [
        'price' => ['required', 'currency', 'min:0'],
        'special.amount' => ['nullable', 'currency'],
        'name' => ['required', 'string'],
    ]);
}

it('accepts numeric input formatted with the default currency separators', function() {
    Currency::factory()->create([
        'decimal_sign' => ',',
        'thousand_sign' => '.',
    ])->makeDefault();
    Currency::clearDefaultModels();

    $validator = currencyFormattedNumbersValidator([
        'price' => '11,50',
        'special' => ['amount' => '1.234,56'],
        'name' => 'a, b',
    ]);

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated()['price'])->toBe('11.50')
        ->and($validator->validated()['special']['amount'])->toBe('1234.56')
        ->and($validator->validated()['name'])->toBe('a, b');
});

it('leaves machine-format numeric input untouched under a comma-decimal currency', function() {
    Currency::factory()->create([
        'decimal_sign' => ',',
        'thousand_sign' => '.',
    ])->makeDefault();
    Currency::clearDefaultModels();

    $validator = currencyFormattedNumbersValidator([
        'price' => '11.50',
        'name' => 'a',
    ]);

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated()['price'])->toBe('11.50');
});

it('keeps rejecting comma decimals when the default currency uses a dot decimal sign', function() {
    Currency::factory()->create([
        'decimal_sign' => '.',
        'thousand_sign' => ',',
    ])->makeDefault();
    Currency::clearDefaultModels();

    $validator = currencyFormattedNumbersValidator([
        'price' => '11,50',
        'name' => 'a',
    ]);

    expect($validator->fails())->toBeTrue()
        ->and(fn() => $validator->validate())->toThrow(ValidationException::class);
});

it('accepts integer and float values', function() {
    $validator = validator(
        ['price' => 11, 'amount' => 11.5],
        ['price' => ['currency'], 'amount' => ['currency']],
    );

    expect($validator->passes())->toBeTrue();
});

it('rejects non-numeric strings', function() {
    $validator = validator(
        ['price' => 'free'],
        ['price' => ['currency']],
    );

    expect($validator->fails())->toBeTrue();
});

it('fails validation with the numeric message for invalid values', function() {
    $message = null;

    (new CurrencyRule)->validate('price', 'free', function(string $fail) use (&$message): void {
        $message = $fail;
    });

    expect($message)->toBe('validation.numeric');
});

it('rejects values that are neither strings nor numbers', function() {
    expect((new CurrencyRule)->passes('price', null))->toBeFalse()
        ->and((new CurrencyRule)->passes('price', ['11']))->toBeFalse();
});

it('ignores the thousand sign when it matches the decimal sign', function() {
    Currency::factory()->create([
        'decimal_sign' => ',',
        'thousand_sign' => ',',
    ])->makeDefault();
    Currency::clearDefaultModels();

    expect((new CurrencyRule)->passes('price', '1234,56'))->toBeTrue()
        ->and((new CurrencyRule)->passes('price', '1,234,56'))->toBeFalse();
});

it('rejects strings not matching the default currency format', function() {
    Currency::factory()->create([
        'decimal_sign' => ',',
        'thousand_sign' => '.',
    ])->makeDefault();
    Currency::clearDefaultModels();

    expect((new CurrencyRule)->passes('price', 'free'))->toBeFalse();
});
