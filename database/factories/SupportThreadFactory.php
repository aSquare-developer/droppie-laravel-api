<?php

namespace Database\Factories;

use App\Enums\SupportThreadStatus;
use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportThread>
 */
class SupportThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'subject' => $this->faker->sentence(4),
            'status' => SupportThreadStatus::Open,
            'last_message_at' => now(),
        ];
    }

    public function status(SupportThreadStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
