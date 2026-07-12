<?php

namespace App\Contracts;

use App\Exceptions\ChannelDeliveryException;
use App\Models\Notification;

interface NotificationChannelInterface
{
    public function channel(): string;

    /**
     * @throws ChannelDeliveryException
     */
    public function send(Notification $notification): void;
}
