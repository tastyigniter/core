<?php

declare(strict_types=1);

namespace Igniter\Flame\Scaffold\Console;

use Igniter\Flame\Scaffold\GeneratorCommand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Override;

#[Description('Creates a new TastyIgniter extension.')]
#[Signature('make:igniter-extension
    {extension : The name of the extension to create. Eg: IgniterLab.Demo}
    {--force : Overwrite existing files with generated ones.}')]
class MakeExtension extends GeneratorCommand
{
    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Extension';

    /**
     * A mapping of stub to generated file.
     *
     * @var array
     */
    protected $stubs = [
        'extension.stub' => 'src/Extension.php',
        'composer.stub' => 'composer.json',
    ];

    #[Override]
    protected function prepareVars(): ?bool
    {
        if (!$code = $this->getExtensionInput()) {
            $this->error('Invalid extension name, Example name: AuthorName.ExtensionName');

            return false;
        }

        [$author, $name] = $code;

        $this->vars = [
            'name' => $name,
            'lower_name' => strtolower((string)$name),
            'title_name' => title_case($name),
            'studly_name' => studly_case($name),

            'author' => $author,
            'lower_author' => strtolower((string)$author),
            'title_author' => title_case($author),
            'studly_author' => studly_case($author),
        ];

        return null;
    }
}
