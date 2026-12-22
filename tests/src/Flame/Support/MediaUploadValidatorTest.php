<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Support;

use Igniter\Flame\Database\Attach\Manipulator;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Support\MediaUploadValidator;
use ReflectionMethod;

beforeEach(function() {
    $this->validator = resolve(MediaUploadValidator::class);
});

it('rejects dotfile uploads', function() {
    expect(fn() => $this->validator->validateFilename('.htaccess'))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_dotfile_not_allowed'));
});

it('rejects denylisted filenames', function() {
    expect(fn() => $this->validator->validateFilename('web.config'))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('rejects htaccess content', function() {
    $payload = "SetHandler application/x-httpd-php\nAddType application/x-httpd-php .jpg";

    expect(fn() => $this->validator->validateAndSanitize('rules.txt', $payload))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('rejects polyglot jpeg with embedded php', function() {
    $payload = "\xFF\xD8\xFF".'<?php system($_GET["cmd"]); ?>';

    expect(fn() => $this->validator->validateAndSanitize('test.jpg', $payload))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('strips script tags from malicious svg uploads', function() {
    $payload = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10"/></svg>';

    $sanitized = $this->validator->validateAndSanitize('logo.svg', $payload);

    expect($sanitized)->not->toContain('<script')
        ->and($sanitized)->toContain('<rect');
});

it('accepts legitimate jpeg uploads', function() {
    $payload = "\xFF\xD8\xFF\xD9";

    expect($this->validator->validateAndSanitize('photo.jpg', $payload))->toBe($payload);
});

it('accepts legitimate png uploads', function() {
    $payload = "\x89PNG\r\n\x1a\n".str_repeat("\0", 8);

    expect($this->validator->validateAndSanitize('photo.png', $payload))->toBe($payload);
});

it('rejects polyglot jpeg with an embedded short open tag', function() {
    $payload = "\xFF\xD8\xFF".'<? system($_GET["cmd"]); ?>'."\xFF\xD9";

    expect(fn() => $this->validator->validateAndSanitize('test.jpg', $payload))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('accepts jpeg with xmp metadata packet', function() {
    $payload = "\xFF\xD8\xFF\xE1".'<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?><x:xmpmeta xmlns:x="adobe:ns:meta/"/><?xpacket end="w"?>'."\xFF\xD9";

    expect($this->validator->validateAndSanitize('photo.jpg', $payload))->toBe($payload);
});

it('accepts png with short random binary sequences resembling an open tag', function() {
    $payload = "\x89PNG\r\n\x1a\n"."\x00<?B}3+\x8F\x01<?\xC3\x00";

    expect($this->validator->validateAndSanitize('photo.png', $payload))->toBe($payload);
});

it('accepts fixture images', function() {
    $png = file_get_contents(__DIR__.'/../Database/Fixtures/test.png');

    expect($this->validator->validateAndSanitize('test.png', $png))->toBe($png)
        ->and($this->validator->validateAndSanitize('blank.png', Manipulator::decodedBlankImage()))
        ->toBe(Manipulator::decodedBlankImage());
});

it('reduces filenames to a safe basename', function() {
    expect($this->validator->sanitizeBasename('photo.jpg'))->toBe('photo.jpg')
        ->and($this->validator->sanitizeBasename('path/to/photo.jpg'))->toBe('photo.jpg')
        ->and($this->validator->sanitizeBasename('path\\to\\photo.jpg'))->toBe('photo.jpg');
});

it('rejects unsafe filenames when reducing to a basename', function(string $filename) {
    expect(fn() => $this->validator->sanitizeBasename($filename))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_path'));
})->with([
    'parent traversal' => ['../../public/x.php'],
    'windows traversal' => ['..\\..\\x.jpg'],
    'null byte' => ["photo.php\0.jpg"],
    'empty' => [''],
    'dot dot' => ['..'],
    'dot' => ['.'],
    'trailing slash' => ['/'],
]);

it('rejects filenames containing null bytes or parent traversal', function(string $filename) {
    expect(fn() => $this->validator->validateFilename($filename))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_path'));
})->with([
    'null byte' => ["photo.php\0.jpg"],
    'parent traversal' => ['../photo.jpg'],
]);

it('rejects filenames containing markup characters', function(string $filename) {
    expect(fn() => $this->validator->validateFilename($filename))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_file_name'));
})->with([
    'tag' => ['photo<img src=x onerror=alert(1)>.png'],
    'double quote' => ['photo" onerror="alert(1).png'],
]);

it('accepts everyday filenames', function(string $filename) {
    $this->validator->validateFilename($filename);
})->with([
    'accents and brackets' => ['Café (1).jpg'],
    'apostrophe' => ["Joe's burger.jpg"],
    'ampersand' => ['Fish & chips.png'],
])->throwsNoExceptions();

it('rejects svg that sanitizes to nothing', function() {
    expect(fn() => $this->validator->validateAndSanitize('logo.svg', 'not an svg document'))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('rejects non-image content with unsafe payloads', function(string $payload) {
    expect(fn() => $this->validator->validateAndSanitize('notes.txt', $payload))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
})->with([
    'explicit php tag' => ['hello <?php echo 1; ?>'],
    'short open tag' => ['hello <? echo 1; ?>'],
    'embedded script' => ['hello <script>alert(1)</script>'],
]);

it('accepts safe non-image content', function() {
    expect($this->validator->validateAndSanitize('notes.txt', '<?xml version="1.0"?><notes/>'))
        ->toBe('<?xml version="1.0"?><notes/>');
});

it('rejects image content with apache directives', function() {
    $payload = "\xFF\xD8\xFF".'SetHandler application/x-httpd-php';

    expect(fn() => $this->validator->validateAndSanitize('photo.jpg', $payload))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_unsafe_file_content'));
});

it('validates webp image signatures', function() {
    $payload = 'RIFF'."\x00\x00\x00\x00".'WEBPVP8 ';

    expect($this->validator->validateAndSanitize('photo.webp', $payload))->toBe($payload)
        ->and(fn() => $this->validator->validateAndSanitize('photo.webp', 'RIFF'."\x00\x00\x00\x00".'AVI '))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_image_content'))
        ->and(fn() => $this->validator->validateAndSanitize('photo.webp', 'not a webp'))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_image_content'));
});

it('rejects images whose content does not match the extension signature', function() {
    expect(fn() => $this->validator->validateAndSanitize('photo.gif', 'not a gif'))
        ->toThrow(ApplicationException::class, lang('igniter::main.media_manager.alert_invalid_image_content'));
});

it('skips signature checks for image extensions without known magic bytes', function() {
    config(['igniter-system.assets.media.imageExtensions' => ['avif']]);

    expect($this->validator->validateAndSanitize('photo.avif', 'avif-bytes', ['avif']))->toBe('avif-bytes');
});

it('skips signature checks for svg image content', function() {
    $method = new ReflectionMethod(MediaUploadValidator::class, 'assertValidImageContent');

    expect($method->invoke($this->validator, '<svg/>', 'svg'))->toBeNull();
});
