<?php

namespace Tests\Unit;

use App\Services\ChannelRegistry;
use App\Services\Channels\EmailChannel;
use App\Services\Channels\TelegramChannel;
use Tests\TestCase;

class ChannelRegistryTest extends TestCase
{
    public function test_returns_registered_channel(): void
    {
        $registry = new ChannelRegistry([
            new EmailChannel,
            new TelegramChannel,
        ]);

        $channel = $registry->get('email');

        $this->assertSame('email', $channel->channel());
    }

    public function test_throws_for_unknown_channel(): void
    {
        $registry = new ChannelRegistry([new EmailChannel]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported notification channel: sms');

        $registry->get('sms');
    }
}
