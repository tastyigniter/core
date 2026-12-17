<?php

declare(strict_types=1);

namespace Igniter\Admin\Database\Factories;

use Igniter\Admin\Models\Status;
use Igniter\Flame\Database\Factories\Factory;
use Override;

class StatusFactory extends Factory
{
    protected $model = Status::class;

    #[Override]
    public function definition(): array
    {
        return [
            'status_name' => fake()->sentence(2),
            'status_for' => fake()->randomElement(['order', 'reservation']),
            'status_color' => fake()->hexColor(),
            'status_comment' => fake()->paragraph(),
            'notify_customer' => fake()->boolean(),
        ];
    }
}
