<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Health\Checks;

use Igniter\System\Health\Checks\DirectoryPermissionsCheck;
use Igniter\System\Health\Result;
use Illuminate\Support\Facades\File;

beforeEach(function(): void {
    $this->originalBasePath = base_path();
    $this->tempBasePath = sys_get_temp_dir().'/health-directory-permissions-'.uniqid();
    foreach ([
        'storage/app',
        'storage/framework/cache/data',
        'storage/logs',
        'bootstrap/cache',
        'public/storage',
        'public/vendor',
    ] as $path) {
        File::ensureDirectoryExists($this->tempBasePath.'/'.$path);
    }
});

afterEach(function(): void {
    app()->setBasePath($this->originalBasePath);
    File::deleteDirectory($this->tempBasePath);
});

it('returns check details', function(): void {
    $check = new DirectoryPermissionsCheck;

    expect($check->label())->toBe(lang('igniter::system.system.checks.directory_permissions'))
        ->and($check->icon())->toBe('fa fa-folder-open')
        ->and($check->sortOrder())->toBe(40);
});

it('returns ok when all directories pass', function(): void {
    app()->setBasePath($this->tempBasePath);

    $result = (new DirectoryPermissionsCheck)->run();

    expect($result->status)->toBe(Result::STATUS_OK)
        ->and($result->shortSummary)->toBe(lang('igniter::system.system.checks.directory_permissions_ok'))
        ->and($result->meta['public/vendor'])->toBe(lang('igniter::system.system.checks.ok'));
});

it('fails when a directory is missing', function(): void {
    File::deleteDirectory($this->tempBasePath.'/public/vendor');
    app()->setBasePath($this->tempBasePath);

    $result = (new DirectoryPermissionsCheck)->run();

    expect($result->status)->toBe(Result::STATUS_FAILED)
        ->and($result->actionMessage)->toBe(lang('igniter::system.system.checks.directory_permissions_action'))
        ->and($result->meta['public/vendor']['status'])->toBe(Result::STATUS_FAILED);
});
