<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Igniter\System\Health\Check;
use Igniter\System\Health\Result;

function makeTestCheck(array $issues = []): Check
{
    return new class($issues) extends Check
    {
        public function __construct(protected array $testIssues = []) {}

        public function run(): Result
        {
            return $this->resultFromIssues($this->testIssues, ['key' => 'value'], 'All good');
        }

        public function label(): string
        {
            return 'Test check';
        }
    };
}

it('returns default icon and sort order', function(): void {
    $check = makeTestCheck();

    expect($check->icon())->toBe('fa fa-circle-info')
        ->and($check->sortOrder())->toBe(999)
        ->and($check->label())->toBe('Test check');
});

it('returns ok result when there are no issues', function(): void {
    $result = makeTestCheck()->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->shortSummary)->toBe('All good')
        ->and($result->meta)->toBe(['key' => 'value'])
        ->and($result->issues)->toBe([]);
});

it('returns failed result from the worst issue', function(): void {
    $issues = [
        ['status' => Result::STATUS_WARNING, 'summary' => 'Warning issue', 'action' => ''],
        ['status' => Result::STATUS_FAILED, 'summary' => 'Failed issue', 'action' => ''],
        ['status' => 'other', 'summary' => 'Other issue', 'action' => ''],
    ];

    $result = makeTestCheck($issues)->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->shortSummary)->toBe('Failed issue')
        ->and($result->meta)->toBe(['key' => 'value'])
        ->and($result->issues)->toBe($issues);
});

it('returns warning result when worst issue is a warning', function(): void {
    $issues = [
        ['status' => 'other', 'summary' => 'Other issue', 'action' => ''],
        ['status' => Result::STATUS_WARNING, 'summary' => 'Warning issue', 'action' => ''],
    ];

    $result = makeTestCheck($issues)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe('Warning issue');
});
