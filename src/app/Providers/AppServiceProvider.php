<?php

namespace App\Providers;

use App\Contracts\NotificationChannelInterface;
use App\Services\ChannelRegistry;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChannelRegistry::class, function () {
            $channels = [];

            foreach (config('notifications.channels', []) as $channelClass) {
                /** @var NotificationChannelInterface $channel */
                $channel = $this->app->make($channelClass);
                $channels[] = $channel;
            }

            return new ChannelRegistry($channels);
        });
    }

    public function boot(): void
    {
        //
    }
}
