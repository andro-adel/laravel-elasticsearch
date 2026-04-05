<?php

namespace Database\Factories;

use App\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'name'   => fake()->name(),
            'status' => fake()->randomElement(['available', 'busy']),
        ];
    }

    public function available(): static
    {
        return $this->state(['status' => 'available']);
    }

    public function busy(): static
    {
        return $this->state(['status' => 'busy']);
    }
}
