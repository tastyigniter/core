<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Igniter\System\Health\Checks\CacheUsageCheck;
use Igniter\System\Health\Result;
use Igniter\System\Helpers\CacheUsage;
use Illuminate\Support\Facades\File;

beforeEach(function(): void {
    $this->originalStoragePath = storage_path();
    $this->tempStoragePath = sys_get_temp_dir().'/health-cache-usage-'.uniqid();
    File::ensureDirectoryExists($this->tempStoragePath.'/framework/cache');
    app()->useStoragePath($this->tempStoragePath);
});

afterEach(function(): void {
    app()->useStoragePath($this->originalStoragePath);
    File::deleteDirectory($this->tempStoragePath);
});

it('returns check details', function(): void {
    $check = new CacheUsageCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.cache_usage'))
        ->and($check->icon())->toBe('fa fa-database')
        ->and($check->sortOrder())->toBe(110);
});

it('returns ok when cache usage is low', function(): void {
    file_put_contents($this->tempStoragePath.'/framework/cache/item', 'cached');

    $result = (new CacheUsageCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->meta['totalCacheSize'])->toBeLessThan(CacheUsage::WARN_BYTES);
});

it('warns when cache usage is high', function(): void {
    $handle = fopen($this->tempStoragePath.'/framework/cache/large', 'w');
    ftruncate($handle, CacheUsage::WARN_BYTES + 1);
    fclose($handle);

    $result = (new CacheUsageCheck)->run();

    expect($result->status)->toBe(Result::STATUS_WARNING)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.cache_usage_high', [
            'size' => $result->meta['formattedTotalCacheSize'],
        ]))
        ->and($result->actionMessage)->toBe(lang('igniter::system.system.checks.cache_usage_action'))
        ->and($result->meta['totalCacheSize'])->toBeGreaterThanOrEqual(CacheUsage::WARN_BYTES);
});
