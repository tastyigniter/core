<?php

declare(strict_types=1);

namespace Igniter\Flame\Currency\Console;

use Igniter\Flame\Currency\Facades\Currency;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Update exchange rates from an online source')]
#[Signature('currency:update')]
class Update extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        Currency::updateRates(true);
    }
}
