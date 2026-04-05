<?php

namespace Database\Factories;

use App\Models\Ride;
use Illuminate\Database\Eloquent\Factories\Factory;

class RideFactory extends Factory
{
    protected $model = Ride::class;

    public function definition(): array
    {
        $cairoLat = 30.0444;
        $cairoLon = 31.2357;

        return [
            'user_id'      => fake()->numberBetween(1, 50),
            'driver_id'    => fake()->numberBetween(1, 20),
            'pickup_lat'   => $cairoLat + fake()->randomFloat(4, -0.1, 0.1),
            'pickup_lng'   => $cairoLon + fake()->randomFloat(4, -0.1, 0.1),
            'dropoff_lat'  => $cairoLat + fake()->randomFloat(4, -0.1, 0.1),
            'dropoff_lng'  => $cairoLon + fake()->randomFloat(4, -0.1, 0.1),
            'price'        => fake()->randomFloat(2, 10, 200),
            'status'       => fake()->randomElement(['pending', 'in_progress', 'completed', 'cancelled']),
        ];
    }

    public function completed(): static
    {
        return $this->state(['status' => 'completed']);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => 'cancelled']);
    }

    public function inProgress(): static
    {
        return $this->state(['status' => 'in_progress']);
    }
}
