<?php

declare(strict_types=1);

namespace Igniter\Flame\Currency\Console;

use Igniter\Flame\Currency\Facades\Currency;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Cleanup currency cache')]
#[Signature('currency:cleanup')]
class Cleanup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        // Clear cache
        Currency::clearCache();
        $this->comment('Currency cache cleaned.');

        // Force the system to rebuild cache
        Currency::getCurrencies();
        $this->comment('Currency cache rebuilt.');
    }
}
