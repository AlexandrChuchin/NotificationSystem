<?php

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Enums\ReportStatus;
use App\Jobs\GenerateNotificationReportJob;
use App\Models\Notification;
use App\Models\NotificationReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

class ReportService
{
    public function requestGeneration(int $userId, Carbon $periodFrom, Carbon $periodTo): NotificationReport
    {
        $report = NotificationReport::query()->create([
            'user_id' => $userId,
            'period_from' => $periodFrom->copy()->startOfDay(),
            'period_to' => $periodTo->copy()->endOfDay(),
            'status' => ReportStatus::Processing,
        ]);

        GenerateNotificationReportJob::dispatch($report);

        return $report->fresh() ?? $report;
    }

    public function find(int $id): ?NotificationReport
    {
        return NotificationReport::query()->find($id);
    }

    /**
     * @throws Throwable
     */
    public function generate(NotificationReport $report): void
    {
        if ($report->isCompleted()) {
            return;
        }

        if (config('reports.simulate_failure')) {
            throw new RuntimeException('Simulated report generation failure.');
        }

        $stats = $this->aggregateStats($report);

        $payload = [
            'user_id' => $report->user_id,
            'period_from' => $report->period_from->toIso8601String(),
            'period_to' => $report->period_to->toIso8601String(),
            'generated_at' => now()->toIso8601String(),
            'channels' => $stats,
        ];

        $tempPath = $this->tempFilePath($report);
        $finalPath = $this->finalFilePath($report);

        try {
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Failed to encode report payload.', 0, $exception);
        }

        Storage::disk('local')->put($tempPath, $json);
        Storage::disk('local')->move($tempPath, $finalPath);

        $report->update([
            'status' => ReportStatus::Completed,
            'file_path' => $finalPath,
            'error_message' => null,
        ]);
    }

    public function markAsFailed(NotificationReport $report, string $errorMessage): void
    {
        $this->cleanupFiles($report);

        $report->update([
            'status' => ReportStatus::Error,
            'file_path' => null,
            'error_message' => $errorMessage,
        ]);
    }

    /**
     * @return array<string, array{total: int, errors: int}>
     */
    public function aggregateStats(NotificationReport $report): array
    {
        $stats = [];

        foreach (NotificationChannel::cases() as $channel) {
            $baseQuery = Notification::query()
                ->where('user_id', $report->user_id)
                ->where('channel', $channel)
                ->whereBetween('created_at', [$report->period_from, $report->period_to]);

            $stats[$channel->value] = [
                'total' => (clone $baseQuery)->count(),
                'errors' => (clone $baseQuery)
                    ->where('status', NotificationStatus::Error)
                    ->count(),
            ];
        }

        return $stats;
    }

    public function getDownloadPath(NotificationReport $report): ?string
    {
        if (! $report->isCompleted() || $report->file_path === null) {
            return null;
        }

        if (! Storage::disk('local')->exists($report->file_path)) {
            return null;
        }

        return Storage::disk('local')->path($report->file_path);
    }

    private function cleanupFiles(NotificationReport $report): void
    {
        Storage::disk('local')->delete([
            $this->tempFilePath($report),
            $this->finalFilePath($report),
        ]);
    }

    private function tempFilePath(NotificationReport $report): string
    {
        return "reports/user_{$report->user_id}/report_{$report->id}.tmp";
    }

    private function finalFilePath(NotificationReport $report): string
    {
        return "reports/user_{$report->user_id}/report_{$report->id}.json";
    }
}
