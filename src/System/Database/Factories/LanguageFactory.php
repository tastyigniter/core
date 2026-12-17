<?php

declare(strict_types=1);

namespace Igniter\System\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\System\Models\Language;
use Override;

class LanguageFactory extends Factory
{
    protected $model = Language::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->lexify('??????'),
            'code' => fake()->languageCode(),
            'idiom' => fake()->languageCode(),
            'status' => fake()->boolean(),
        ];
    }
}
