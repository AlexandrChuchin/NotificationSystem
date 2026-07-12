<?php

namespace Tests\Unit;

use App\Exceptions\ChannelDeliveryException;
use App\Models\Notification;
use App\Services\Channels\EmailChannel;
use App\Services\Channels\TelegramChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_channel_sends_successfully(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Hello via email',
        ]);

        (new EmailChannel)->send($notification);

        $this->assertTrue(true);
    }

    public function test_email_channel_simulates_failure(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Hello [fail-email]',
        ]);

        $this->expectException(ChannelDeliveryException::class);

        (new EmailChannel)->send($notification);
    }

    public function test_telegram_channel_simulates_failure(): void
    {
        $notification = Notification::factory()->create([
            'message' => 'Hello [fail-telegram]',
            'channel' => 'telegram',
        ]);

        $this->expectException(ChannelDeliveryException::class);

        (new TelegramChannel)->send($notification);
    }
}
