<?php

use App\Services\Channels\EmailChannel;
use App\Services\Channels\TelegramChannel;

return [
    'max_attempts' => (int) env('NOTIFICATION_MAX_ATTEMPTS', 3),

    'channels' => [
        'email' => EmailChannel::class,
        'telegram' => TelegramChannel::class,
    ],
];
