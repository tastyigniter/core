<?php

declare(strict_types=1);

namespace Igniter\System\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\System\Models\MailLayout;
use Override;

class MailLayoutFactory extends Factory
{
    protected $model = MailLayout::class;

    #[Override]
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(2),
            'code' => fake()->slug(),
            'language_id' => 1,
            'layout' => fake()->randomHtml(),
            'layout_css' => fake()->text(),
            'plain_layout' => fake()->text(),
            'is_locked' => true, // Its random code has no registered view to fill an unlocked layout from.
            'status' => fake()->boolean(),
        ];
    }
}
