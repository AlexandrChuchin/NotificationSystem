<?php

namespace Tests\Unit;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\ChannelDeliveryException;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_delivers_notification(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Job delivery test',
        ]);

        $job = new SendNotificationJob($notification);
        $job->handle(app(NotificationService::class));

        $notification->refresh();

        $this->assertSame(NotificationStatus::Sent, $notification->status);
    }

    public function test_job_marks_notification_as_failed_after_max_attempts(): void
    {
        config(['notifications.max_attempts' => 1]);

        $notification = Notification::factory()->create([
            'message' => 'Job failure [fail-email]',
            'channel' => NotificationChannel::Email,
        ]);

        $job = new SendNotificationJob($notification);

        try {
            $job->handle(app(NotificationService::class));
        } catch (ChannelDeliveryException) {
            // expected on first attempt with max_attempts=1
        }

        $notification->refresh();

        $this->assertSame(NotificationStatus::Error, $notification->status);
    }

    public function test_job_skips_already_delivered_notification(): void
    {
        $notification = Notification::factory()->sent()->create([
            'message' => 'Already sent',
        ]);

        $job = new SendNotificationJob($notification);
        $job->handle(app(NotificationService::class));

        $notification->refresh();

        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame(1, $notification->attempts);
    }
}
