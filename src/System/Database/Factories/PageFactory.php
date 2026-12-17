<?php

declare(strict_types=1);

namespace Igniter\System\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\System\Models\Page;
use Override;

class PageFactory extends Factory
{
    protected $model = Page::class;

    #[Override]
    public function definition(): array
    {
        return [
            'title' => fake()->sentence,
            'permalink_slug' => fake()->slug,
            'content' => fake()->paragraph,
            'language_id' => 1,
            'meta_description' => fake()->paragraph(1),
            'meta_keywords' => fake()->words(3, true),
            'layout' => 'default',
            'status' => fake()->boolean(),
        ];
    }

    public function hidden(): self
    {
        return $this->state(fn(array $attributes): array => [
            'metadata' => ['navigation_hidden' => true],
        ]);
    }
}
