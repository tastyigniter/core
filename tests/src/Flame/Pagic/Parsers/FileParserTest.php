<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Pagic\Parsers;

use Igniter\Flame\Pagic\Cache\FileSystem;
use Igniter\Flame\Pagic\Model;
use Igniter\Flame\Pagic\Parsers\FileParser;
use Igniter\Flame\Support\Facades\File;
use Igniter\Main\Helpers\MainHelper;
use Igniter\Main\Template\Code\PageCode;
use Igniter\Main\Template\Layout;
use Igniter\Main\Template\Page;
use Illuminate\Support\Facades\Cache;

it('loads template object correctly', function() {
    $layout = Layout::load('tests-theme', 'default');
    $page = Page::load('tests-theme', 'nested-page');

    $fileParser = FileParser::on($page);
    $pageCode = $fileParser->source($page, $layout, controller());

    expect($pageCode)->toEqual($fileParser->source($page, $layout, controller()));
});

it('handles valid cache and returns object', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'path/to/file.blade.php';
    $className = 'Pagic'.bin2hex(random_bytes(16)).'Class';
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->mTime = 1000;

    Cache::shouldReceive('get')->with('php-file-data', false)->andReturn(base64_encode(serialize([
        $filePath => ['className' => $className, 'mTime' => 1000],
    ])));
    File::partialMock()->shouldReceive('exists')->andReturnFalse();
    $fileCache = mock(FileSystem::class)->makePartial();
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('isFile')->with($filePath)->andReturn(true);
    File::shouldReceive('get')->andReturn('<?php class '.$className.(' extends \\'.PageCode::class.' {}'));
    File::shouldReceive('delete')->andReturn(true);
    File::shouldReceive('put')->andReturn(true);
    File::shouldReceive('move')->andReturn(true);

    $parser = FileParser::on($model);
    expect(fn() => $parser->source($model, $model, controller()))->toThrow('Class "'.$className.'" not found');
});

it('returns template object when source is valid', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'path/to/file.blade.php';
    $templateCode = '<?php use '.MainHelper::class.'; function test() {}';
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->shouldReceive('getCodeClassParent')->andReturn(PageCode::class);
    $model->mTime = 1000;
    $model->code = $templateCode;

    $fileCache = mock(FileSystem::class);
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    $fileCache->shouldReceive('getCached')->andReturnNull();
    $fileCache->shouldReceive('load')->andReturn(true);
    $fileCache->shouldReceive('storeCached')->andReturn(true);
    $fileCache->shouldReceive('write')->andReturn(true)->byDefault();
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('lastModified')->andReturn(100);
    File::shouldReceive('isFile')->with($filePath)->andReturn(true);

    expect(FileParser::on($model)->source($model, $model, controller()))->toBeInstanceOf(PageCode::class);
});

it('names compiled classes after the template source', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'path/to/hashed-name.blade.php';
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->shouldReceive('getCodeClassParent')->andReturn(PageCode::class);
    $model->mTime = 1000;
    $model->code = '<?php function test() {}';

    $classNames = [];
    $fileCache = mock(FileSystem::class);
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    $fileCache->shouldReceive('getCached')->andReturnNull();
    $fileCache->shouldReceive('load')->andReturn(true);
    $fileCache->shouldReceive('storeCached')->andReturnUsing(function($path, array $result) use (&$classNames): bool {
        $classNames[] = $result['className'];

        return true;
    });
    $fileCache->shouldReceive('write')->andReturn(true)->byDefault();
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('lastModified')->andReturn(100);
    File::shouldReceive('isFile')->with($filePath)->andReturn(true);

    FileParser::on($model)->source($model, $model, controller());
    FileParser::on($model)->source($model, $model, controller());
    $model->code = '<?php function test() { return 1; }';
    FileParser::on($model)->source($model, $model, controller());

    expect($classNames)->toHaveCount(3)
        ->and($classNames[0])->toMatch('/^Pagic[0-9a-f]{32}Class$/')
        ->and($classNames[1])->toBe($classNames[0])
        ->and($classNames[2])->not->toBe($classNames[0]);
});

it('loads the new class when another worker recompiles a template this worker already loaded', function() {
    $cachePath = sys_get_temp_dir().'/pagic-reload-'.uniqid();
    $templatePath = 'themes/reload/_pages/reload-'.uniqid().'.blade.php';
    $fileCache = mock(FileSystem::class, [$cachePath])->makePartial();
    app()->instance(FileSystem::class, $fileCache);

    $model = mock(Model::class)->makePartial();
    $model->shouldReceive('getFilePath')->andReturn($templatePath);
    $model->shouldReceive('getCodeClassParent')->andReturn(PageCode::class);
    $model->code = '<?php function version() { return 0; }';

    // What another worker compiles: the file at the template's key, and the shared cache entry.
    $compileElsewhere = function(int $version, int $mTime) use ($fileCache, $templatePath): string {
        $className = 'Pagic'.md5($templatePath.$version.uniqid()).'Class';
        $fileCache->write($fileCache->getCacheKey($templatePath), '<?php class '.$className
            .' extends \\Igniter\\Main\\Template\\Code\\PageCode { public function version() { return '.$version.'; } }');
        $fileCache->storeCached($fileCache->getCacheKey($templatePath), ['className' => $className, 'mTime' => $mTime]);

        return $className;
    };

    try {
        $model->mTime = 1000;
        $compileElsewhere(1, 1000);
        expect(FileParser::on($model)->source($model, $model, controller())->version())->toBe(1);

        $model->mTime = 2000;
        $className = $compileElsewhere(2, 2000);
        $fileCache->shouldNotReceive('write');

        expect(FileParser::on($model)->source($model, $model, controller()))->toBeInstanceOf($className)
            ->and(File::get($fileCache->getCacheKey($templatePath)))->toContain($className);
    } finally {
        File::deleteDirectory($cachePath);
    }
});

it('handles corrupt cache and returns object', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'path/to/file.blade.php';
    $className = 'Pagic'.bin2hex(random_bytes(16)).'Class';
    $fileContents = '<?php class '.$className.(' extends \\'.PageCode::class.' {}');
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->shouldReceive('getCodeClassParent')->andReturn('ParentClass');
    $model->mTime = 1000;

    $fileCache = mock(FileSystem::class);
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    $fileCache->shouldReceive('getCached')->andReturn(['className' => 'NonExistentClass', 'mTime' => 1000]);
    $fileCache->shouldReceive('load')->andReturn(true);
    $fileCache->shouldReceive('storeCached')->andReturn(true);
    $fileCache->shouldReceive('write')->andReturn(true);
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('isFile')->with($filePath)->andReturn(true);
    File::shouldReceive('get')->andReturn($fileContents);
    eval('?>'.$fileContents);

    $result = FileParser::on($model)->source($model, $model, controller());
    expect($result)->toBeInstanceOf($className);
});

it('returns null when extracting class name from file', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'path/to/file.blade.php';
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->shouldReceive('getCodeClassParent')->andReturn('ParentClass');
    $model->mTime = 1000;

    $fileCache = mock(FileSystem::class);
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    $fileCache->shouldReceive('getCached')->andReturn(['className' => 'PagicInvalidClassNameClass', 'mTime' => 1000]);
    $fileCache->shouldReceive('load')->andReturn(true);
    $fileCache->shouldReceive('storeCached')->andReturn(true);
    $fileCache->shouldReceive('write')->andReturn(true);
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('isFile')->with($filePath)->andReturn(true);
    File::shouldReceive('get')->andReturn('<?php class PagicInvalidClassNameClass extends \\'.PageCode::class.' {}');
    File::shouldReceive('delete')->andReturn(true);

    expect(fn() => FileParser::on($model)->source($model, $model, controller()))->toThrow('Class "PagicInvalidClassNameClass" not found');
});

it('extracts compiled class names in the current and older formats', function(string $className) {
    File::shouldReceive('get')->with('compiled.php')->andReturn(
        '<?php '.PHP_EOL.'/* path/to/file.blade.php */'.PHP_EOL.'class '.$className.(' extends \\'.PageCode::class.' {}'),
    );

    $method = new \ReflectionMethod(FileParser::class, 'extractClassFromFile');

    expect($method->invoke(FileParser::on(mock(Model::class)->makePartial()), 'compiled.php'))->toBe($className);
})->with([
    'random hex' => ['Pagic'.str_repeat('a1', 16).'Class'],
    'uniqid and md5' => ['Pagic5f8d0d55b8c3a1234567_'.md5('x').'Class'],
]);

it('returns null when compiled file has no class name', function() {
    File::shouldReceive('get')->with('compiled.php')->andReturn('<?php // nothing here');

    $method = new \ReflectionMethod(FileParser::class, 'extractClassFromFile');

    expect($method->invoke(FileParser::on(mock(Model::class)->makePartial()), 'compiled.php'))->toBeNull();
});

it('throws exception when can not write compiled file', function() {
    $model = mock(Model::class)->makePartial();
    $filePath = 'file.blade.php';
    $templateCode = '<?php use '.MainHelper::class.'; function test() {}';
    $model->shouldReceive('getFilePath')->andReturn($filePath);
    $model->shouldReceive('getCodeClassParent')->andReturn(PageCode::class);
    $model->mTime = 1000;
    $model->code = $templateCode;

    $fileCache = mock(FileSystem::class)->makePartial();
    $fileCache->shouldReceive('getCacheKey')->andReturn($filePath);
    $fileCache->shouldReceive('getCached')->andReturnNull();
    $fileCache->shouldReceive('load')->andReturn(true);
    $fileCache->shouldReceive('storeCached')->andReturn(true);
    app()->instance(FileSystem::class, $fileCache);

    File::shouldReceive('lastModified')->andReturn(100);
    File::shouldReceive('isFile')->with($filePath)->andReturn(true);
    File::shouldReceive('isDirectory')->andReturn(false, true);
    File::shouldReceive('makeDirectory')->andReturnFalse();
    File::shouldReceive('chmod')->andReturn(true);

    expect(fn() => FileParser::on($model)->source($model, $model, controller()))
        ->toThrow(fn(\RuntimeException $e) => str_contains($e->getMessage(), 'Unable to create cache directory'));

    File::shouldReceive('put')->withArgs(function($tmpFile, $content): true {
        @unlink($tmpFile);

        return true;
    })->andReturn(false, true);
    expect(fn() => FileParser::on($model)->source($model, $model, controller()))
        ->toThrow(fn(\RuntimeException $e) => str_contains($e->getMessage(), 'Failed to write cache file '));

    File::shouldReceive('move')->withArgs(function($tmpFile, $content): true {
        @unlink($tmpFile);

        return true;
    })->andReturn(false, true);
    expect(fn() => FileParser::on($model)->source($model, $model, controller()))
        ->toThrow(fn(\RuntimeException $e) => str_contains($e->getMessage(), 'Failed to write cache file '));

    File::shouldReceive('chmod')->andReturnTrue();
    expect(FileParser::on($model)->source($model, $model, controller()))->toBeInstanceOf(PageCode::class);
});

it('clears a rewritten cache file from opcache', function() {
    $GLOBALS['invalidatedCacheFiles'] = [];
    $path = storage_path('igniter/cache/'.uniqid('opcache').'.php');
    $fileCache = new FileSystem(dirname($path));

    try {
        // Written twice at once: the file time is the same, so opcache has to be told to clear it
        $fileCache->write($path, "<?php return 'one';");
        $fileCache->write($path, "<?php return 'two';");

        expect($GLOBALS['invalidatedCacheFiles'])->toBe([[$path, true], [$path, true]])
            ->and(include $path)->toBe('two');
    } finally {
        @unlink($path);
        unset($GLOBALS['invalidatedCacheFiles']);
    }
});

it('saves the cache file when opcache refuses to clear it', function() {
    $GLOBALS['opcacheRestricted'] = true;
    $path = storage_path('igniter/cache/'.uniqid('opcache').'.php');

    try {
        (new FileSystem(dirname($path)))->write($path, "<?php return 'one';");

        expect(include $path)->toBe('one');
    } finally {
        @unlink($path);
        unset($GLOBALS['opcacheRestricted']);
    }
});

namespace Igniter\Flame\Pagic\Cache;

function opcache_invalidate(string $path, bool $force = false): bool
{
    if (isset($GLOBALS['opcacheRestricted'])) {
        trigger_error('Zend OPcache API is restricted by "restrict_api" configuration directive', E_USER_WARNING);
    }

    if (isset($GLOBALS['invalidatedCacheFiles'])) {
        $GLOBALS['invalidatedCacheFiles'][] = [$path, $force];
    }

    return \opcache_invalidate($path, $force);
}
