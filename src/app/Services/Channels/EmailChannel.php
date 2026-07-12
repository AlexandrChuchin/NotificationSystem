<?php

namespace App\Services\Channels;

use App\Contracts\NotificationChannelInterface;
use App\Enums\NotificationChannel;
use App\Exceptions\ChannelDeliveryException;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class EmailChannel implements NotificationChannelInterface
{
    public function channel(): string
    {
        return NotificationChannel::Email->value;
    }

    public function send(Notification $notification): void
    {
        if ($this->shouldSimulateFailure($notification)) {
            throw new ChannelDeliveryException('Simulated email delivery failure.');
        }

        Log::info('Email notification sent (stub).', [
            'notification_id' => $notification->id,
            'user_id' => $notification->user_id,
            'message' => $notification->message,
        ]);
    }

    private function shouldSimulateFailure(Notification $notification): bool
    {
        return str_contains($notification->message, '[fail-email]');
    }
}
