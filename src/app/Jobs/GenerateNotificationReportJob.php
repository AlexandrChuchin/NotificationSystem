<?php

namespace App\Jobs;

use App\Models\NotificationReport;
use App\Services\ReportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class GenerateNotificationReportJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public function __construct(
        public NotificationReport $report,
    ) {
        $this->tries = (int) config('reports.max_attempts', 3);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(ReportService $reportService): void
    {
        $report = $this->report->fresh();

        if ($report === null || $report->isCompleted() || $report->isFailed()) {
            return;
        }

        try {
            $reportService->generate($report);
        } catch (Throwable $exception) {
            if ($this->attempts() >= $this->tries) {
                $reportService->markAsFailed(
                    $report,
                    $exception->getMessage(),
                );

                return;
            }

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $report = $this->report->fresh();

        if ($report === null || $report->isCompleted()) {
            return;
        }

        app(ReportService::class)->markAsFailed(
            $report,
            $exception?->getMessage() ?? 'Report generation failed after maximum retries.',
        );
    }
}
