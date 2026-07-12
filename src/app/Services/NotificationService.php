<?php

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\ChannelDeliveryException;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationService
{
    public function __construct(
        private readonly ChannelRegistry $channelRegistry,
    ) {}

    public function create(int $userId, string $message, NotificationChannel $channel): Notification
    {
        $notification = Notification::query()->create([
            'user_id' => $userId,
            'message' => $message,
            'channel' => $channel,
            'status' => NotificationStatus::Processing,
        ]);

        SendNotificationJob::dispatch($notification);

        return $notification->fresh() ?? $notification;
    }

    public function find(int $id): ?Notification
    {
        return Notification::query()->find($id);
    }

    /**
     * @return LengthAwarePaginator<int, Notification>
     */
    public function listForUser(
        int $userId,
        ?NotificationStatus $status = null,
        ?NotificationChannel $channel = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = Notification::query()
            ->where('user_id', $userId)
            ->latest();

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($channel !== null) {
            $query->where('channel', $channel);
        }

        return $query->paginate($perPage);
    }

    /**
     * @throws ChannelDeliveryException
     */
    public function deliver(Notification $notification): void
    {
        if ($notification->isDelivered()) {
            return;
        }

        $channel = $this->channelRegistry->get($notification->channel->value);

        $notification->update([
            'attempts' => $notification->attempts + 1,
            'last_attempt_at' => now(),
        ]);

        try {
            $channel->send($notification);
        } catch (ChannelDeliveryException $exception) {
            $notification->update([
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $notification->update([
            'status' => NotificationStatus::Sent,
            'error_message' => null,
        ]);
    }

    public function markAsFailed(Notification $notification, string $errorMessage): void
    {
        $notification->update([
            'status' => NotificationStatus::Error,
            'error_message' => $errorMessage,
        ]);
    }
}
