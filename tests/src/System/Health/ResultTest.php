<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Igniter\System\Health\Result;

it('sets short summary and action url fluently', function(): void {
    $result = Result::warning('Initial')
        ->shortSummary('Updated summary')
        ->actionMessage('Do something')
        ->actionUrl('https://example.com/fix', 'Fix it');

    expect($result->shortSummary)->toBe('Updated summary')
        ->and($result->actionUrl)->toBe('https://example.com/fix')
        ->and($result->actionUrlLabel)->toBe('Fix it')
        ->and($result->alerts())->toBe([[
            'status' => Result::STATUS_WARNING,
            'summary' => 'Updated summary',
            'actionMessage' => 'Do something',
            'actionUrl' => 'https://example.com/fix',
            'actionUrlLabel' => 'Fix it',
        ]]);
});

it('returns alerts from issues', function(): void {
    $result = Result::fail('Failed')->issues([
        ['status' => Result::STATUS_FAILED, 'summary' => 'Issue', 'action' => 'Act', 'actionUrl' => 'url', 'actionUrlLabel' => 'Label'],
        ['status' => Result::STATUS_WARNING],
    ]);

    expect($result->alerts())->toBe([
        ['status' => Result::STATUS_FAILED, 'summary' => 'Issue', 'actionMessage' => 'Act', 'actionUrl' => 'url', 'actionUrlLabel' => 'Label'],
        ['status' => Result::STATUS_WARNING, 'summary' => '', 'actionMessage' => '', 'actionUrl' => null, 'actionUrlLabel' => null],
    ]);
});

it('returns no alerts for ok result', function(): void {
    expect(Result::ok('Fine')->alerts())->toBe([])
        ->and(Result::ok()->isIssue())->toBeFalse()
        ->and(Result::fail()->isIssue())->toBeTrue();
});

it('formats meta values with status', function(): void {
    expect(Result::metaValue('value'))->toBe('value')
        ->and(Result::metaValue('value', Result::STATUS_OK))->toBe('value')
        ->and(Result::metaValue('value', Result::STATUS_FAILED))->toBe(['value' => 'value', 'status' => Result::STATUS_FAILED]);
});
