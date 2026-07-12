<?php

namespace Database\Factories;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return [
            'user_id' => fake()->numberBetween(1, 1000),
            'message' => fake()->sentence(),
            'channel' => fake()->randomElement(NotificationChannel::cases()),
            'status' => NotificationStatus::Processing,
            'attempts' => 0,
            'last_attempt_at' => null,
            'error_message' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn () => [
            'status' => NotificationStatus::Sent,
            'attempts' => 1,
            'last_attempt_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => NotificationStatus::Error,
            'attempts' => 3,
            'last_attempt_at' => now(),
            'error_message' => 'Delivery failed after maximum retries.',
        ]);
    }
}
