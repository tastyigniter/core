<?php

declare(strict_types=1);

namespace Igniter\Flame\Scaffold\Console;

use Igniter\Flame\Scaffold\GeneratorCommand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Override;

#[Description('Creates a new TastyIgniter extension component.')]
#[Signature('make:igniter-component
    {extension : The name of the extension to create. Eg: IgniterLab.Demo}
    {component : The name of the component. Eg: Block}
    {--force : Overwrite existing files with generated ones.}')]
class MakeComponent extends GeneratorCommand
{
    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Component';

    /**
     * A mapping of stub to generated file.
     *
     * @var array
     */
    protected $stubs = [
        'component/component.stub' => 'src/Components/{{studly_name}}.php',
        'component/default.stub' => 'resources/views/_components/{{lower_name}}/default.blade.php',
    ];

    /**
     * Prepare variables for stubs.
     *
     * return @array
     */
    #[Override]
    protected function prepareVars(): ?bool
    {
        if (!$code = $this->getExtensionInput()) {
            $this->error('Invalid extension name, Example name: AuthorName.ExtensionName');

            return false;
        }

        [$author, $extension] = $code;
        $component = $this->argument('component');

        $this->vars = [
            'extension' => $extension,
            'lower_extension' => strtolower((string)$extension),
            'title_extension' => title_case($extension),
            'studly_extension' => studly_case($extension),

            'author' => $author,
            'lower_author' => strtolower((string)$author),
            'title_author' => title_case($author),
            'studly_author' => studly_case($author),

            'name' => $component,
            'lower_name' => strtolower($component),
            'title_name' => title_case($component),
            'studly_name' => studly_case($component),
        ];

        return null;
    }
}
