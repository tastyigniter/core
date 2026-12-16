<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Database\Attach;

use Igniter\Flame\Database\Attach\Manipulator;
use Igniter\Flame\Database\Attach\Media;
use Igniter\Flame\Database\Attach\MediaAdder;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Support\Facades\File as IgniterFile;
use Igniter\Tests\Flame\Database\Fixtures\TestModelForMedia;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use LogicException;

it('guesses file extension correctly', function() {
    $media1 = new Media;
    $media2 = new Media;
    $media1->file_name = 'file.jpg';
    $media1->setCustomProperty('extension', 'jpg');
    $media1->setCustomProperty('forget', 'jpg');
    $media1->forgetCustomProperty('forget');

    expect($media1->getMimeType())->toBe('image/jpeg')
        ->and($media2->getMimeType())->toBeNull()
        ->and($media1->getCustomProperties())->toHaveKey('extension')->not()->toHaveKey('forget')
        ->and($media1->attachment())->toBeInstanceOf(MorphTo::class);
});

it('adds file from request', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();
    $uploadedFile = UploadedFile::fake()->image('file.jpg');
    $media->addFromRequest($uploadedFile);

    $storageMock->assertExists($media->getStorageDirectory().'/'.$media->getPartitionDirectory().'/'.$media->name);
});

it('adds file from disk', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();
    $media->addFromFile(__DIR__.'/../Fixtures/test.png');

    $storageMock->assertExists($media->getStorageDirectory().'/'.$media->getPartitionDirectory().'/'.$media->name);
    expect($media->path)->toBe($media->getPublicPath().$media->getPartitionDirectory().$media->name)
        ->and($media->getFullDiskPath())->toBeString()
        ->and($media->sizeToString())->toBe($media->human_readable_size)
        ->and($media->getFilename())->toBe('test.png')
        ->and($media->type)->toBe('image/png')
        ->and($media->extension)->toBe('png')
        ->and($media->width)->toBe(400)
        ->and($media->height)->toBe(300)
        ->and($media->getThumb('contain'))->not()->toBeNull()
        ->and($media->getLastModified())->toBeGreaterThan(0)
        ->and($media->getUniqueName())->toBe($media->name);
});

it('generates random unique names that keep the file extension', function() {
    $first = new Media;
    $first->file_name = 'Photo.JPG';
    $second = new Media;
    $second->file_name = 'Photo.JPG';

    expect($first->getUniqueName())->toMatch('/^[0-9a-f]{32}\\.jpg$/')
        ->and($second->getUniqueName())->not->toBe($first->getUniqueName());
});

it('uses the default blank thumb when no default is provided', function() {
    $storageMock = Storage::fake('public');
    $media = new Media;

    $result = $media->getDefaultThumbPath('/path/to/thumb.png');

    $storageMock->assertExists('/path/to/thumb.png');
    expect($result)->toEndWith('/path/to/thumb.png');
});

it('adds file from disk and creates related model', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $media = $model->newMediaInstance();

    app(MediaAdder::class)->useDisk('media');
    $media->addFromFile(__DIR__.'/../Fixtures/test.png');
    $model->save();

    $storageMock->assertExists($media->getStorageDirectory().'/'.$media->getPartitionDirectory().'/'.$media->name);
    expect($media->deleteFile())->toBeNull();

    File::deleteDirectory($media->getTempPath().'/path');
});

it('adds non image file from disk', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();
    $media->addFromFile(__DIR__.'/../Fixtures/test.pdf');

    $expectedFile = $media->getStorageDirectory().$media->getPartitionDirectory().$media->name;
    $expectedThumb = $media->getPublicPath().$media->getPartitionDirectory().$media->name;
    $storageMock->assertExists($expectedFile);
    expect($media->getThumb())->toBe($expectedThumb)
        ->and($media->deleteFile())->toBeNull();
});

it('adds file from raw data', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();

    $tempEntries = File::glob($media->getTempPath().'*');

    $media->addFromRaw(Manipulator::decodedBlankImage(), 'path/file.png');

    $storageMock->assertExists($media->getStorageDirectory().'/'.$media->getPartitionDirectory().'/'.$media->name);
    expect($media->file_name)->toBe('file.png')
        ->and(File::glob($media->getTempPath().'*'))->toBe($tempEntries)
        ->and($media->deleteFile())->toBeNull();
});

it('rejects raw data filenames that escape the temp directory', function(string $filename, string $escapedPath) {
    Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();
    $tempEntries = File::glob($media->getTempPath().'*');
    $target = $media->getTempPath().$escapedPath;

    expect(fn() => $media->addFromRaw("\xFF\xD8\xFF\xD9", $filename))
        ->toThrow(ApplicationException::class)
        ->and(File::exists($target))->toBeFalse()
        ->and(File::glob($media->getTempPath().'*'))->toBe($tempEntries)
        ->and($model->media()->count())->toBe(0);
})->with([
    'unix traversal' => ['../../../media-traversal-test.jpg', '../../../media-traversal-test.jpg'],
    'windows traversal' => ['..\\..\\media-traversal-test.jpg', '../../media-traversal-test.jpg'],
    'traversal with disallowed extension' => ['../media-traversal-test.php', '../media-traversal-test.php'],
    'null byte' => ["media-traversal-test.php\0.jpg", 'media-traversal-test.php'],
]);

it('removes the temp file when raw data fails validation', function(string $filename, string $contents) {
    Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();
    $tempEntries = File::glob($media->getTempPath().'*');

    expect(fn() => $media->addFromRaw($contents, $filename))
        ->toThrow(ApplicationException::class)
        ->and(File::glob($media->getTempPath().'*'))->toBe($tempEntries)
        ->and($model->media()->count())->toBe(0);
})->with([
    'php extension' => ['upload.php', "\xFF\xD8\xFF\xD9"],
    'image with short open tag' => ['upload.jpg', "\xFF\xD8\xFF".'<? echo shell_exec($_GET[0]); ?>'],
    'image with invalid signature' => ['upload.png', 'not an image'],
]);

it('it does not delete empty directory after deleting file', function() {
    $storageMock = Storage::fake('public');
    Relation::morphMap(['test_countries' => TestModelForMedia::class]);
    $model = new TestModelForMedia;
    $model->save();

    $media = $model->newMediaInstance();

    $media->addFromFile(__DIR__.'/../Fixtures/test.png');

    $storageMock->assertExists($media->getStorageDirectory().$media->getPartitionDirectory().$media->name);

    $storageMock->put($media->getStorageDirectory().$media->getPartitionDirectory().'/test.txt', 'test');

    expect($media->addFromFile(__DIR__.'/../Fixtures/test.png')->deleteFile())->toBeNull();

    $storageMock->delete($media->getStorageDirectory().$media->getPartitionDirectory().'/test.txt');
    $storageMock->put(dirname($media->getStorageDirectory().$media->getPartitionDirectory()).'/test.txt', 'test');

    expect($media->addFromFile(__DIR__.'/../Fixtures/test.png')->deleteFile())->toBeNull();

    $storageMock->delete(dirname($media->getStorageDirectory().$media->getPartitionDirectory()).'/test.txt');
    $storageMock->put(dirname($media->getStorageDirectory().$media->getPartitionDirectory(), 2).'/test.txt', 'test');

    expect($media->addFromFile(__DIR__.'/../Fixtures/test.png')->deleteFile())->toBeNull();

    $storageMock->delete(dirname($media->getStorageDirectory().$media->getPartitionDirectory(), 2).'/test.txt');
    expect($media->addFromFile(__DIR__.'/../Fixtures/test.png')->deleteFile())->toBeNull();
    $storageMock->assertMissing($media->getStorageDirectory().'/'.$media->getPartitionDirectory().'/'.$media->name);
});

it('throws exception when disk name is not configured', function() {
    config(['igniter-system.assets.attachment.disk' => 'invalid']);
    $media = new Media;
    $media->disk = 'public';
    expect($media->getDiskDriverName())->toBe(config('filesystems.disks.public.driver'));

    $media->disk = null;
    expect(fn() => $media->getDiskName())->toThrow(LogicException::class, 'Disk invalid is not configured.');
});

it('creates the temp path directory when missing', function() {
    $path = temp_path().'/attachments/';
    IgniterFile::partialMock();
    IgniterFile::shouldReceive('isDirectory')->with($path)->once()->andReturnFalse();
    IgniterFile::shouldReceive('makeDirectory')->with($path, 0777, true, true)->once()->andReturnTrue();

    expect((new Media)->getTempPath())->toBe($path);
});
