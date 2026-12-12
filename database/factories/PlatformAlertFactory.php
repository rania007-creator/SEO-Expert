<?php

namespace Database\Factories;

use App\Enums\PlatformAlertType;
use App\Models\PlatformAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PlatformAlert> */
class PlatformAlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => PlatformAlertType::JobFailed->value,
            'severity' => 'warning',
            'title' => fake()->sentence(3),
            'message' => fake()->sentence(),
            'data' => null,
            'fingerprint' => sha1(fake()->unique()->uuid()),
            'status' => 'open',
            'occurrences' => 1,
            'first_triggered_at' => now(),
            'last_triggered_at' => now(),
        ];
    }

    public function ofType(PlatformAlertType $type): static
    {
        return $this->state(fn () => ['type' => $type->value]);
    }
}
