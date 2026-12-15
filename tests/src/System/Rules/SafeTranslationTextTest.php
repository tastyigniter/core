<?php

declare(strict_types=1);

namespace Igniter\Tests\System\Rules;

use Igniter\System\Http\Requests\LanguageRequest;
use Igniter\System\Rules\SafeTranslationText;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

it('accepts plain text and allowlisted inline html', function(?string $value) {
    expect((new SafeTranslationText)->passes($value))->toBeTrue();
})->with([
    'null' => [null],
    'empty' => [''],
    'plain text' => ['Save & Close'],
    'greater than in text' => ['Configure it from Settings > Statuses'],
    'arrow in text' => ['%s (%s => %s)'],
    'entities' => ['&copy; %s &nbsp;&times;'],
    'bold' => ['<b>Bold</b> and <strong>strong</strong>'],
    'uppercase tag' => ['<B>Bold</B>'],
    'emphasis' => ['<i>i</i> <em>em</em> <u>u</u> <code>code</code> <small>small</small>'],
    'line breaks' => ['Line<br>break<br/>again<br />'],
    'span' => ['<span>Text</span>'],
    'span with class' => ['<span class="text-success">Success</span>'],
    'icon' => ['<i class="fa fa-cloud-download"></i>&nbsp;&nbsp;Import translations'],
    'https link' => ['Learn <a href="https://tastyigniter.com/docs" target="_blank" rel="noopener noreferrer">more</a>'],
    'http link' => ["<a target='_blank' href='http://en.wikipedia.org/wiki/ISO_3166-1'>ISO</a>"],
    'mailto link' => ['<a href="mailto:help@example.com">Email us</a>'],
    'relative link' => ['<a href="/admin/settings">Settings</a>'],
    'fragment link' => ['<a href="#section">Jump</a>'],
    'placeholder link' => ['<a href=":url">Download</a> or <a href="%s">here</a>'],
    'query string link' => ['<a href="https://example.com/?a=1&amp;b=2">Query</a>'],
]);

it('rejects unsafe html', function(mixed $value) {
    expect((new SafeTranslationText)->passes($value))->toBeFalse();
})->with([
    'not a string' => [['<b>x</b>']],
    'script' => ['<script>alert(1)</script>'],
    'title breakout' => ['</title><script>alert(1)</script>'],
    'img onerror' => ['<img src=x onerror=alert(1)>'],
    'svg onload' => ['<svg onload=alert(1)>'],
    'unclosed script' => ['<scrip'],
    'unclosed tag' => ['<b'],
    'stray less than' => ['1 < 2'],
    'html comment' => ['<!-- comment -->'],
    'doctype' => ['<!DOCTYPE html>'],
    'processing instruction' => ['<?php echo 1; ?>'],
    'event handler' => ['<b onmouseover="alert(1)">x</b>'],
    'event handler unquoted' => ['<b onmouseover=alert(1)>x</b>'],
    'style attribute' => ['<span style="color:red">x</span>'],
    'unknown attribute on link' => ['<a href="https://example.com" onclick="alert(1)">x</a>'],
    'attribute on closing tag' => ['<b>x</b class="x">'],
    'class on bold' => ['<b class="x">x</b>'],
    'duplicate attribute' => ['<a href="#" href="javascript:alert(1)">x</a>'],
    'unquoted href' => ['<a href=https://example.com>x</a>'],
    'javascript url' => ['<a href="javascript:alert(1)">x</a>'],
    'javascript url with spaces and case' => ['<a href=" JaVaScRiPt:alert(1)">x</a>'],
    'javascript url with tab' => ["<a href=\"java\tscript:alert(1)\">x</a>"],
    'entity encoded scheme' => ['<a href="jav&#x61;script:alert(1)">x</a>'],
    'entity encoded colon' => ['<a href="javascript&colon;alert(1)">x</a>'],
    'numeric entity without semicolon' => ['<a href="javascript&#58alert(1)">x</a>'],
    'data url' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>'],
    'vbscript url' => ['<a href="vbscript:msgbox(1)">x</a>'],
    'class with quote breakout' => ['<span class="x&quot; onmouseover=&quot;alert(1)">x</span>'],
    'iframe' => ['<iframe src="https://example.com"></iframe>'],
    'null byte' => ["<b>x</b>\0"],
    'target javascript' => ['<a href="#" target="javascript:alert(1)">x</a>'],
]);

it('reports a translated validation message', function() {
    $validator = Validator::make(
        ['translations' => [['source' => 'x', 'translation' => '<img src=x onerror=alert(1)>']]],
        ['translations.*.translation' => [new SafeTranslationText]],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('translations.0.translation'))
        ->not->toBe('igniter::system.languages.alert_unsafe_translation')
        ->toContain('plain text');
});

it('is applied to translations in the language request', function() {
    $rules = (new LanguageRequest)->rules();

    expect(collect($rules['translations.*.translation'])->contains(fn($rule): bool => $rule instanceof SafeTranslationText))->toBeTrue();
});

it('accepts every bundled core translation string', function() {
    $rule = new SafeTranslationText;
    $failures = [];

    foreach (File::glob(__DIR__.'/../../../../resources/lang/*/*.php') as $file) {
        $lines = require $file;
        array_walk_recursive($lines, function($value, $key) use ($rule, $file, &$failures) {
            if (is_string($value) && !$rule->passes($value)) {
                $failures[] = basename(dirname($file)).'/'.basename($file).': '.$key;
            }
        });
    }

    expect($failures)->toBe([]);
});
