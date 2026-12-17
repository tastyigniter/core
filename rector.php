<?php

declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Function_\AddFunctionVoidReturnTypeWhereNoReturnRector;
use RectorLaravel\Rector\Class_\AddExtendsAnnotationToModelFactoriesRector;
use RectorLaravel\Rector\Class_\EmptyGuardedPropertyToUnguardedAttributeRector;
use RectorLaravel\Rector\Class_\ModelCastsPropertyToCastsMethodRector;
use RectorLaravel\Rector\Class_\NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector;
use RectorLaravel\Rector\Class_\PropertyDeferToDeferrableProviderToRector;
use RectorLaravel\Rector\Class_\TablePropertyToTableAttributeRector;
use RectorLaravel\Rector\Class_\WithoutTimestampsPropertyToWithoutTimestampsAttributeRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;

return RectorConfig::configure()
    ->withCache(
        cacheClass: FileCacheStorage::class,
        cacheDirectory: '/tmp/rector'
    )
    ->withImportNames(removeUnusedImports: true)
    ->withPaths([__DIR__.'/src', __DIR__.'/tests/src'])
    ->withSkip([
        PropertyDeferToDeferrableProviderToRector::class,
        AddExtendsAnnotationToModelFactoriesRector::class,
        ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,
        MigrateToSimplifiedAttributeRector::class,
        AddArrowFunctionReturnTypeRector::class,
        AddClosureVoidReturnTypeWhereNoReturnRector::class,
        AddFunctionVoidReturnTypeWhereNoReturnRector::class,
        RemoveUselessParamTagRector::class => [
            __DIR__.'/src/Flame/Database/Concerns/HasRelationships.php',
        ],
        FunctionFirstClassCallableRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        IssetOnPropertyObjectToPropertyExistsRector::class,
        // Flame's base model keeps its defaults as properties: on a parent class the
        // attributes would override what every subclass sets (eg. $timestamps = true).
        EmptyGuardedPropertyToUnguardedAttributeRector::class => [
            __DIR__.'/src/Flame/Database/Model.php',
            __DIR__.'/src/Flame/Database/Pivot.php',
            __DIR__.'/tests/src/Flame/Database/ModelTest.php',
        ],
        ModelCastsPropertyToCastsMethodRector::class => [
            __DIR__.'/src/Flame/Database/Model.php',
            __DIR__.'/src/Flame/Database/Pivot.php',
        ],
        NewEloquentBuilderMethodToUseEloquentBuilderAttributeRector::class => [
            __DIR__.'/src/Flame/Database/Model.php',
            __DIR__.'/src/Flame/Database/Pivot.php',
        ],
        TablePropertyToTableAttributeRector::class => [
            __DIR__.'/tests/src/Flame/Database/ModelTest.php',
        ],
        WithoutTimestampsPropertyToWithoutTimestampsAttributeRector::class => [
            __DIR__.'/src/Flame/Database/Model.php',
            __DIR__.'/src/Flame/Database/Pivot.php',
            __DIR__.'/tests/src/Flame/Database/ModelTest.php',
        ],
    ])
    ->withPhpSets(php83: true)
    ->withComposerBased(laravel: true, pest: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
    );
