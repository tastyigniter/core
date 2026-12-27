<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Providers;

use Igniter\System\Classes\ExtensionManager;
use Igniter\System\Providers\ValidationServiceProvider;

it('registers the currency validation rule', function() {
    $validator = resolve('validator')->make(['price' => '11.50'], ['price' => 'currency']);

    expect($validator->passes())->toBeTrue();
});

it('shows the currency message in the language of the visitor', function() {
    $rules = ['price' => 'currency', 'items.*.price' => 'currency'];
    $data = ['price' => 'abc', 'items' => [['price' => 'abc']]];
    $names = ['price' => 'cost', 'items.*.price' => 'price :position'];
    $message = fn(): array => resolve('validator')->make($data, $rules, [], $names)->errors()->all();

    app('translator')->addLines(['validation.numeric' => 'The :attribute must be a number.'], 'en');
    app('translator')->addLines(['validation.numeric' => 'Le champ :attribute doit etre un nombre.'], 'fr');
    app()->setLocale('en');
    expect($message())->toBe(['The cost must be a number.', 'The price 1 must be a number.']);

    // The validator is loaded by now, as it is when a visitor's language is set.
    app()->setLocale('fr');
    expect($message())->toBe(['Le champ cost doit etre un nombre.', 'Le champ price 1 doit etre un nombre.']);
});

it('keeps custom messages for the currency rule', function() {
    $validator = resolve('validator')->make(['price' => 'abc'], ['price' => 'currency'], ['price.currency' => 'Check the :attribute']);

    expect($validator->errors()->all())->toBe(['Check the price']);
});

it('registers custom validation rules from extensions', function() {
    $extensionManager = mock(ExtensionManager::class);
    app()->instance(ExtensionManager::class, $extensionManager);
    $extensionManager->shouldReceive('getRegistrationMethodValues')
        ->with('registerValidationRules')
        ->andReturn([
            ['custom_rule' => fn($attribute, $value, $parameters): bool => $value === 'custom'],
        ]);

    (new ValidationServiceProvider(app()))->register();

    app()->forgetInstance('validator');
    $validator = resolve('validator')->make(['field' => 'custom'], ['field' => 'custom_rule']);
    expect($validator->passes())->toBeTrue();
});
