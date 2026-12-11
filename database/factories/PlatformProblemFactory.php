<?php

namespace Database\Factories;

use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use App\Models\PlatformProblem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PlatformProblem> */
class PlatformProblemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => PlatformProblemType::FailedJob->value,
            'severity' => 'warning',
            'status' => PlatformProblemStatus::Open->value,
            'title' => fake()->sentence(4),
            'details' => ['message' => fake()->sentence()],
            'fingerprint' => sha1(fake()->unique()->uuid()),
            'occurrences' => 1,
            'first_detected_at' => now(),
            'last_detected_at' => now(),
        ];
    }

    public function ofType(PlatformProblemType $type): static
    {
        return $this->state(fn () => ['type' => $type->value]);
    }

    public function status(PlatformProblemStatus $status): static
    {
        return $this->state(fn () => ['status' => $status->value]);
    }
}
