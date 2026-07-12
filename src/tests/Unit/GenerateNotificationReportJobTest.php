<?php

namespace Tests\Unit;

use App\Enums\ReportStatus;
use App\Jobs\GenerateNotificationReportJob;
use App\Models\NotificationReport;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerateNotificationReportJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_job_generates_report(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 1,
            'period_from' => '2026-07-01 00:00:00',
            'period_to' => '2026-07-31 23:59:59',
        ]);

        $job = new GenerateNotificationReportJob($report);
        $job->handle(app(ReportService::class));

        $report->refresh();

        $this->assertSame(ReportStatus::Completed, $report->status);
    }

    public function test_job_marks_report_as_failed_after_max_attempts(): void
    {
        config([
            'reports.max_attempts' => 1,
            'reports.simulate_failure' => true,
        ]);

        $report = NotificationReport::factory()->create([
            'user_id' => 1,
            'period_from' => '2026-07-01 00:00:00',
            'period_to' => '2026-07-31 23:59:59',
        ]);

        $job = new GenerateNotificationReportJob($report);

        try {
            $job->handle(app(ReportService::class));
        } catch (\RuntimeException) {
            // expected
        }

        $report->refresh();

        $this->assertSame(ReportStatus::Error, $report->status);
        $this->assertNotNull($report->error_message);
    }
}
