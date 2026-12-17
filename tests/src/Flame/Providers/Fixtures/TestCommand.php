<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Providers\Fixtures;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;

#[Description('Test command.')]
class TestCommand extends Command
{
    /**
     * The console command name.
     * @var string
     */
    protected $name = 'igniter:test';

    /**
     * Execute the console command.
     * @return void
     */
    public function handle() {}
}
