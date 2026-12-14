<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Models;

use Igniter\Flame\Exception\SystemException;
use Igniter\Flame\Support\Facades\File;
use Igniter\System\Classes\MailManager;
use Igniter\System\Models\MailPartial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

it('stores the partial parameters as a list', function() {
    // An earlier test in the same process may have booted the model against another
    // event dispatcher, so register its beforeSave hook again on the current one.
    MailPartial::flushEventListeners();
    MailPartial::clearBootedModels();

    $partial = MailPartial::create([
        'code' => 'test-partial-params',
        'name' => 'Test partial params',
        'is_custom' => true,
        'params' => [
            '1' => ['name' => 'first', 'label' => 'First'],
            '2' => ['name' => 'second', 'label' => 'Second'],
        ],
    ]);

    $stored = json_decode((string)DB::table('mail_partials')->where('partial_id', $partial->getKey())->value('params'), true);

    expect(array_is_list($stored))->toBeTrue()
        ->and(array_column($stored, 'name'))->toBe(['first', 'second']);
});

it('returns partial when found by code', function() {
    $mailManager = mock(MailManager::class);
    app()->instance(MailManager::class, $mailManager);
    $mailManager->shouldReceive('listRegisteredPartials')->andReturn(['_mail.test_partial' => 'test_path']);

    File::shouldReceive('get')->once()->andReturn("name = Test Partial\n===\ntext_content\n===\nhtml_content\n");
    View::shouldReceive('make->getPath')->andReturn('test_path');

    MailPartial::flushEventListeners();
    MailPartial::create(['code' => '_mail.test_partial']);
    $result = MailPartial::findOrMakePartial('_mail.test_partial');

    expect($result->code)->toBe('_mail.test_partial');
});

it('creates partial when not found by code', function() {
    $mailManager = mock(MailManager::class);
    app()->instance(MailManager::class, $mailManager);
    $mailManager->shouldReceive('listRegisteredPartials')->andReturn(['test_code' => 'test_path']);

    File::shouldReceive('get')->once()->andReturn("name = Test Partial\n===\ntext_content\n===\nhtml_content\n");
    View::shouldReceive('make->getPath')->andReturn('test_path');

    $result = MailPartial::findOrMakePartial('test_code');

    expect($result->code)->toBe('test_code')
        ->and($result->name)->toBe('Test Partial');
});

it('throws exception when filling from invalid code', function() {
    $mailManager = mock(MailManager::class);
    app()->instance(MailManager::class, $mailManager);
    $mailManager->shouldReceive('listRegisteredPartials')->andReturn([]);

    $partial = new MailPartial(['code' => 'test_code']);

    expect(fn() => $partial->fillFromCode())->toThrow(SystemException::class);
});

it('returns null when code is null', function() {
    $partial = new MailPartial;

    expect($partial->fillFromCode())->toBeNull();
});

it('fills partial from valid code', function() {
    $mailManager = mock(MailManager::class);
    app()->instance(MailManager::class, $mailManager);
    $mailManager->shouldReceive('listRegisteredPartials')->andReturn(['test_code' => 'test_path']);

    File::shouldReceive('get')->once()->andReturn("name = Test Partial\n===\ntext_content\n===\nhtml_content\n");
    View::shouldReceive('make->getPath')->andReturn('test_path');

    $partial = new MailPartial(['code' => 'test_code']);
    $partial->fillFromCode();

    expect($partial->name)->toBe('Test Partial')
        ->and($partial->html)->toBe('html_content')
        ->and($partial->text)->toBe('text_content');
});

it('creates partials if not exist', function() {
    MailPartial::create(['code' => 'valid_code']);
    $mailManager = mock(MailManager::class);
    app()->instance(MailManager::class, $mailManager);
    $mailManager->shouldReceive('listRegisteredPartials')->andReturn([
        'valid_code' => 'valid_path',
        'test_code' => 'test_path',
    ]);

    File::shouldReceive('get')->once()->andReturn("name = Test Partial\n===\ntext_content\n===\nhtml_content\n");
    View::shouldReceive('make->getPath')->andReturn('test_path');

    MailPartial::createPartials();

    $partial = MailPartial::where('code', 'test_code')->first();

    expect($partial)->not->toBeNull()
        ->and($partial->name)->toBe('Test Partial');
});

it('configures mail partial correctly', function() {
    $partial = new MailPartial;

    expect($partial->getTable())->toBe('mail_partials')
        ->and($partial->getKeyName())->toBe('partial_id')
        ->and($partial->getGuarded())->toEqual([])
        ->and($partial->timestamps)->toBeTrue()
        ->and($partial->getCasts())->toEqual([
            'partial_id' => 'int',
            'is_custom' => 'boolean',
            'blocks' => 'array',
            'params' => 'array',
        ]);
});

it('compiles builder blocks into the partial with declared parameters', function() {
    $partial = new MailPartial(['code' => 'builder_test']);

    $partial->compileBuilderContent();
    expect($partial->usesBuilder())->toBeFalse()
        ->and($partial->getRegisteredView())->toBeNull();

    $partial->params = [
        ['name' => 'promo', 'label' => 'Promo', 'sample' => 'X'],
        ['name' => 'slot'],
        ['name' => 'bad name'],
        'invalid',
        ['name' => 'promo', 'label' => 'Duplicate'],
        ['name' => 'plain'],
    ];
    $partial->blocks = [['id' => 'b1', 'code' => 'parameter', 'settings' => ['name' => 'promo']]];
    $partial->compileBuilderContent();

    expect($partial->getParamDefinitions())->toBe([
        ['name' => 'promo', 'label' => 'Duplicate', 'sample' => ''],
        ['name' => 'plain', 'label' => 'plain', 'sample' => ''],
    ])
        ->and($partial->html)->toBe('<div class="mail-block">{{ $promo }}</div>')
        ->and($partial->text)->toBe('{{ $promo }}')
        ->and((new MailPartial(['code' => 'button']))->getRegisteredView())->toBe('igniter.system::_mail.partials.button');
});
