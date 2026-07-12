<?php

namespace App\Services;

use App\Contracts\NotificationChannelInterface;
use InvalidArgumentException;

class ChannelRegistry
{
    /** @var array<string, NotificationChannelInterface> */
    private array $channels = [];

    /**
     * @param  iterable<NotificationChannelInterface>  $channels
     */
    public function __construct(iterable $channels)
    {
        foreach ($channels as $channel) {
            $this->channels[$channel->channel()] = $channel;
        }
    }

    public function get(string $channel): NotificationChannelInterface
    {
        if (! isset($this->channels[$channel])) {
            throw new InvalidArgumentException("Unsupported notification channel: {$channel}");
        }

        return $this->channels[$channel];
    }

    /**
     * @return list<string>
     */
    public function supportedChannels(): array
    {
        return array_keys($this->channels);
    }
}
