<?php

namespace Tests\Feature;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_notification(): void
    {
        $response = $this->postJson('/api/notifications', [
            'user_id' => 10,
            'message' => 'Hello world',
            'channel' => 'email',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user_id', 10)
            ->assertJsonPath('data.message', 'Hello world')
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.status', 'sent');

        $this->assertDatabaseHas('notifications', [
            'user_id' => 10,
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_create_notification_validation_errors(): void
    {
        $response = $this->postJson('/api/notifications', [
            'user_id' => 0,
            'message' => str_repeat('a', 501),
            'channel' => 'sms',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'message', 'channel']);
    }

    public function test_can_get_notification_status(): void
    {
        $notification = Notification::factory()->sent()->create([
            'user_id' => 5,
            'channel' => NotificationChannel::Telegram,
        ]);

        $response = $this->getJson("/api/notifications/{$notification->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.channel', 'telegram');
    }

    public function test_returns_404_for_missing_notification(): void
    {
        $response = $this->getJson('/api/notifications/9999');

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'Notification not found.');
    }

    public function test_can_list_user_notifications(): void
    {
        Notification::factory()->count(2)->create(['user_id' => 7]);
        Notification::factory()->create(['user_id' => 8]);

        $response = $this->getJson('/api/users/7/notifications');

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_can_filter_user_notifications_by_status(): void
    {
        Notification::factory()->sent()->create(['user_id' => 3]);
        Notification::factory()->create([
            'user_id' => 3,
            'status' => NotificationStatus::Processing,
        ]);

        $response = $this->getJson('/api/users/3/notifications?status=sent');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'sent');
    }

    public function test_can_filter_user_notifications_by_channel(): void
    {
        Notification::factory()->create([
            'user_id' => 3,
            'channel' => NotificationChannel::Email,
        ]);
        Notification::factory()->create([
            'user_id' => 3,
            'channel' => NotificationChannel::Telegram,
        ]);

        $response = $this->getJson('/api/users/3/notifications?channel=telegram');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.channel', 'telegram');
    }

    public function test_delivery_succeeds_with_sync_queue(): void
    {
        $response = $this->postJson('/api/notifications', [
            'user_id' => 99,
            'message' => 'Sync delivery',
            'channel' => 'email',
        ]);

        $response->assertCreated();

        $notification = Notification::query()->first();

        $this->assertNotNull($notification);
        $this->assertSame(NotificationStatus::Sent, $notification->status);
    }

    public function test_delivery_fails_after_retries_with_sync_queue(): void
    {
        config(['notifications.max_attempts' => 1]);

        $response = $this->postJson('/api/notifications', [
            'user_id' => 99,
            'message' => 'Will fail [fail-email]',
            'channel' => 'email',
        ]);

        $response->assertCreated();

        $notification = Notification::query()->first();

        $this->assertNotNull($notification);
        $this->assertSame(NotificationStatus::Error, $notification->status);
        $this->assertNotNull($notification->error_message);
    }
}
