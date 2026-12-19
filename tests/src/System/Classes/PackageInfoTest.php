<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Classes;

use Igniter\System\Classes\PackageInfo;

it('creates PackageInfo instance from array', function() {
    $data = [
        'code' => 'test-code',
        'package' => 'test-package',
        'type' => 'test-type',
        'name' => 'test-name',
        'version' => '1.0.0',
        'author' => 'test-author',
    ];

    $packageInfo = PackageInfo::fromArray($data);

    expect($packageInfo->code)->toBe('test-code')
        ->and($packageInfo->package)->toBe('test-package')
        ->and($packageInfo->type)->toBe('test-type')
        ->and($packageInfo->name)->toBe('test-name')
        ->and($packageInfo->version)->toBe('1.0.0')
        ->and($packageInfo->author)->toBe('test-author')
        ->and($packageInfo->description)->toBe('')
        ->and($packageInfo->icon)->toBe([])
        ->and($packageInfo->installedVersion)->toBe('')
        ->and($packageInfo->publishedAt)->toBe('')
        ->and($packageInfo->tags)->toBe([])
        ->and($packageInfo->hash)->toBe('')
        ->and($packageInfo->updatedAt)->toBe('')
        ->and($packageInfo->homepage)->toBe('')
        ->and($packageInfo->changeLogUnavailable)->toBeFalse()
        ->and($packageInfo->isCore())->toBeFalse();
});

it('returns default value if icon key does not exist and no default provided', function() {
    $packageInfo = new PackageInfo('test-code', 'test-package', 'test-type', 'test-name', '1.0.0', icon: ['icon-key' => 'icon-value']);

    expect($packageInfo->icon('non-existent-key', ''))->toBe('');
});

it('returns empty string if no changelog tag exists and no description provided', function() {
    $packageInfo = new PackageInfo('test-code', 'test-package', 'test-type', 'test-name', '1.0.0', tags: ['data' => []]);

    expect($packageInfo->changeLog())->toBe('');
});

it('returns release notes for every tag with a description, newest first', function() {
    $packageInfo = new PackageInfo('test-code', 'test-package', 'test-type', 'test-name', '1.0.0', tags: [
        'data' => [
            ['tag' => 'v1.2.0', 'description' => 'tag **description**'],
            ['tag' => 'v1.1.0', 'description' => ''],
            ['tag' => 'v1.0.1', 'description' => '- Fixed a bug'],
        ],
    ]);

    expect((string)$packageInfo->changeLog())->toBe(
        '<div class="release-note mb-3"><h4 class="release-note-version fw-bold border-bottom pb-2">v1.2.0</h6><p>tag <strong>description</strong></p>'."\n".'</div>'
        .'<div class="release-note mb-3"><h4 class="release-note-version fw-bold border-bottom pb-2">v1.0.1</h6><ul>'."\n".'<li>Fixed a bug</li>'."\n".'</ul>'."\n".'</div>',
    );
});

it('strips raw html and unsafe links from release notes', function() {
    $packageInfo = new PackageInfo('test-code', 'test-package', 'test-type', 'test-name', '1.0.0', tags: [
        'data' => [
            ['tag' => '<b>v1.2.0</b>', 'description' => "<script>alert(1)</script>\n\n[click](javascript:alert(1))"],
        ],
    ]);

    $changeLog = (string)$packageInfo->changeLog();

    expect($changeLog)->not->toContain('<script>')
        ->and($changeLog)->not->toContain('javascript:')
        ->and($changeLog)->toContain('&lt;b&gt;v1.2.0&lt;/b&gt;');
});

it('round trips changeLogUnavailable through array', function() {
    $packageInfo = PackageInfo::fromArray([
        'code' => 'test-code',
        'package' => 'test-package',
        'type' => 'test-type',
        'name' => 'test-name',
        'version' => '1.0.0',
        'changeLogUnavailable' => true,
    ]);

    expect($packageInfo->changeLogUnavailable)->toBeTrue()
        ->and(PackageInfo::fromArray($packageInfo->toArray())->changeLogUnavailable)->toBeTrue();
});

it('returns formatted published date with custom format', function() {
    $packageInfo = new PackageInfo('test-code', 'test-package', 'test-type', 'test-name', '1.0.0', publishedAt: '2023-01-01');

    expect($packageInfo->publishedAt())->toBe('01 Jan 2023');
});

it('converts to array and back without losing data', function() {
    $packageInfo = new PackageInfo(
        'test-code', 'test/package', 'extension', 'Test Name', '2.0.0',
        author: 'Author',
        description: 'Description',
        icon: ['class' => 'fa fa-puzzle-piece'],
        installedVersion: '1.0.0',
        publishedAt: '2023-01-01',
        tags: ['data' => [['name' => 'v2.0.0']]],
        hash: 'hash',
        updatedAt: '2023-01-02',
        homepage: 'https://example.com',
    );

    $array = $packageInfo->toArray();

    expect($array)->toMatchArray([
        'code' => 'test-code',
        'package' => 'test/package',
        'installedVersion' => '1.0.0',
        'publishedAt' => '2023-01-01',
    ])->and(PackageInfo::fromArray($array))->toEqual($packageInfo);
});
