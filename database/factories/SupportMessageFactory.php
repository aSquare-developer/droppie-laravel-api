<?php

namespace Database\Factories;

use App\Models\SupportMessage;
use App\Models\SupportThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportMessage>
 */
class SupportMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'thread_id' => SupportThread::factory(),
            'sender_user_id' => null,
            'from_staff' => false,
            'body' => $this->faker->paragraph(),
        ];
    }

    public function fromStaff(User $staff): static
    {
        return $this->state(fn (): array => ['from_staff' => true, 'sender_user_id' => $staff->id]);
    }
}
