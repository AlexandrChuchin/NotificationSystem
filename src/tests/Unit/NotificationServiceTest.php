<?php

namespace Tests\Unit;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\ChannelDeliveryException;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use App\Services\ChannelRegistry;
use App\Services\Channels\EmailChannel;
use App\Services\Channels\TelegramChannel;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private NotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new NotificationService(
            new ChannelRegistry([
                new EmailChannel,
                new TelegramChannel,
            ]),
        );
    }

    public function test_creates_notification_and_dispatches_job(): void
    {
        Queue::fake();

        $notification = $this->service->create(
            userId: 42,
            message: 'Test message',
            channel: NotificationChannel::Email,
        );

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => 42,
            'status' => NotificationStatus::Processing->value,
        ]);

        Queue::assertPushed(SendNotificationJob::class, function (SendNotificationJob $job) use ($notification) {
            return $job->notification->id === $notification->id;
        });
    }

    public function test_deliver_marks_notification_as_sent(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Delivered message',
        ]);

        $this->service->deliver($notification);

        $notification->refresh();

        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->last_attempt_at);
        $this->assertNull($notification->error_message);
    }

    public function test_deliver_increments_attempts_on_failure(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Will fail [fail-email]',
            'channel' => NotificationChannel::Email,
        ]);

        try {
            $this->service->deliver($notification);
        } catch (ChannelDeliveryException) {
            // expected
        }

        $notification->refresh();

        $this->assertSame(NotificationStatus::Processing, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->error_message);
    }

    public function test_mark_as_failed_sets_error_status(): void
    {
        $notification = Notification::factory()->create();

        $this->service->markAsFailed($notification, 'Permanent failure');

        $notification->refresh();

        $this->assertSame(NotificationStatus::Error, $notification->status);
        $this->assertSame('Permanent failure', $notification->error_message);
    }
}
