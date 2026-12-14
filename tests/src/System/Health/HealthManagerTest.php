<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health;

use Igniter\System\Health\Check;
use Igniter\System\Health\HealthManager;
use Igniter\System\Health\Result;
use Illuminate\Support\Facades\Event;

function makeSortedCheck(string $label, int $sortOrder): Check
{
    return new class($label, $sortOrder) extends Check
    {
        public function __construct(protected string $testLabel, protected int $testSortOrder) {}

        public function run(): Result
        {
            return Result::ok($this->testLabel);
        }

        public function label(): string
        {
            return $this->testLabel;
        }

        public function sortOrder(): int
        {
            return $this->testSortOrder;
        }
    };
}

it('loads checks only once and sorts results', function(): void {
    $manager = new class extends HealthManager
    {
        protected static array $callbacks = [];
    };

    $callbackCount = 0;
    $manager::registerCallback(function(HealthManager $healthManager) use (&$callbackCount): void {
        $callbackCount++;
        $healthManager->registerChecks([makeSortedCheck('Second', 20)]);
    });

    $eventCount = 0;
    Event::listen('system.health.registerChecks', function(HealthManager $healthManager) use ($manager, &$eventCount): void {
        if ($healthManager === $manager) {
            $eventCount++;
            $healthManager->registerChecks([makeSortedCheck('First', 10)]);
        }
    });

    $results = $manager->run();
    $manager->run();

    expect($callbackCount)->toBe(1)
        ->and($eventCount)->toBe(1)
        ->and($results)->toHaveCount(2)
        ->and($results[0]['check']->label())->toBe('First')
        ->and($results[1]['result']->shortSummary)->toBe('Second');
});
