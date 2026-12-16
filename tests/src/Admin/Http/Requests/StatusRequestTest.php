<?php

declare(strict_types=1);

namespace Igniter\Tests\Admin\Http\Requests;

use Igniter\Admin\Http\Requests\StatusRequest;

it('returns correct attribute labels', function() {
    $request = new StatusRequest;

    $attributes = $request->attributes();

    expect($attributes)->toBe([
        'status_name' => lang('igniter::admin.label_name'),
        'status_for' => lang('igniter::admin.statuses.label_for'),
        'status_color' => lang('igniter::admin.statuses.label_color'),
        'status_comment' => lang('igniter::admin.statuses.label_comment'),
        'notify_customer' => lang('igniter::admin.statuses.label_notify'),
    ]);
});

it('returns correct validation rules', function() {
    $request = new StatusRequest;

    $rules = $request->rules();

    expect($rules)->toBe([
        'status_name' => ['required', 'string', 'between:2,32'],
        'status_for' => ['required', 'in:order,reservation'],
        'status_color' => ['string', 'max:7'],
        'status_comment' => ['nullable', 'string', 'max:1028'],
        'notify_customer' => ['required', 'boolean'],
    ]);
});

it('accepts an empty status comment', function() {
    $validator = validator([
        'status_name' => 'Ready',
        'status_for' => 'order',
        'status_color' => '#000000',
        'status_comment' => null,
        'notify_customer' => 0,
    ], (new StatusRequest)->rules());

    expect($validator->passes())->toBeTrue();
});
