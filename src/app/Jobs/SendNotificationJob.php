<?php

namespace App\Jobs;

use App\Exceptions\ChannelDeliveryException;
use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendNotificationJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public function __construct(
        public Notification $notification,
    ) {
        $this->tries = (int) config('notifications.max_attempts', 3);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(NotificationService $notificationService): void
    {
        $notification = $this->notification->fresh();

        if ($notification === null || $notification->isDelivered() || $notification->isFailed()) {
            return;
        }

        try {
            $notificationService->deliver($notification);
        } catch (ChannelDeliveryException $exception) {
            if ($this->attempts() >= $this->tries) {
                $notificationService->markAsFailed(
                    $notification,
                    $exception->getMessage(),
                );

                return;
            }

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $notification = $this->notification->fresh();

        if ($notification === null || $notification->isDelivered()) {
            return;
        }

        app(NotificationService::class)->markAsFailed(
            $notification,
            $exception?->getMessage() ?? 'Delivery failed after maximum retries.',
        );
    }
}
