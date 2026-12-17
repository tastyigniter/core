<?php

declare(strict_types=1);

namespace Igniter\System\Database\Factories;

use Igniter\Flame\Database\Factories\Factory;
use Igniter\System\Models\Country;
use Override;

class CountryFactory extends Factory
{
    protected $model = Country::class;

    #[Override]
    public function definition(): array
    {
        return [
            'country_name' => fake()->sentence(2),
            'iso_code_2' => fake()->lexify('??'),
            'iso_code_3' => fake()->countryISOAlpha3(),
            'priority' => fake()->randomDigit(),
            'status' => true,
        ];
    }
}
