<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Database\Factories\NotificationReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property ReportStatus $status
 * @property string|null $file_path
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class NotificationReport extends Model
{
    /** @use HasFactory<NotificationReportFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'period_from',
        'period_to',
        'status',
        'file_path',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'period_from' => 'datetime',
            'period_to' => 'datetime',
            'status' => ReportStatus::class,
        ];
    }

    public function isCompleted(): bool
    {
        return $this->status === ReportStatus::Completed;
    }

    public function isFailed(): bool
    {
        return $this->status === ReportStatus::Error;
    }

    public function isProcessing(): bool
    {
        return $this->status === ReportStatus::Processing;
    }
}
