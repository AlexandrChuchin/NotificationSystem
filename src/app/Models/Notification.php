<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use Database\Factories\NotificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $message
 * @property NotificationChannel $channel
 * @property NotificationStatus $status
 * @property int $attempts
 * @property Carbon|null $last_attempt_at
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'message',
        'channel',
        'status',
        'attempts',
        'last_attempt_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'channel' => NotificationChannel::class,
            'status' => NotificationStatus::class,
            'last_attempt_at' => 'datetime',
        ];
    }

    public function isDelivered(): bool
    {
        return $this->status === NotificationStatus::Sent;
    }

    public function isFailed(): bool
    {
        return $this->status === NotificationStatus::Error;
    }

    public function isProcessing(): bool
    {
        return $this->status === NotificationStatus::Processing;
    }
}
