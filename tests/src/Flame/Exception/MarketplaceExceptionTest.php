<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Exception;

use Igniter\Flame\Exception\MarketplaceException;
use Igniter\Flame\Exception\SystemException;
use RuntimeException;

it('stores the marketplace error code', function() {
    $previous = new RuntimeException('previous');
    $exception = new MarketplaceException('Marketplace error', 'invalid_key', 401, $previous);

    expect($exception)->toBeInstanceOf(SystemException::class)
        ->and($exception->getMessage())->toBe('Marketplace error')
        ->and($exception->errorCode)->toBe('invalid_key')
        ->and($exception->getCode())->toBe(401)
        ->and($exception->getPrevious())->toBe($previous)
        ->and((new MarketplaceException('No code'))->errorCode)->toBeNull();
});
